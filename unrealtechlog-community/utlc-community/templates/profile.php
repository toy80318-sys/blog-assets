<?php
if ( ! defined( 'ABSPATH' ) ) exit;
$view = isset( $view ) ? $view : UTLC_Router::view();
$user = $view['user'];
if ( ! $user ) {
	UTLC_Router::render( 'notfound', array( 'view' => $view ) );
	return;
}
$is_self  = is_user_logged_in() && get_current_user_id() === (int) $user->ID;
$karma    = (int) get_user_meta( $user->ID, '_utlc_karma', true );
$base_url = function_exists( 'utlc_user_url' ) ? utlc_user_url( $user ) : home_url( '/u/' . $user->user_nicename . '/' );
$tabs     = array(
	'posts'     => '게시글',
	'portfolio' => '포트폴리오',
	'comments'  => '댓글',
	'listings' => '판매 모델',
);
if ( $is_self ) {
	$tabs['purchases'] = '구매 내역';
	$tabs['sales']        = '판매 관리';
	$tabs['applications'] = '지원 현황';
}
$tab = $view['tab'];
?>
<div class="utlc-page">
	<div class="utlc-content">
		<div class="utlc-card utlc-profile-head">
			<?php echo function_exists( 'utlc_avatar' ) ? utlc_avatar( $user->ID, 72 ) : ''; // phpcs:ignore ?>
			<div class="utlc-profile-head__info">
				<h1><?php echo esc_html( $user->display_name ); ?></h1>
				<div class="utlc-muted">u/<?php echo esc_html( $user->user_nicename ); ?> <?php echo class_exists( 'UTLC_Levels' ) ? UTLC_Levels::badge( $user->ID ) : ''; // phpcs:ignore -- escaped in badge() ?></div>
				<?php if ( $is_self && class_exists( 'UTLC_Levels' ) && ( $utlc_next = UTLC_Levels::next_level_info( $user->ID ) ) ) : ?>
					<div class="utlc-muted utlc-level-next"><?php echo esc_html( sprintf( '다음 등급 Lv.%d %s까지: 글 %d개 · 카르마 %d점', $utlc_next['level'], $utlc_next['name'], $utlc_next['posts'], $utlc_next['karma'] ) ); ?></div>
				<?php endif; ?>
				<?php if ( function_exists( 'utlc_is_banned' ) && utlc_is_banned( $user->ID ) ) : ?>
					<span class="utlc-badge utlc-badge--danger">이용 제한</span>
				<?php endif; ?>
			</div>
			<div class="utlc-profile-head__stats">
				<div class="utlc-stat"><strong><?php echo esc_html( number_format_i18n( $karma ) ); ?></strong><span>카르마</span></div>
				<div class="utlc-stat"><strong><?php echo esc_html( mysql2date( 'Y.m.d', $user->user_registered ) ); ?></strong><span>가입일</span></div>
			</div>
		</div>

		<nav class="utlc-tabs">
			<?php foreach ( $tabs as $key => $label ) : ?>
				<a class="utlc-tab<?php echo $key === $tab ? ' is-active' : ''; ?>" href="<?php echo esc_url( 'posts' === $key ? $base_url : add_query_arg( 'tab', $key, $base_url ) ); ?>"><?php echo esc_html( $label ); ?></a>
			<?php endforeach; ?>
		</nav>

		<div class="utlc-profile-body">
			<?php
			if ( 'posts' === $tab || 'portfolio' === $tab ) {
				$feed = array( 'posts' => array(), 'pages' => 0 );
				$pf   = ( 'portfolio' === $tab && class_exists( 'UTLC_Core' ) ) ? UTLC_Core::board( 'portfolio' ) : null;
				if ( 'portfolio' === $tab && ! $pf ) {
					$feed = array( 'posts' => array(), 'pages' => 0 );
				} elseif ( class_exists( 'UTLC_Core' ) && method_exists( 'UTLC_Core', 'feed' ) ) {
					$feed = UTLC_Core::feed(
						array(
							'board_id'  => $pf ? (int) $pf->term_id : 0,
							'author_id' => (int) $user->ID,
							'sort'      => 'new',
							'page'      => $view['pg'],
							'per_page'  => (int) UTLC_Router::opt( 'posts_per_page', 20 ),
						)
					);
				}
				$ids   = wp_list_pluck( $feed['posts'], 'ID' );
				$votes = ( is_user_logged_in() && $ids && method_exists( 'UTLC_Core', 'user_votes' ) ) ? UTLC_Core::user_votes( get_current_user_id(), 'post', $ids ) : array();
				if ( $feed['posts'] ) {
					echo '<div class="utlc-feed">';
					foreach ( $feed['posts'] as $p ) {
						UTLC_Router::render( 'parts/post-card', array( 'post' => $p, 'user_vote' => isset( $votes[ $p->ID ] ) ? (int) $votes[ $p->ID ] : 0, 'show_board' => true ) );
					}
					echo '</div>';
					UTLC_Router::render( 'parts/pagination', array( 'pages' => (int) $feed['pages'], 'pg' => $view['pg'], 'base_url' => $base_url ) );
				} else {
					if ( 'portfolio' === $tab ) {
						echo '<div class="utlc-card utlc-empty"><p>' . esc_html( '아직 올린 포트폴리오가 없습니다.' ) . '</p>';
						if ( $is_self && $pf ) {
							echo '<a class="utlc-btn utlc-btn--primary" href="' . esc_url( utlc_submit_url( $pf ) ) . '">포트폴리오 올리기</a>';
						}
						echo '</div>';
					} else {
						echo '<div class="utlc-card utlc-empty"><p>' . esc_html( '작성한 게시글이 없습니다.' ) . '</p></div>';
					}
				}
			} elseif ( 'applications' === $tab ) {
				echo '<div class="utlc-card utlc-card--pad">';
				echo class_exists( 'UTLC_Recruit' ) ? UTLC_Recruit::render_profile_tab( $user ) : ''; // phpcs:ignore -- escaped by UTLC_Recruit
				echo '</div>';
			} elseif ( 'comments' === $tab ) {
				echo '<div class="utlc-card utlc-card--pad">';
				if ( class_exists( 'UTLC_Comments' ) && method_exists( 'UTLC_Comments', 'render_user_comments' ) ) {
					echo UTLC_Comments::render_user_comments( $user ); // phpcs:ignore -- escaped by C
				}
				echo '</div>';
			} else {
				echo '<div class="utlc-card utlc-card--pad">';
				if ( class_exists( 'UTLC_Market' ) && method_exists( 'UTLC_Market', 'render_profile_tab' ) ) {
					echo UTLC_Market::render_profile_tab( $tab, $user ); // phpcs:ignore -- escaped by D
				} else {
					echo '<p class="utlc-muted">' . esc_html( '표시할 내용이 없습니다.' ) . '</p>';
				}
				echo '</div>';
			}
			?>
		</div>
	</div>
	<aside class="utlc-sidebar">
		<div class="utlc-card utlc-side-card">
			<div class="utlc-side-card__head">u/<?php echo esc_html( $user->user_nicename ); ?></div>
			<div class="utlc-side-card__body">
				<?php if ( '' !== trim( (string) $user->description ) ) : ?>
					<p><?php echo esc_html( $user->description ); ?></p>
				<?php endif; ?>
				<div class="utlc-stats-row">
					<div class="utlc-stat"><strong><?php echo esc_html( number_format_i18n( $karma ) ); ?></strong><span>카르마</span></div>
					<div class="utlc-stat"><strong><?php echo esc_html( mysql2date( 'Y.m.d', $user->user_registered ) ); ?></strong><span>가입일</span></div>
				</div>
				<?php if ( $is_self ) : ?>
					<div class="utlc-side-card__actions">
						<a class="utlc-btn utlc-btn--ghost utlc-btn--sm" href="<?php echo esc_url( admin_url( 'profile.php' ) ); ?>">프로필 설정</a>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php if ( $is_self ) { do_action( 'utlc_profile_self_extra', $user ); } ?>
	</aside>
</div>
