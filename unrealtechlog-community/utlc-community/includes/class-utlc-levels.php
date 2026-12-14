<?php
/**
 * Member levels (사이트 등급제) and level-gated reading/writing.
 *
 * - Every member has a level 1–5 computed from activity (published posts + comments), or set by an admin.
 *   The post/comment counts for Lv.2–4 are set in 커뮤니티 → 설정 → 등급 기준.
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
		add_action( 'wp', array( __CLASS__, 'level_up_notice' ), 20 ); // before the flash is read on template_redirect.
	}

	/** Default sign-up → Lv.4 criteria (published posts AND comments). */
	public static function default_rules() {
		return array(
			2 => array( 'posts' => 1, 'comments' => 3 ),
			3 => array( 'posts' => 5, 'comments' => 20 ),
			4 => array( 'posts' => 20, 'comments' => 80 ),
		);
	}

	/** Level names and the activity each automatic level needs. Filter: utlc_levels. */
	public static function levels() {
		$rules = self::default_rules();
		foreach ( $rules as $lv => $r ) {
			foreach ( array( 'posts', 'comments' ) as $k ) {
				$v = function_exists( 'utlc_opt' ) ? utlc_opt( 'level' . $lv . '_' . $k ) : null;
				if ( null !== $v && '' !== $v ) {
					$rules[ $lv ][ $k ] = max( 0, (int) $v );
				}
			}
		}
		return apply_filters(
			'utlc_levels',
			array(
				1 => array( 'name' => '새싹', 'icon' => '🌱', 'posts' => 0, 'comments' => 0 ),
				2 => array( 'name' => '일반', 'icon' => '🔧', 'posts' => $rules[2]['posts'], 'comments' => $rules[2]['comments'] ),
				3 => array( 'name' => '정회원', 'icon' => '⭐', 'posts' => $rules[3]['posts'], 'comments' => $rules[3]['comments'] ),
				4 => array( 'name' => '우수회원', 'icon' => '🏆', 'posts' => $rules[4]['posts'], 'comments' => $rules[4]['comments'] ),
				5 => array( 'name' => '운영진', 'icon' => '🛡️', 'posts' => -1, 'comments' => -1 ),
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

	/** Approved, not-deleted comments a user left on community posts and blog posts (cached per request). */
	public static function comment_count( $user_id ) {
		static $cache = array();
		$user_id = (int) $user_id;
		if ( ! isset( $cache[ $user_id ] ) ) {
			global $wpdb;
			$cache[ $user_id ] = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$wpdb->comments} c
					 INNER JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID AND p.post_status = 'publish' AND p.post_type IN ('utlc_post','post')
					 LEFT JOIN {$wpdb->commentmeta} m ON m.comment_id = c.comment_ID AND m.meta_key = '_utlc_deleted'
					 WHERE c.user_id = %d AND c.comment_approved = '1' AND m.meta_id IS NULL",
					$user_id
				)
			);
		}
		return $cache[ $user_id ];
	}

	/** Level computed from activity alone: highest level whose post AND comment counts are both met. */
	public static function auto_level( $user_id ) {
		$posts    = self::post_count( $user_id );
		$comments = self::comment_count( $user_id );
		$best     = 1;
		foreach ( self::levels() as $lv => $req ) {
			if ( $req['posts'] < 0 ) {
				continue; // staff level is never automatic.
			}
			if ( $posts >= $req['posts'] && $comments >= $req['comments'] ) {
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
			'posts'          => max( 0, $levels[ $next ]['posts'] - self::post_count( $user_id ) ),
			'comments'       => max( 0, $levels[ $next ]['comments'] - self::comment_count( $user_id ) ),
			'need_posts'     => (int) $levels[ $next ]['posts'],
			'need_comments'  => (int) $levels[ $next ]['comments'],
			'have_posts'     => self::post_count( $user_id ),
			'have_comments'  => self::comment_count( $user_id ),
		);
	}

	/** "다음 등급 Lv.3 정회원까지 글 2개 · 댓글 5개" */
	public static function next_text( $next ) {
		$parts = array();
		if ( $next['posts'] > 0 ) {
			$parts[] = '글 ' . $next['posts'] . '개';
		}
		if ( $next['comments'] > 0 ) {
			$parts[] = '댓글 ' . $next['comments'] . '개';
		}
		return sprintf( '다음 등급 Lv.%d %s까지 %s 남았어요.', $next['level'], $next['name'], $parts ? implode( ' · ', $parts ) : '조금' );
	}

	/** Progress bar toward the next level (posts and comments each count for half). */
	public static function progress_html( $user_id ) {
		$next = self::next_level_info( $user_id );
		if ( ! $next ) {
			return '';
		}
		$p   = $next['need_posts'] ? min( 1, $next['have_posts'] / $next['need_posts'] ) : 1;
		$c   = $next['need_comments'] ? min( 1, $next['have_comments'] / $next['need_comments'] ) : 1;
		$pct = (int) round( ( $p + $c ) * 50 );
		return '<div class="utlc-levelbar"><div class="utlc-levelbar__track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . $pct . '"><span style="width:' . max( 3, $pct ) . '%"></span></div>'
			. '<div class="utlc-muted utlc-level-next">' . esc_html( sprintf( '글 %d/%d · 댓글 %d/%d — ', $next['have_posts'], $next['need_posts'], $next['have_comments'], $next['need_comments'] ) . self::next_text( $next ) ) . '</div></div>';
	}

	/** Table of the level criteria (for the profile and the 등급 안내 box). */
	public static function rules_html() {
		$h = '<table class="utlc-level-rules"><thead><tr><th>등급</th><th>조건</th></tr></thead><tbody>';
		foreach ( self::levels() as $lv => $l ) {
			if ( $l['posts'] < 0 ) {
				$cond = '운영진 지정';
			} elseif ( 1 === (int) $lv ) {
				$cond = '가입하면 바로';
			} else {
				$cond = sprintf( '글 %d개 + 댓글 %d개', $l['posts'], $l['comments'] );
			}
			$h .= '<tr><td>' . esc_html( $l['icon'] . ' Lv.' . $lv . ' ' . $l['name'] ) . '</td><td>' . esc_html( $cond ) . '</td></tr>';
		}
		return $h . '</tbody></table>';
	}

	/** Once per new level: show a congratulation message on the next page view. */
	public static function level_up_notice() {
		$uid = get_current_user_id();
		if ( ! $uid || is_admin() || wp_doing_ajax() || ! class_exists( 'UTLC_Router' ) || '' === UTLC_Router::view()['route'] ) {
			return;
		}
		$now  = self::user_level( $uid );
		$seen = (int) get_user_meta( $uid, '_utlc_seen_level', true );
		if ( ! $seen ) {
			update_user_meta( $uid, '_utlc_seen_level', $now );
			return;
		}
		if ( $now > $seen ) {
			update_user_meta( $uid, '_utlc_seen_level', $now );
			if ( function_exists( 'utlc_flash' ) ) {
				utlc_flash( sprintf( '🎉 축하합니다! Lv.%d %s 등급이 되었어요.', $now, self::name( $now ) ), 'success' );
			}
		}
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
				$html .= '<p class="utlc-muted">' . esc_html( self::next_text( $next ) . ' 글과 댓글을 남기면 등급이 자동으로 올라갑니다.' ) . '</p>';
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
