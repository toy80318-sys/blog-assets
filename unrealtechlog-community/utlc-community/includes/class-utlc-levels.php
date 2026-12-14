<?php
/**
 * Member levels (사이트 등급제) and level-gated reading/writing.
 *
 * - Every member has a level 1–5 computed from activity (posts + karma), or set by an admin.
 * - A post can require a minimum level to read (post meta _utlc_read_level), and a board can set
 *   defaults for reading (term meta utlc_read_level) and writing (utlc_write_level).
 * - Visitors below the required level still see the title, author, board and score; the body,
 *   images, attachments and comments stay hidden behind an upgrade notice.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class UTLC_Levels {

	const MAX = 5;

	public static function init() {
		add_action( 'utlc_submit_extra_fields', array( __CLASS__, 'render_submit_field' ), 20, 2 );
		add_action( 'utlc_after_save_post', array( __CLASS__, 'save_submit_field' ), 10, 3 );
		add_filter( 'the_content', array( __CLASS__, 'guard_content' ), 20000 );
		add_filter( 'get_the_excerpt', array( __CLASS__, 'guard_excerpt' ), 20000, 2 );
		add_filter( 'comments_array', array( __CLASS__, 'guard_comments' ), 20, 2 );
		add_filter( 'preprocess_comment', array( __CLASS__, 'guard_new_comment' ), 1 );
	}

	/** Level names and the activity each automatic level needs. Filter: utlc_levels. */
	public static function levels() {
		return apply_filters(
			'utlc_levels',
			array(
				1 => array( 'name' => '새싹', 'icon' => '🌱', 'posts' => 0, 'karma' => 0 ),
				2 => array( 'name' => '일반', 'icon' => '🔧', 'posts' => 1, 'karma' => 5 ),
				3 => array( 'name' => '정회원', 'icon' => '⭐', 'posts' => 5, 'karma' => 30 ),
				4 => array( 'name' => '우수회원', 'icon' => '🏆', 'posts' => 20, 'karma' => 100 ),
				5 => array( 'name' => '운영진', 'icon' => '🛡️', 'posts' => -1, 'karma' => -1 ),
			)
		);
	}

	public static function name( $level ) {
		$l = self::levels();
		$level = (int) $level;
		if ( $level <= 0 ) {
			return '비회원';
		}
		return isset( $l[ $level ] ) ? $l[ $level ]['name'] : 'Lv.' . $level;
	}

	/** Number of published community posts by a user (cached per request). */
	public static function post_count( $user_id ) {
		static $cache = array();
		$user_id = (int) $user_id;
		if ( ! isset( $cache[ $user_id ] ) ) {
			global $wpdb;
			$cache[ $user_id ] = (int) $wpdb->get_var(
				$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_author = %d AND post_type = 'utlc_post' AND post_status = 'publish'", $user_id )
			);
		}
		return $cache[ $user_id ];
	}

	/** Level computed from activity alone. */
	public static function auto_level( $user_id ) {
		$posts = self::post_count( $user_id );
		$karma = (int) get_user_meta( $user_id, '_utlc_karma', true );
		$best  = 1;
		foreach ( self::levels() as $lv => $req ) {
			if ( $req['posts'] < 0 ) {
				continue; // staff level is never automatic.
			}
			if ( $posts >= $req['posts'] && $karma >= $req['karma'] ) {
				$best = max( $best, (int) $lv );
			}
		}
		return $best;
	}

	/** Effective level: 0 for visitors, staff for moderators, admin override wins over activity. */
	public static function user_level( $user_id = null ) {
		$user_id = null === $user_id ? get_current_user_id() : (int) $user_id;
		if ( ! $user_id ) {
			return 0;
		}
		if ( user_can( $user_id, 'moderate_comments' ) ) {
			return self::MAX;
		}
		$override = (int) get_user_meta( $user_id, '_utlc_level', true );
		if ( $override > 0 ) {
			return min( self::MAX, $override );
		}
		return self::auto_level( $user_id );
	}

	/** Activity still needed for the next automatic level, or null at the top. */
	public static function next_level_info( $user_id ) {
		$cur    = self::user_level( $user_id );
		$levels = self::levels();
		$next   = $cur + 1;
		if ( ! isset( $levels[ $next ] ) || $levels[ $next ]['posts'] < 0 ) {
			return null;
		}
		return array(
			'level' => $next,
			'name'  => $levels[ $next ]['name'],
			'posts' => max( 0, $levels[ $next ]['posts'] - self::post_count( $user_id ) ),
			'karma' => max( 0, $levels[ $next ]['karma'] - (int) get_user_meta( $user_id, '_utlc_karma', true ) ),
		);
	}

	public static function badge( $user_id, $with_name = true ) {
		$lv = self::user_level( $user_id );
		if ( $lv <= 0 ) {
			return '';
		}
		$l    = self::levels();
		$icon = isset( $l[ $lv ]['icon'] ) ? $l[ $lv ]['icon'] : '';
		return '<span class="utlc-level utlc-level--' . (int) $lv . '" title="' . esc_attr( 'Lv.' . $lv . ' ' . self::name( $lv ) ) . '">' . esc_html( $icon . ' Lv.' . $lv . ( $with_name ? ' ' . self::name( $lv ) : '' ) ) . '</span>';
	}

	/* ---------------- read / write rules ---------------- */

	protected static function board_level( $board, $key ) {
		if ( ! $board || empty( $board->term_id ) ) {
			return 0;
		}
		return max( 0, min( self::MAX, (int) get_term_meta( $board->term_id, $key, true ) ) );
	}

	/** Minimum level needed to read a post (0 = everyone). */
	public static function required_level( $post ) {
		$post = get_post( $post );
		if ( ! $post || 'utlc_post' !== $post->post_type ) {
			return 0;
		}
		$own   = (int) get_post_meta( $post->ID, '_utlc_read_level', true );
		$board = class_exists( 'UTLC_Core' ) ? UTLC_Core::post_board( $post ) : null;
		return max( 0, min( self::MAX, max( $own, self::board_level( $board, 'utlc_read_level' ) ) ) );
	}

	public static function can_read( $post, $user_id = null ) {
		$post = get_post( $post );
		if ( ! $post ) {
			return false;
		}
		$need = self::required_level( $post );
		if ( $need <= 0 ) {
			return true;
		}
		$user_id = null === $user_id ? get_current_user_id() : (int) $user_id;
		if ( $user_id && (int) $post->post_author === $user_id ) {
			return true;
		}
		return self::user_level( $user_id ) >= $need;
	}

	public static function write_level( $board ) {
		return self::board_level( $board, 'utlc_write_level' );
	}

	public static function can_write( $user_id, $board ) {
		$need = self::write_level( $board );
		return $need <= 0 || self::user_level( $user_id ) >= $need;
	}

	/** Notice shown instead of a locked post's body. */
	public static function locked_box( $post ) {
		$need = self::required_level( $post );
		$have = self::user_level();
		$html = '<div class="utlc-locked">';
		$html .= '<div class="utlc-locked__icon" aria-hidden="true">🔒</div>';
		$html .= '<p class="utlc-locked__title">' . esc_html( sprintf( 'Lv.%d %s 이상 회원만 본문을 볼 수 있는 글입니다.', $need, self::name( $need ) ) ) . '</p>';
		if ( ! is_user_logged_in() ) {
			$login = function_exists( 'utlc_login_url' ) ? utlc_login_url( get_permalink( $post ) ) : wp_login_url( get_permalink( $post ) );
			$join  = function_exists( 'utlc_join_url' ) ? utlc_join_url() : wp_registration_url();
			$html .= '<p class="utlc-muted">로그인하면 등급에 맞는 글을 볼 수 있어요.</p>';
			$html .= '<div class="utlc-locked__actions"><a class="utlc-btn utlc-btn--primary" href="' . esc_url( $login ) . '">로그인</a> <a class="utlc-btn utlc-btn--ghost" href="' . esc_url( $join ) . '">회원가입</a></div>';
		} else {
			$html .= '<p class="utlc-muted">' . esc_html( sprintf( '현재 등급: Lv.%d %s', $have, self::name( $have ) ) ) . '</p>';
			$next = self::next_level_info( get_current_user_id() );
			if ( $next ) {
				$html .= '<p class="utlc-muted">' . esc_html( sprintf( '다음 등급(Lv.%d %s)까지 글 %d개, 카르마 %d점이 더 필요합니다. 글을 쓰고 추천을 받으면 등급이 올라갑니다.', $next['level'], $next['name'], $next['posts'], $next['karma'] ) ) . '</p>';
			}
		}
		$html .= '</div>';
		return $html;
	}

	/* ---------------- guards for other output paths (feeds, REST, comments) ---------------- */

	public static function guard_content( $content ) {
		$post = get_post();
		if ( $post && 'utlc_post' === $post->post_type && ! self::can_read( $post ) ) {
			return '<p>' . esc_html( sprintf( '🔒 Lv.%d 이상 회원 공개 글입니다.', self::required_level( $post ) ) ) . '</p>';
		}
		return $content;
	}

	public static function guard_excerpt( $excerpt, $post = null ) {
		$post = get_post( $post );
		if ( $post && 'utlc_post' === $post->post_type && ! self::can_read( $post ) ) {
			return esc_html( sprintf( '🔒 Lv.%d 이상 회원 공개 글입니다.', self::required_level( $post ) ) );
		}
		return $excerpt;
	}

	public static function guard_comments( $comments, $post_id ) {
		$post = get_post( $post_id );
		if ( $post && 'utlc_post' === $post->post_type && ! self::can_read( $post ) ) {
			return array();
		}
		return $comments;
	}

	public static function guard_new_comment( $data ) {
		$post = isset( $data['comment_post_ID'] ) ? get_post( (int) $data['comment_post_ID'] ) : null;
		if ( $post && 'utlc_post' === $post->post_type && ! self::can_read( $post ) ) {
			if ( wp_doing_ajax() ) {
				wp_send_json_error( array( 'message' => '이 글은 등급이 부족해 댓글을 달 수 없습니다.' ), 403 );
			}
			wp_die( esc_html( '이 글은 등급이 부족해 댓글을 달 수 없습니다.' ), '', array( 'response' => 403 ) );
		}
		return $data;
	}

	/* ---------------- submit form field ---------------- */

	public static function render_submit_field( $board, $edit_post ) {
		$cur = $edit_post ? (int) get_post_meta( $edit_post->ID, '_utlc_read_level', true ) : 0;
		?>
		<div class="utlc-field">
			<label for="utlc_read_level">열람 등급 <span class="utlc-muted">(제목은 누구나 볼 수 있고, 본문·댓글은 이 등급 이상만 봅니다)</span></label>
			<select class="utlc-select" id="utlc_read_level" name="utlc_read_level">
				<option value="0" <?php selected( $cur, 0 ); ?>>전체 공개</option>
				<?php foreach ( self::levels() as $lv => $l ) : ?>
					<option value="<?php echo esc_attr( $lv ); ?>" <?php selected( $cur, (int) $lv ); ?>><?php echo esc_html( 'Lv.' . $lv . ' ' . $l['name'] . ' 이상' ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
		<?php
	}

	public static function save_submit_field( $post_id, $board, $is_edit ) {
		if ( ! isset( $_POST['utlc_read_level'] ) ) { // phpcs:ignore -- nonce checked by the submit handler.
			return;
		}
		$lv = max( 0, min( self::MAX, absint( wp_unslash( $_POST['utlc_read_level'] ) ) ) ); // phpcs:ignore
		if ( $lv > 0 ) {
			update_post_meta( $post_id, '_utlc_read_level', $lv );
		} else {
			delete_post_meta( $post_id, '_utlc_read_level' );
		}
	}
}
