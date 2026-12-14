<?php
/**
 * News posts (언리얼 뉴스 / AI 뉴스) with a cover image, source link and SEO description.
 *
 * - REST: POST /wp-json/utlc/v1/news (application-password auth, needs publish_posts) creates or
 *   updates (same source URL) a community post. Used by the daily 07:00 scheduled writer.
 * - Admin: 커뮤니티 → 뉴스·추천 글 lists news posts and imports the bundled curated pack
 *   (data/curated.json) once.
 * - Front: cover image with credit at the top of the post, card thumbnail, og:image and
 *   meta description (also written to Yoast / Rank Math fields).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class UTLC_News {

	const BOARDS = array( 'unrealnews', 'ainews', 'global' );

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'utlc_single_before_body', array( __CLASS__, 'cover' ) );
		add_filter( 'utlc_post_thumb', array( __CLASS__, 'thumb' ), 10, 2 );
		add_filter( 'utlc_growth_image', array( __CLASS__, 'og_image' ), 10, 2 );
		add_filter( 'utlc_growth_description', array( __CLASS__, 'og_description' ), 10, 2 );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 31 );
		add_action( 'admin_post_utlc_news_import', array( __CLASS__, 'handle_import' ) );
	}

	/* ------------------------------------------------------------ create */

	/**
	 * Create (or update, matched by source URL) a news post.
	 *
	 * @param array $a title, content (HTML), board, source_url, image_url, image_credit, description, flair, author.
	 * @return int|WP_Error post ID
	 */
	public static function upsert( array $a ) {
		$title = isset( $a['title'] ) ? trim( wp_strip_all_tags( (string) $a['title'] ) ) : '';
		$html  = isset( $a['content'] ) ? (string) $a['content'] : '';
		$slug  = isset( $a['board'] ) ? sanitize_title( (string) $a['board'] ) : '';
		$board = class_exists( 'UTLC_Core' ) ? UTLC_Core::board( $slug ) : null;
		if ( '' === $title || '' === trim( wp_strip_all_tags( $html ) ) ) {
			return new WP_Error( 'utlc_news_empty', '제목과 본문이 필요합니다.', array( 'status' => 400 ) );
		}
		if ( ! $board ) {
			return new WP_Error( 'utlc_news_board', '게시판을 찾을 수 없습니다: ' . $slug, array( 'status' => 400 ) );
		}
		$src = isset( $a['source_url'] ) && preg_match( '#^https?://#i', (string) $a['source_url'] ) ? esc_url_raw( $a['source_url'] ) : '';
		$img = isset( $a['image_url'] ) && preg_match( '#^https://#i', (string) $a['image_url'] ) ? esc_url_raw( $a['image_url'] ) : '';

		$existing = 0;
		if ( '' !== $src ) {
			$found = get_posts( array( 'post_type' => 'utlc_post', 'post_status' => 'any', 'meta_key' => '_utlc_news_source', 'meta_value' => $src, 'fields' => 'ids', 'numberposts' => 1 ) ); // phpcs:ignore
			$existing = $found ? (int) $found[0] : 0;
		}
		$author = ! empty( $a['author'] ) ? (int) $a['author'] : get_current_user_id();
		if ( ! $author ) {
			$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
			$author = $admins ? (int) $admins[0] : 1;
		}
		$data = array(
			'post_type'    => 'utlc_post',
			'post_status'  => 'publish',
			'post_title'   => mb_substr( $title, 0, 200 ),
			'post_content' => wp_kses_post( $html ),
			'post_excerpt' => isset( $a['description'] ) ? mb_substr( sanitize_text_field( $a['description'] ), 0, 300 ) : '',
			'post_author'  => $author,
		);
		// Optional scheduled publish time (site-local "Y-m-d H:i"), e.g. today 07:00.
		if ( ! empty( $a['publish_at'] ) && preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', (string) $a['publish_at'] ) ) {
			$local = $a['publish_at'] . ':00';
			$gmt   = get_gmt_from_date( $local );
			if ( strtotime( $gmt . ' UTC' ) > time() ) {
				$data['post_status']   = 'future';
				$data['post_date']     = $local;
				$data['post_date_gmt'] = $gmt;
			}
		}
		if ( $existing ) {
			$data['ID'] = $existing;
			$id         = wp_update_post( $data, true );
		} else {
			$id = wp_insert_post( $data, true );
		}
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		wp_set_object_terms( $id, (int) $board->term_id, 'utlc_board' );
		update_post_meta( $id, '_utlc_kind', 'text' );
		update_post_meta( $id, '_utlc_format', 'html' );
		if ( ! $existing ) {
			add_post_meta( $id, '_utlc_score', 1, true );
		}
		if ( '' !== $src ) {
			update_post_meta( $id, '_utlc_news_source', $src );
		}
		foreach ( array( '_utlc_cover' => $img, '_utlc_cover_credit' => isset( $a['image_credit'] ) ? sanitize_text_field( $a['image_credit'] ) : '' ) as $k => $v ) {
			if ( '' === $v ) {
				delete_post_meta( $id, $k );
			} else {
				update_post_meta( $id, $k, $v );
			}
		}
		if ( ! empty( $a['flair'] ) ) {
			update_post_meta( $id, '_utlc_flair', mb_substr( sanitize_text_field( $a['flair'] ), 0, 30 ) );
		}
		$desc = $data['post_excerpt'];
		if ( '' !== $desc ) {
			update_post_meta( $id, '_yoast_wpseo_metadesc', $desc );
			update_post_meta( $id, 'rank_math_description', $desc );
		}
		if ( ! empty( $a['keyword'] ) ) {
			$kw = sanitize_text_field( $a['keyword'] );
			update_post_meta( $id, '_yoast_wpseo_focuskw', $kw );
			update_post_meta( $id, 'rank_math_focus_keyword', $kw );
		}
		return (int) $id;
	}

	/* ------------------------------------------------------------ REST */

	public static function routes() {
		register_rest_route(
			'utlc/v1',
			'/news',
			array(
				array(
					'methods'             => 'POST',
					'permission_callback' => function () {
						return current_user_can( 'publish_posts' );
					},
					'callback'            => function ( WP_REST_Request $r ) {
						$id = self::upsert( (array) $r->get_json_params() );
						if ( is_wp_error( $id ) ) {
							return $id;
						}
						return array( 'id' => $id, 'url' => get_permalink( $id ) );
					},
				),
				array(
					'methods'             => 'GET',
					'permission_callback' => function () {
						return current_user_can( 'publish_posts' );
					},
					'callback'            => function ( WP_REST_Request $r ) {
						$out = array();
						foreach ( get_posts( array( 'post_type' => 'utlc_post', 'numberposts' => 60, 'meta_key' => '_utlc_news_source' ) ) as $p ) { // phpcs:ignore
							$b     = class_exists( 'UTLC_Core' ) ? UTLC_Core::post_board( $p ) : null;
							$out[] = array( 'id' => $p->ID, 'title' => $p->post_title, 'date' => $p->post_date, 'board' => $b ? $b->slug : '', 'source_url' => get_post_meta( $p->ID, '_utlc_news_source', true ), 'url' => get_permalink( $p ) );
						}
						return $out;
					},
				),
			)
		);
	}

	/* ------------------------------------------------------------ front */

	/** Board cover image for news posts that have no picture of their own. */
	protected static function fallback( $post ) {
		if ( ! $post || '' === (string) get_post_meta( $post->ID, '_utlc_news_source', true ) || ! function_exists( 'utlc_board_banner_url' ) || ! class_exists( 'UTLC_Core' ) ) {
			return '';
		}
		$b = UTLC_Core::post_board( $post );
		if ( ! $b ) {
			return '';
		}
		$c = function_exists( 'utlc_asset_img' ) ? (string) utlc_asset_img( 'cover-' . $b->slug ) : '';
		return '' !== $c ? $c : (string) utlc_board_banner_url( $b );
	}

	public static function cover( $post ) {
		$img = (string) get_post_meta( $post->ID, '_utlc_cover', true );
		if ( '' === $img ) {
			$img = self::fallback( $post );
			if ( '' === $img ) {
				return;
			}
			echo '<figure class="utlc-cover"><img src="' . esc_url( $img ) . '" alt="' . esc_attr( wp_strip_all_tags( get_the_title( $post ) ) ) . '" width="1200" height="630"></figure>';
			return;
		}
		$credit = (string) get_post_meta( $post->ID, '_utlc_cover_credit', true );
		$src    = (string) get_post_meta( $post->ID, '_utlc_news_source', true );
		echo '<figure class="utlc-cover"><img src="' . esc_url( $img ) . '" alt="' . esc_attr( wp_strip_all_tags( get_the_title( $post ) ) ) . '" loading="eager" decoding="async" referrerpolicy="no-referrer">';
		if ( '' !== $credit || '' !== $src ) {
			echo '<figcaption>' . esc_html( '' !== $credit ? '이미지: ' . $credit : '' );
			if ( '' !== $src ) {
				echo ( '' !== $credit ? ' · ' : '' ) . '<a href="' . esc_url( $src ) . '" target="_blank" rel="noopener">' . esc_html( '원문: ' . wp_parse_url( $src, PHP_URL_HOST ) ) . '</a>';
			}
			echo '</figcaption>';
		}
		echo '</figure>';
	}

	public static function thumb( $thumb, $post ) {
		if ( $thumb ) {
			return $thumb;
		}
		$img = (string) get_post_meta( $post->ID, '_utlc_cover', true );
		if ( '' === $img ) {
			$img = self::fallback( $post );
		}
		return '' !== $img ? $img : $thumb;
	}

	public static function og_image( $img, $post ) {
		$c = $post ? (string) get_post_meta( $post->ID, '_utlc_cover', true ) : '';
		if ( '' === $c && ! $img ) {
			$c = self::fallback( $post );
		}
		return '' !== $c ? $c : $img;
	}

	public static function og_description( $desc, $post ) {
		return ( $post && has_excerpt( $post ) ) ? wp_strip_all_tags( $post->post_excerpt ) : $desc;
	}

	/* ------------------------------------------------------------ admin */

	public static function menu() {
		add_submenu_page( 'utlc-community', '뉴스·추천 글', '뉴스·추천 글', 'publish_posts', 'utlc-news', array( __CLASS__, 'page' ) );
	}

	public static function pack() {
		$f = UTLC_DIR . 'data/curated.json';
		if ( ! file_exists( $f ) ) {
			return array();
		}
		$d = json_decode( (string) file_get_contents( $f ), true ); // phpcs:ignore
		return is_array( $d ) ? $d : array();
	}

	public static function page() {
		$pack  = self::pack();
		$done  = (int) get_option( 'utlc_news_pack_imported' );
		$posts = get_posts( array( 'post_type' => 'utlc_post', 'numberposts' => 30, 'meta_key' => '_utlc_news_source' ) ); // phpcs:ignore
		?>
		<div class="wrap">
			<h1>뉴스·추천 글</h1>
			<p>언리얼 뉴스·AI 뉴스·해외 사례 분석 게시판에 올라간 정리 글입니다. 매일 오전 7시 자동 글은 예약 작업이 <code>/wp-json/utlc/v1/news</code>로 올립니다 (관리자 → 사용자 → 프로필 → <strong>애플리케이션 비밀번호</strong> 필요).</p>
			<?php if ( $pack ) : ?>
				<h2>해외 인기 글 추천 묶음 (<?php echo count( $pack ); ?>개)</h2>
				<p><?php echo $done ? esc_html( '가져오기 완료: ' . wp_date( 'Y.m.d H:i', $done ) . ' (다시 눌러도 같은 원문 글은 덮어쓰기만 합니다)' ) : '아직 가져오지 않았습니다.'; ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="utlc_news_import">
					<?php wp_nonce_field( 'utlc_news_import' ); ?>
					<?php submit_button( '추천 글 가져오기', 'primary', 'submit', false ); ?>
				</form>
			<?php endif; ?>
			<h2>최근 정리 글</h2>
			<table class="widefat striped"><thead><tr><th>제목</th><th>게시판</th><th>날짜</th><th>원문</th></tr></thead><tbody>
			<?php if ( ! $posts ) : ?><tr><td colspan="4">아직 없습니다.</td></tr><?php endif; ?>
			<?php foreach ( $posts as $p ) : $b = class_exists( 'UTLC_Core' ) ? UTLC_Core::post_board( $p ) : null; $src = (string) get_post_meta( $p->ID, '_utlc_news_source', true ); ?>
				<tr><td><a href="<?php echo esc_url( get_permalink( $p ) ); ?>" target="_blank"><?php echo esc_html( $p->post_title ); ?></a></td><td><?php echo esc_html( $b ? $b->name : '' ); ?></td><td><?php echo esc_html( get_the_date( 'Y.m.d H:i', $p ) ); ?></td><td><a href="<?php echo esc_url( $src ); ?>" target="_blank" rel="noopener"><?php echo esc_html( (string) wp_parse_url( $src, PHP_URL_HOST ) ); ?></a></td></tr>
			<?php endforeach; ?>
			</tbody></table>
		</div>
		<?php
	}

	/** Render one curated item as a readable Korean post (summary, why, source). */
	public static function pack_html( array $it ) {
		$h  = '<h2>한 줄 요약</h2><p>' . esc_html( isset( $it['why_ko'] ) ? $it['why_ko'] : '' ) . '</p>';
		$h .= '<h2>무슨 내용인가</h2>';
		foreach ( preg_split( '/(?<=[.!?다요])\s+(?=\S)/u', (string) ( isset( $it['summary_ko'] ) ? $it['summary_ko'] : '' ) ) as $para ) {
			if ( '' !== trim( $para ) ) {
				$h .= '<p>' . esc_html( trim( $para ) ) . '</p>';
			}
		}
		$meta = array();
		if ( ! empty( $it['source'] ) ) {
			$meta[] = '<li><strong>출처</strong>: ' . esc_html( $it['source'] ) . '</li>';
		}
		if ( ! empty( $it['date'] ) && 0 !== strpos( (string) $it['date'], 'unknown' ) ) {
			$meta[] = '<li><strong>원문 날짜</strong>: ' . esc_html( $it['date'] ) . '</li>';
		}
		if ( ! empty( $it['popularity'] ) && 'unknown' !== $it['popularity'] ) {
			$meta[] = '<li><strong>반응</strong>: ' . esc_html( $it['popularity'] ) . '</li>';
		}
		if ( $meta ) {
			$h .= '<h2>원문 정보</h2><ul>' . implode( '', $meta ) . '</ul>';
		}
		$h .= '<p><a href="' . esc_url( $it['url'] ) . '" target="_blank" rel="noopener">원문 보기: ' . esc_html( isset( $it['title'] ) ? $it['title'] : $it['url'] ) . '</a></p>';
		$h .= '<h2>함께 이야기해 봐요</h2><p>여러분의 작업에는 어떻게 적용할 수 있을까요? 써 보신 경험이나 의견을 댓글로 남겨 주세요.</p>';
		return $h;
	}

	public static function handle_import() {
		if ( ! current_user_can( 'publish_posts' ) ) {
			wp_die( esc_html( '권한이 없습니다.' ) );
		}
		check_admin_referer( 'utlc_news_import' );
		$n = 0;
		foreach ( self::pack() as $it ) {
			if ( empty( $it['url'] ) || empty( $it['title_ko'] ) ) {
				continue;
			}
			$id = self::upsert(
				array(
					'title'        => $it['title_ko'],
					'content'      => self::pack_html( $it ),
					'board'        => ! empty( $it['board'] ) ? $it['board'] : 'global',
					'source_url'   => $it['url'],
					'image_url'    => isset( $it['image_url'] ) ? $it['image_url'] : '',
					'image_credit' => isset( $it['image_url'] ) && ! empty( $it['source'] ) ? $it['source'] : '',
					'description'  => isset( $it['why_ko'] ) ? $it['why_ko'] : '',
					'flair'        => isset( $it['flair'] ) ? $it['flair'] : '',
				)
			);
			if ( ! is_wp_error( $id ) ) {
				$n++;
			}
		}
		update_option( 'utlc_news_pack_imported', time() );
		set_transient( 'utlc_admin_notice_' . get_current_user_id(), array( 'msg' => $n . '개 글을 가져왔습니다.', 'type' => 'success' ), 120 );
		wp_safe_redirect( admin_url( 'admin.php?page=utlc-news' ) );
		exit;
	}
}
