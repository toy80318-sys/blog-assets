<?php
/**
 * Recruiting boards (구인공고, 실무 프로젝트 참여) and applications.
 *
 * - Boards of type "recruit" get extra post fields: 회사·팀, 근무 형태, 지역, 보수, 마감일.
 * - Each recruit post shows an apply box; applications go to {prefix}utlc_applications.
 * - Applications are private: only the post author and moderators see them (and who applied).
 *   There is no public applicant count. The old standalone /apply/ page now redirects to r/projects.
 * - Applicants see (and can withdraw) their applications on their profile; post authors see who applied.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class UTLC_Recruit {

	const STATUSES = array(
		'received' => '접수',
		'reviewing' => '검토 중',
		'accepted' => '합격·참여 확정',
		'rejected' => '불합격',
	);

	public static function init() {
		add_action( 'utlc_submit_extra_fields', array( __CLASS__, 'render_submit_fields' ), 10, 2 );
		add_action( 'utlc_after_save_post', array( __CLASS__, 'save_submit_fields' ), 10, 3 );
		add_action( 'admin_post_utlc_apply', array( __CLASS__, 'handle_apply' ) );
		add_action( 'admin_post_nopriv_utlc_apply', array( __CLASS__, 'handle_apply_nopriv' ) );
		add_action( 'admin_post_utlc_application_status', array( __CLASS__, 'handle_status' ) );
		add_action( 'admin_post_utlc_application_withdraw', array( __CLASS__, 'handle_withdraw' ) );
		add_action( 'utlc_single_before_body', array( __CLASS__, 'render_cta' ), 5 );
	}

	/** Posts on r/projects are "참여 신청"; everything else (r/jobs) is "지원". */
	public static function is_project_post( $post_id ) {
		$b = class_exists( 'UTLC_Core' ) ? UTLC_Core::post_board( get_post( $post_id ) ) : null;
		return ( $b && 'projects' === $b->slug ) || '실무 프로젝트' === self::meta( $post_id, 'job_type' );
	}

	public static function verb( $post_id ) {
		return self::is_project_post( $post_id ) ? '참여 신청' : '지원';
	}

	/** True when this post takes applications on our site right now. */
	public static function accepts_applications( $post ) {
		$post = get_post( $post );
		return $post && self::is_recruit_post( $post ) && '' === self::meta( $post->ID, 'source' ) && ! self::is_closed( $post->ID );
	}

	/** Small call-to-action above the body that jumps to the private form. */
	public static function render_cta( $post ) {
		$post = get_post( $post );
		if ( ! self::accepts_applications( $post ) || (int) $post->post_author === get_current_user_id() ) {
			return;
		}
		$verb = self::verb( $post->ID );
		echo '<a class="utlc-apply-cta" href="#utlc-apply" data-utlc-apply-open><span>🙋 이 글에 ' . esc_html( $verb ) . '하기</span><small>🔒 비공개 · 글쓴이와 운영진만 봅니다</small></a>';
	}

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'utlc_applications';
	}

	public static function is_recruit_board( $board ) {
		return $board && class_exists( 'UTLC_Core' ) && 'recruit' === UTLC_Core::board_meta( $board, 'utlc_type' );
	}

	public static function is_recruit_post( $post ) {
		$post = get_post( $post );
		return $post && 'utlc_post' === $post->post_type && class_exists( 'UTLC_Core' ) && self::is_recruit_board( UTLC_Core::post_board( $post ) );
	}

	public static function fields() {
		return array(
			'company'  => array( '회사·팀 이름', 'text', '예: 빅픽쳐랩' ),
			'job_type' => array( '형태', 'select', array( '' => '선택', '정규직' => '정규직', '계약직' => '계약직', '프리랜서·외주' => '프리랜서·외주', '인턴' => '인턴', '실무 프로젝트' => '실무 프로젝트', '스터디·팀원' => '스터디·팀원' ) ),
			'location' => array( '지역', 'text', '예: 서울 / 원격' ),
			'pay'      => array( '보수', 'text', '예: 월 300만 원, 협의' ),
			'deadline' => array( '마감일', 'date', '' ),
			'source'   => array( '원문 공고 링크 (다른 사이트 공고를 옮길 때 필수)', 'url', 'https://…' ),
		);
	}

	public static function meta( $post_id, $key ) {
		return (string) get_post_meta( $post_id, '_utlc_recruit_' . $key, true );
	}

	public static function is_closed( $post_id ) {
		if ( '1' === self::meta( $post_id, 'closed' ) ) {
			return true;
		}
		$d = self::meta( $post_id, 'deadline' );
		return '' !== $d && $d < wp_date( 'Y-m-d' );
	}

	/* ---------------- submit form ---------------- */

	public static function render_submit_fields( $board, $edit_post ) {
		$show = self::is_recruit_board( $board );
		?>
		<fieldset class="utlc-recruit-fields" data-utlc-board-types="recruit"<?php echo $show ? '' : ' hidden'; ?>>
			<legend>모집 정보 <span class="utlc-muted">(구인공고·실무 프로젝트 게시판)</span></legend>
			<div class="utlc-grid utlc-grid--2">
				<?php foreach ( self::fields() as $key => $f ) :
					$id  = 'utlc_recruit_' . $key;
					$val = $edit_post ? self::meta( $edit_post->ID, $key ) : '';
					?>
					<div class="utlc-field">
						<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $f[0] ); ?></label>
						<?php if ( 'select' === $f[1] ) : ?>
							<select class="utlc-select" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $id ); ?>">
								<?php foreach ( $f[2] as $v => $l ) : ?>
									<option value="<?php echo esc_attr( $v ); ?>" <?php selected( $val, $v ); ?>><?php echo esc_html( $l ); ?></option>
								<?php endforeach; ?>
							</select>
						<?php else : ?>
							<input class="utlc-input" type="<?php echo esc_attr( $f[1] ); ?>" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $id ); ?>" value="<?php echo esc_attr( $val ); ?>" placeholder="<?php echo esc_attr( $f[2] ); ?>" maxlength="<?php echo 'url' === $f[1] ? 500 : 100; ?>">
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>
			<?php if ( $edit_post ) : ?>
				<label class="utlc-check"><input type="checkbox" name="utlc_recruit_closed" value="1" <?php checked( self::meta( $edit_post->ID, 'closed' ), '1' ); ?>> 모집 마감</label>
			<?php endif; ?>
		</fieldset>
		<script>
		( function () {
			var sel = document.querySelector( '[data-utlc-board-select]' );
			var box = document.querySelector( '[data-utlc-board-types="recruit"]' );
			if ( ! sel || ! box ) { return; }
			function sync() {
				var opt = sel.options[ sel.selectedIndex ];
				box.hidden = ! opt || opt.getAttribute( 'data-type' ) !== 'recruit';
			}
			sel.addEventListener( 'change', sync );
			sync();
		} )();
		</script>
		<?php
	}

	public static function save_submit_fields( $post_id, $board, $is_edit ) {
		if ( ! self::is_recruit_board( $board ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification -- the submit handler already verified its nonce.
		foreach ( self::fields() as $key => $f ) {
			$raw = isset( $_POST[ 'utlc_recruit_' . $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'utlc_recruit_' . $key ] ) ) : '';
			if ( 'source' === $key ) {
				$raw = preg_match( '#^https?://#i', $raw ) ? esc_url_raw( $raw ) : '';
				if ( '' === $raw ) {
					delete_post_meta( $post_id, '_utlc_recruit_source' );
				} else {
					update_post_meta( $post_id, '_utlc_recruit_source', substr( $raw, 0, 500 ) );
				}
				continue;
			}
			if ( 'deadline' === $key && '' !== $raw && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) ) {
				$raw = '';
			}
			if ( 'select' === $f[1] && ! array_key_exists( $raw, $f[2] ) ) {
				$raw = '';
			}
			$raw = function_exists( 'mb_substr' ) ? mb_substr( $raw, 0, 100 ) : substr( $raw, 0, 100 );
			if ( '' === $raw ) {
				delete_post_meta( $post_id, '_utlc_recruit_' . $key );
			} else {
				update_post_meta( $post_id, '_utlc_recruit_' . $key, $raw );
			}
		}
		if ( $is_edit ) {
			if ( ! empty( $_POST['utlc_recruit_closed'] ) ) {
				update_post_meta( $post_id, '_utlc_recruit_closed', '1' );
			} else {
				delete_post_meta( $post_id, '_utlc_recruit_closed' );
			}
		}
		// phpcs:enable
	}

	/* ---------------- display ---------------- */

	/** Small chips for feed cards. */
	public static function card_chips( $post ) {
		if ( ! self::is_recruit_post( $post ) ) {
			return '';
		}
		$out = '';
		foreach ( array( 'job_type', 'location', 'pay' ) as $k ) {
			$v = self::meta( $post->ID, $k );
			if ( '' !== $v ) {
				$out .= '<span class="utlc-badge">' . esc_html( $v ) . '</span> ';
			}
		}
		$d = self::meta( $post->ID, 'deadline' );
		if ( self::is_closed( $post->ID ) ) {
			$out .= '<span class="utlc-badge utlc-badge--danger">마감</span>';
		} elseif ( '' !== $d ) {
			$out .= '<span class="utlc-badge utlc-badge--flair">~' . esc_html( mysql2date( 'n/j', $d ) ) . ' 마감</span>';
		}
		return $out ? '<div class="utlc-recruit-chips">' . $out . '</div>' : '';
	}

	/** Info table + apply box on a recruit post. */
	public static function render_box( $post ) {
		$post = get_post( $post );
		if ( ! self::is_recruit_post( $post ) ) {
			return '';
		}
		$rows = '';
		foreach ( self::fields() as $k => $f ) {
			$v = self::meta( $post->ID, $k );
			if ( '' === $v ) {
				continue;
			}
			if ( 'deadline' === $k ) {
				$v = mysql2date( 'Y.m.d', $v );
			}
			if ( 'source' === $k ) {
				$host  = wp_parse_url( $v, PHP_URL_HOST );
				$rows .= '<tr><th>출처</th><td><a href="' . esc_url( $v ) . '" target="_blank" rel="nofollow noopener">' . esc_html( ( $host ? $host : '원문' ) . ' 원문 공고 보기 ↗' ) . '</a></td></tr>';
				continue;
			}
			$rows .= '<tr><th>' . esc_html( $f[0] ) . '</th><td>' . esc_html( $v ) . '</td></tr>';
		}
		$html = '<div class="utlc-card utlc-recruit-box">';
		if ( $rows ) {
			$html .= '<table class="utlc-table utlc-recruit-box__info"><tbody>' . $rows . '</tbody></table>';
		}
		$src = self::meta( $post->ID, 'source' );
		if ( '' !== $src ) {
			// Reposted from another site: applications go to the original posting, not to us.
			$html .= self::is_closed( $post->ID )
				? '<div class="utlc-alert utlc-alert--info">모집이 마감되었습니다.</div>'
				: '<div class="utlc-recruit-ext"><p class="utlc-muted">다른 사이트에서 옮겨 온 공고입니다. 지원은 원문 페이지에서 해 주세요.</p><a class="utlc-btn utlc-btn--primary" href="' . esc_url( $src ) . '" target="_blank" rel="nofollow noopener">원문에서 지원하기 ↗</a></div>';
		} else {
			$html .= self::apply_box( $post->ID, (int) $post->post_author );
		}
		$html .= '</div>';
		return $html;
	}

	/** Private apply form (or the viewer's application status) for one recruit post. */
	public static function apply_box( $post_id, $owner_id = 0 ) {
		$post_id = (int) $post_id;
		if ( ! $post_id ) {
			return ''; // The old standalone /apply/ form is retired.
		}
		$verb    = self::verb( $post_id );
		$project = self::is_project_post( $post_id );
		$lock    = '<p class="utlc-apply__lock">🔒 <strong>비공개 ' . esc_html( $verb ) . '</strong> — 내용은 글쓴이와 운영진만 볼 수 있고, 다른 회원에게는 ' . esc_html( $verb ) . ' 여부도 보이지 않습니다.</p>';
		if ( self::is_closed( $post_id ) ) {
			return '<div class="utlc-alert utlc-alert--info">모집이 마감되었습니다.</div>';
		}
		$uid = get_current_user_id();
		if ( ! $uid ) {
			$here  = get_permalink( $post_id ) . '#utlc-apply';
			$login = function_exists( 'utlc_login_url' ) ? utlc_login_url( $here ) : wp_login_url( $here );
			return '<div class="utlc-apply" id="utlc-apply">' . $lock . '<a class="utlc-btn utlc-btn--primary" href="' . esc_url( $login ) . '">로그인하고 ' . esc_html( $verb ) . '하기</a></div>';
		}
		if ( $owner_id === $uid ) {
			$url = function_exists( 'utlc_user_url' ) ? add_query_arg( 'tab', 'applications', utlc_user_url( $uid ) ) : '#';
			return '<div class="utlc-alert utlc-alert--info" id="utlc-apply">🔒 내가 올린 모집 글입니다. 받은 ' . esc_html( $verb ) . ' <strong>' . (int) self::count_for_post( $post_id ) . '건</strong> · <a href="' . esc_url( $url ) . '">신청서 보기</a> (나와 운영진만 볼 수 있어요)</div>';
		}
		$mine = self::find( $post_id, $uid );
		if ( $mine ) {
			$out  = '<div class="utlc-apply utlc-apply--done" id="utlc-apply">';
			$out .= '<div class="utlc-alert utlc-alert--success">' . esc_html( mysql2date( 'Y.m.d', get_date_from_gmt( $mine->created_at ) ) . '에 비공개로 ' . $verb . '했습니다. 상태: ' . self::status_label( $mine->status ) ) . '</div>';
			if ( in_array( $mine->status, array( 'received', 'reviewing' ), true ) ) {
				$out .= self::withdraw_form( (int) $mine->id, get_permalink( $post_id ) );
			}
			return $out . '</div>';
		}
		$me    = wp_get_current_user();
		$field = function ( $name, $label, $type, $val = '', $ph = '', $req = true ) {
			$id = 'utlc_ap_' . $name;
			$r  = $req ? ' required' : '';
			if ( 'textarea' === $type ) {
				return '<div class="utlc-field"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><textarea class="utlc-textarea" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" rows="5" maxlength="5000" placeholder="' . esc_attr( $ph ) . '"' . $r . '>' . esc_textarea( $val ) . '</textarea></div>';
			}
			return '<div class="utlc-field"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><input class="utlc-input" type="' . esc_attr( $type ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $val ) . '" placeholder="' . esc_attr( $ph ) . '" maxlength="200"' . $r . '></div>';
		};
		$out  = '<details class="utlc-apply" id="utlc-apply">';
		$out .= '<summary class="utlc-btn utlc-btn--primary utlc-apply__toggle">🙋 이 글에 ' . esc_html( $verb ) . '하기</summary>';
		$out .= '<form class="utlc-apply-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		$out .= $lock;
		$out .= '<input type="hidden" name="action" value="utlc_apply"><input type="hidden" name="post_id" value="' . $post_id . '">';
		$out .= wp_nonce_field( 'utlc_apply_' . $post_id, 'utlc_apply_nonce', true, false );
		$out .= '<div style="position:absolute;left:-9999px" aria-hidden="true"><input type="text" name="utlc_hp" value="" tabindex="-1" autocomplete="off"></div>';
		$out .= '<div class="utlc-grid utlc-grid--2">';
		$out .= $field( 'name', '이름', 'text', $me->display_name );
		$out .= $field( 'contact', '연락처 (이메일 또는 전화)', 'text', $me->user_email );
		$out .= '</div>';
		if ( $project ) {
			$out .= $field( 'field', '맡고 싶은 역할', 'text', '', '예: 라이팅, 레벨 디자인, 애니메이션, AI 영상', true );
		}
		$out .= $field( 'portfolio', '포트폴리오 링크', 'url', '', 'https:// (아트스테이션, 유튜브, 노션 등)', false );
		$out .= $field( 'message', $project ? '경력 · 사용 툴 · 참여 가능 기간' : '지원 동기 · 자기소개', 'textarea', '', '', true );
		$out .= '<label class="utlc-check"><input type="checkbox" name="agree" value="1" required> 이름·연락처·포트폴리오를 이 글의 글쓴이와 운영진에게만 제공하는 데 동의합니다.</label>';
		$out .= '<div><button type="submit" class="utlc-btn utlc-btn--primary">비공개로 ' . esc_html( $verb ) . '서 보내기</button></div>';
		$out .= '</form></details>';
		$out .= '<script>(function(){var d=document.getElementById("utlc-apply");if(!d)return;function o(){if(location.hash==="#utlc-apply"){d.open=true;}}o();window.addEventListener("hashchange",o);document.querySelectorAll("[data-utlc-apply-open]").forEach(function(a){a.addEventListener("click",function(){d.open=true;});});})();</script>';
		return $out;
	}

	protected static function withdraw_form( $app_id, $back ) {
		$out  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="utlc-apply__withdraw" onsubmit="return confirm(\'신청을 취소할까요? 보낸 내용은 삭제됩니다.\');">';
		$out .= '<input type="hidden" name="action" value="utlc_application_withdraw"><input type="hidden" name="application_id" value="' . (int) $app_id . '"><input type="hidden" name="back" value="' . esc_url( $back ) . '">';
		$out .= wp_nonce_field( 'utlc_app_withdraw_' . (int) $app_id, 'utlc_app_nonce', true, false );
		$out .= '<button type="submit" class="utlc-btn utlc-btn--sm">신청 취소</button></form>';
		return $out;
	}

	/* ---------------- data ---------------- */

	public static function status_label( $s ) {
		$m = self::STATUSES;
		return isset( $m[ $s ] ) ? $m[ $s ] : $s;
	}

	public static function find( $post_id, $user_id ) {
		global $wpdb;
		$t = self::table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE post_id = %d AND applicant_id = %d ORDER BY id DESC LIMIT 1", (int) $post_id, (int) $user_id ) );
	}

	public static function count_for_post( $post_id ) {
		global $wpdb;
		$t = self::table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE post_id = %d", (int) $post_id ) );
	}

	public static function for_applicant( $uid ) {
		global $wpdb;
		$t = self::table();
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE applicant_id = %d ORDER BY id DESC LIMIT 100", (int) $uid ) );
	}

	/** Applications to a user's posts; moderators also get general /apply/ submissions. */
	public static function for_owner( $uid ) {
		global $wpdb;
		$t = self::table();
		if ( user_can( $uid, 'moderate_comments' ) ) {
			return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE owner_id = %d OR post_id = 0 ORDER BY id DESC LIMIT 200", (int) $uid ) );
		}
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE owner_id = %d ORDER BY id DESC LIMIT 200", (int) $uid ) );
	}

	/* ---------------- handlers ---------------- */

	public static function handle_apply_nopriv() {
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0; // phpcs:ignore
		$back    = $post_id ? get_permalink( $post_id ) : home_url( '/apply/' );
		wp_safe_redirect( function_exists( 'utlc_login_url' ) ? utlc_login_url( $back ) : wp_login_url( $back ) );
		exit;
	}

	protected static function back_with( $url, $msg, $type ) {
		if ( function_exists( 'utlc_flash' ) ) {
			utlc_flash( $msg, $type );
		}
		wp_safe_redirect( $url );
		exit;
	}

	public static function handle_apply() {
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$back    = $post_id ? get_permalink( $post_id ) : home_url( '/apply/' );
		if ( ! $back ) {
			$back = home_url( '/' );
		}
		if ( ! isset( $_POST['utlc_apply_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['utlc_apply_nonce'] ) ), 'utlc_apply_' . $post_id ) ) {
			self::back_with( $back, '보안 토큰이 만료되었습니다. 다시 시도해 주세요.', 'error' );
		}
		$uid = get_current_user_id();
		if ( ! $uid || ( function_exists( 'utlc_is_banned' ) && utlc_is_banned( $uid ) ) ) {
			self::back_with( $back, '지원할 수 없는 계정입니다.', 'error' );
		}
		if ( ! empty( $_POST['utlc_hp'] ) ) {
			self::back_with( $back, '요청을 처리할 수 없습니다.', 'error' );
		}
		$owner = 0;
		if ( ! $post_id ) {
			self::back_with( home_url( '/r/projects/' ), '실무 프로젝트 글마다 있는 신청 버튼으로 신청해 주세요.', 'info' );
		}
		if ( $post_id ) {
			$post = get_post( $post_id );
			if ( ! $post || 'publish' !== $post->post_status || ! self::is_recruit_post( $post ) ) {
				self::back_with( home_url( '/' ), '모집 글을 찾을 수 없습니다.', 'error' );
			}
			if ( self::is_closed( $post_id ) ) {
				self::back_with( $back, '모집이 마감되었습니다.', 'error' );
			}
			if ( '' !== self::meta( $post_id, 'source' ) ) {
				self::back_with( $back, '다른 사이트에서 옮겨 온 공고는 원문 페이지에서 지원해 주세요.', 'info' );
			}
			$owner = (int) $post->post_author;
			if ( $owner === $uid ) {
				self::back_with( $back, '내 모집 글에는 지원할 수 없습니다.', 'error' );
			}
			if ( self::find( $post_id, $uid ) ) {
				self::back_with( $back, '이미 지원한 글입니다.', 'info' );
			}
		}
		if ( function_exists( 'utlc_rate_limited' ) && utlc_rate_limited( 'apply_' . $uid, 10, HOUR_IN_SECONDS ) ) {
			self::back_with( $back, '잠시 후 다시 시도해 주세요.', 'error' );
		}
		$p         = wp_unslash( $_POST );
		$name      = isset( $p['name'] ) ? sanitize_text_field( $p['name'] ) : '';
		$contact   = isset( $p['contact'] ) ? sanitize_text_field( $p['contact'] ) : '';
		$portfolio = isset( $p['portfolio'] ) ? esc_url_raw( $p['portfolio'], array( 'http', 'https' ) ) : '';
		$field     = isset( $p['field'] ) ? sanitize_text_field( $p['field'] ) : '';
		$message   = isset( $p['message'] ) ? sanitize_textarea_field( $p['message'] ) : '';
		if ( '' === $name || '' === $contact || '' === trim( $message ) || empty( $p['agree'] ) || ( self::is_project_post( $post_id ) && '' === $field ) ) {
			self::back_with( $back, '필수 항목을 모두 입력하고 동의에 체크해 주세요.', 'error' );
		}
		if ( $field ) {
			$message = '[맡고 싶은 역할] ' . $field . "\n\n" . $message;
		}
		global $wpdb;
		$ok = $wpdb->insert(
			self::table(),
			array(
				'post_id'      => $post_id,
				'applicant_id' => $uid,
				'owner_id'     => $owner,
				'name'         => mb_substr( $name, 0, 100 ),
				'contact'      => mb_substr( $contact, 0, 200 ),
				'portfolio'    => mb_substr( $portfolio, 0, 500 ),
				'message'      => mb_substr( $message, 0, 5000 ),
				'status'       => 'received',
				'created_at'   => current_time( 'mysql', true ),
			),
			array( '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		if ( ! $ok ) {
			self::back_with( $back, '지원서를 저장하지 못했습니다. 잠시 후 다시 시도해 주세요.', 'error' );
		}
		self::notify( $post_id, $owner, $name, $contact, $portfolio, $message );
		self::back_with( $back . '#utlc-apply', '비공개로 ' . self::verb( $post_id ) . '했습니다. 글쓴이와 운영진만 볼 수 있어요. 진행 상태는 내 프로필 → 지원 현황에서 확인하세요.', 'success' );
	}

	protected static function notify( $post_id, $owner, $name, $contact, $portfolio, $message ) {
		$to = array();
		if ( $owner ) {
			$u = get_userdata( $owner );
			if ( $u && is_email( $u->user_email ) ) {
				$to[] = $u->user_email;
			}
		}
		$admin = get_option( 'admin_email' );
		if ( is_email( $admin ) && ! in_array( $admin, $to, true ) ) {
			$to[] = $admin;
		}
		if ( ! $to ) {
			return;
		}
		$title   = $post_id ? get_the_title( $post_id ) : '실무 참여 신청';
		$subject = '[' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) . '] 새 비공개 ' . ( $post_id ? self::verb( $post_id ) : '신청' ) . ': ' . wp_specialchars_decode( $title, ENT_QUOTES );
		$body    = "이름: {$name}\n연락처: {$contact}\n포트폴리오: " . ( $portfolio ? $portfolio : '-' ) . "\n\n{$message}\n\n";
		$body   .= $post_id ? '모집 글: ' . get_permalink( $post_id ) . "\n" : '';
		$body   .= '이 신청서는 비공개입니다. 사이트에서는 글쓴이와 운영진만 볼 수 있습니다.' . "\n";
		wp_mail( $to, $subject, $body );
	}

	/** Post owner (or moderator) changes an application's status. */
	public static function handle_status() {
		$id = isset( $_POST['application_id'] ) ? absint( $_POST['application_id'] ) : 0;
		if ( ! isset( $_POST['utlc_app_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['utlc_app_nonce'] ) ), 'utlc_app_status_' . $id ) ) {
			wp_die( esc_html( '보안 토큰이 만료되었습니다.' ), '', array( 'response' => 403 ) );
		}
		global $wpdb;
		$t   = self::table();
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ) );
		$uid = get_current_user_id();
		$mod = current_user_can( 'moderate_comments' );
		if ( ! $row || ! $uid || ( (int) $row->owner_id !== $uid && ! $mod ) ) {
			wp_die( esc_html( '권한이 없습니다.' ), '', array( 'response' => 403 ) );
		}
		$status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
		if ( array_key_exists( $status, self::STATUSES ) ) {
			$wpdb->update( $t, array( 'status' => $status ), array( 'id' => $id ), array( '%s' ), array( '%d' ) );
		}
		self::back_with( add_query_arg( 'tab', 'applications', utlc_user_url( $uid ) ), '지원 상태를 바꿨습니다.', 'success' );
	}

	/** Applicant withdraws (deletes) their own application while it is still open. */
	public static function handle_withdraw() {
		$id = isset( $_POST['application_id'] ) ? absint( $_POST['application_id'] ) : 0;
		if ( ! isset( $_POST['utlc_app_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['utlc_app_nonce'] ) ), 'utlc_app_withdraw_' . $id ) ) {
			wp_die( esc_html( '보안 토큰이 만료되었습니다.' ), '', array( 'response' => 403 ) );
		}
		global $wpdb;
		$t   = self::table();
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ) );
		$uid = get_current_user_id();
		if ( ! $row || ! $uid || (int) $row->applicant_id !== $uid ) {
			wp_die( esc_html( '권한이 없습니다.' ), '', array( 'response' => 403 ) );
		}
		$back = isset( $_POST['back'] ) ? wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['back'] ) ), '' ) : '';
		if ( '' === $back ) {
			$back = add_query_arg( 'tab', 'applications', utlc_user_url( $uid ) );
		}
		if ( ! in_array( $row->status, array( 'received', 'reviewing' ), true ) ) {
			self::back_with( $back, '이미 결과가 나온 신청은 취소할 수 없습니다.', 'error' );
		}
		$wpdb->delete( $t, array( 'id' => $id ), array( '%d' ) );
		self::back_with( $back, '신청을 취소했습니다.', 'success' );
	}

	/* ---------------- profile tab ---------------- */

	public static function render_profile_tab( $user ) {
		$uid = (int) $user->ID;
		ob_start();
		$received = self::for_owner( $uid );
		echo '<p class="utlc-apply__lock">🔒 아래 신청서는 비공개입니다. 나(글쓴이)와 운영진만 볼 수 있어요.</p>';
		echo '<h2 class="utlc-section-title">받은 신청서 <span class="utlc-muted">(' . (int) count( $received ) . ')</span></h2>';
		if ( ! $received ) {
			echo '<p class="utlc-muted">아직 받은 신청서가 없습니다. 구인공고·실무 프로젝트 게시판에 모집 글을 올려 보세요.</p>';
		} else {
			echo '<div class="utlc-app-list">';
			foreach ( $received as $a ) {
				$title = $a->post_id ? get_the_title( (int) $a->post_id ) : '예전 공통 실무 참여 신청';
				echo '<div class="utlc-app-item">';
				echo '<div class="utlc-app-item__head"><strong>' . esc_html( $a->name ) . '</strong> <span class="utlc-badge">' . esc_html( self::status_label( $a->status ) ) . '</span> <span class="utlc-muted">· ' . esc_html( mysql2date( 'Y.m.d H:i', get_date_from_gmt( $a->created_at ) ) ) . '</span></div>';
				echo '<div class="utlc-muted">';
				echo $a->post_id ? '<a href="' . esc_url( get_permalink( (int) $a->post_id ) ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title );
				echo '</div>';
				echo '<div>연락처: ' . esc_html( $a->contact );
				if ( $a->portfolio ) {
					echo ' · <a href="' . esc_url( $a->portfolio ) . '" target="_blank" rel="noopener nofollow">포트폴리오 ↗</a>';
				}
				$au = get_userdata( (int) $a->applicant_id );
				if ( $au ) {
					echo ' · <a href="' . esc_url( utlc_user_url( $au ) ) . '">u/' . esc_html( $au->user_nicename ) . '</a>';
				}
				echo '</div>';
				echo '<p class="utlc-app-item__msg">' . nl2br( esc_html( $a->message ) ) . '</p>';
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="utlc-app-item__status">';
				echo '<input type="hidden" name="action" value="utlc_application_status"><input type="hidden" name="application_id" value="' . (int) $a->id . '">';
				wp_nonce_field( 'utlc_app_status_' . (int) $a->id, 'utlc_app_nonce' );
				echo '<select class="utlc-select" name="status">';
				foreach ( self::STATUSES as $k => $l ) {
					echo '<option value="' . esc_attr( $k ) . '"' . selected( $a->status, $k, false ) . '>' . esc_html( $l ) . '</option>';
				}
				echo '</select> <button type="submit" class="utlc-btn utlc-btn--sm">상태 변경</button></form>';
				echo '</div>';
			}
			echo '</div>';
		}

		$mine = self::for_applicant( $uid );
		echo '<h2 class="utlc-section-title">내가 보낸 신청 <span class="utlc-muted">(' . (int) count( $mine ) . ')</span></h2>';
		if ( ! $mine ) {
			echo '<p class="utlc-muted">아직 신청한 글이 없습니다. <a href="' . esc_url( home_url( '/r/jobs/' ) ) . '">구인공고</a> · <a href="' . esc_url( home_url( '/r/projects/' ) ) . '">실무 프로젝트 참여</a> 글에서 신청할 수 있어요.</p>';
		} else {
			echo '<table class="utlc-table"><thead><tr><th>모집 글</th><th>신청일</th><th>상태</th><th></th></tr></thead><tbody>';
			foreach ( $mine as $a ) {
				$title = $a->post_id ? '<a href="' . esc_url( get_permalink( (int) $a->post_id ) ) . '">' . esc_html( get_the_title( (int) $a->post_id ) ) . '</a>' : esc_html( '실무 참여 신청' );
				$wd    = in_array( $a->status, array( 'received', 'reviewing' ), true ) ? self::withdraw_form( (int) $a->id, add_query_arg( 'tab', 'applications', utlc_user_url( $uid ) ) ) : '';
				echo '<tr><td>' . $title . '</td><td>' . esc_html( mysql2date( 'Y.m.d', get_date_from_gmt( $a->created_at ) ) ) . '</td><td>' . esc_html( self::status_label( $a->status ) ) . '</td><td>' . $wd . '</td></tr>'; // phpcs:ignore -- escaped above
			}
			echo '</tbody></table>';
		}
		return ob_get_clean();
	}
}
