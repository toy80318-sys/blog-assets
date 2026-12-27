<?php
/**
 * Members: sign-up gauge under the top bar, and the admin "회원 현황" screen,
 * dashboard widget and admin-bar counter.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class UTLC_Members {

	const CACHE = 'utlc_member_stats';

	public static function init() {
		add_action( 'utlc_after_topbar', array( __CLASS__, 'gauge' ) );
		add_action( 'user_register', array( __CLASS__, 'flush' ) );
		add_action( 'deleted_user', array( __CLASS__, 'flush' ) );

		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 30 );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'dashboard_widget' ) );
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 80 );
		add_action( 'admin_post_utlc_members_csv', array( __CLASS__, 'csv' ) );
	}

	/* ------------------------------------------------------------ numbers */

	public static function flush() {
		delete_transient( self::CACHE );
	}

	/** UTC 'Y-m-d H:i:s' of local (site time zone) midnight, $days_ago days back. */
	protected static function local_midnight_utc( $days_ago = 0 ) {
		$d = new DateTime( 'today', wp_timezone() );
		if ( $days_ago ) {
			$d->modify( '-' . (int) $days_ago . ' days' );
		}
		$d->setTimezone( new DateTimeZone( 'UTC' ) );
		return $d->format( 'Y-m-d H:i:s' );
	}

	public static function stats() {
		$s = get_transient( self::CACHE );
		if ( is_array( $s ) ) {
			return $s;
		}
		global $wpdb;
		$count = function ( $since ) use ( $wpdb ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->users} WHERE user_registered >= %s", $since ) );
		};
		$s = array(
			'total' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->users}" ), // phpcs:ignore
			'today' => $count( self::local_midnight_utc( 0 ) ),
			'week'  => $count( self::local_midnight_utc( 6 ) ),
			'month' => $count( self::local_midnight_utc( 29 ) ),
		);
		set_transient( self::CACHE, $s, 10 * MINUTE_IN_SECONDS );
		return $s;
	}

	/** Goal shown on the gauge: the setting, or the next round milestone. */
	public static function goal( $total ) {
		$set = function_exists( 'utlc_opt' ) ? (int) utlc_opt( 'member_goal' ) : 0;
		if ( $set > $total ) {
			return $set;
		}
		foreach ( array( 100, 300, 500, 1000, 2000, 3000, 5000, 10000, 20000, 50000, 100000 ) as $m ) {
			if ( $m > $total ) {
				return $m;
			}
		}
		return (int) ( ceil( ( $total + 1 ) / 100000 ) * 100000 );
	}

	/** Sign-up order of a member (1 = first member). */
	public static function member_number( $user_id ) {
		$u = get_userdata( (int) $user_id );
		if ( ! $u ) {
			return 0;
		}
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->users} WHERE user_registered < %s OR ( user_registered = %s AND ID <= %d )", $u->user_registered, $u->user_registered, $u->ID ) );
	}

	/* ------------------------------------------------------------ front gauge */

	public static function gauge() {
		if ( function_exists( 'utlc_opt' ) && null !== utlc_opt( 'member_gauge' ) && ! utlc_opt( 'member_gauge' ) ) {
			return;
		}
		$s    = self::stats();
		$goal = self::goal( $s['total'] );
		$pct  = $goal ? max( 2, min( 100, round( $s['total'] * 100 / $goal ) ) ) : 100;
		$uid  = get_current_user_id();
		?>
		<div class="utlc-gauge" role="group" aria-label="<?php echo esc_attr( '가입 회원 현황' ); ?>">
			<div class="utlc-gauge__in">
				<span class="utlc-gauge__label">🙌 회원 <strong><?php echo esc_html( number_format_i18n( $s['total'] ) ); ?>명</strong></span>
				<span class="utlc-gauge__track" role="progressbar" aria-valuemin="0" aria-valuemax="<?php echo (int) $goal; ?>" aria-valuenow="<?php echo (int) $s['total']; ?>" aria-label="<?php echo esc_attr( sprintf( '목표 %s명 중 %s명', number_format_i18n( $goal ), number_format_i18n( $s['total'] ) ) ); ?>">
					<span class="utlc-gauge__fill" style="width:<?php echo (int) $pct; ?>%"></span>
				</span>
				<span class="utlc-gauge__goal">목표 <?php echo esc_html( number_format_i18n( $goal ) ); ?>명</span>
				<?php if ( $s['today'] > 0 ) : ?>
					<span class="utlc-gauge__today">오늘 +<?php echo esc_html( number_format_i18n( $s['today'] ) ); ?></span>
				<?php endif; ?>
				<?php if ( $uid ) : ?>
					<span class="utlc-gauge__me"><?php echo esc_html( sprintf( '나는 %s번째 회원', number_format_i18n( self::member_number( $uid ) ) ) ); ?></span>
				<?php else : ?>
					<a class="utlc-gauge__join" href="<?php echo esc_url( function_exists( 'utlc_join_url' ) ? utlc_join_url() : home_url( '/join/' ) ); ?>"><?php echo esc_html( sprintf( '%s번째 회원 되기 →', number_format_i18n( $s['total'] + 1 ) ) ); ?></a>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/* ------------------------------------------------------------ admin */

	public static function menu() {
		add_submenu_page( 'utlc-community', '회원 현황', '회원 현황', 'list_users', 'utlc-members', array( __CLASS__, 'page' ) );
		// Also reachable from the Users menu for staff who cannot open the community menu.
		add_users_page( '회원 현황', '회원 현황', 'list_users', 'utlc-members-users', array( __CLASS__, 'page' ) );
	}

	public static function admin_bar( $bar ) {
		if ( ! is_admin_bar_showing() || ! current_user_can( 'list_users' ) ) {
			return;
		}
		$s = self::stats();
		$bar->add_node(
			array(
				'id'    => 'utlc-members',
				'title' => '👥 회원 ' . number_format_i18n( $s['total'] ) . ( $s['today'] ? ' (오늘 +' . number_format_i18n( $s['today'] ) . ')' : '' ),
				'href'  => admin_url( 'users.php?page=utlc-members-users' ),
			)
		);
	}

	public static function dashboard_widget() {
		if ( current_user_can( 'list_users' ) ) {
			wp_add_dashboard_widget( 'utlc_members_widget', '👥 커뮤니티 회원 현황', array( __CLASS__, 'widget' ) );
		}
	}

	public static function widget() {
		$s = self::stats();
		echo '<p style="font-size:15px">전체 <strong>' . esc_html( number_format_i18n( $s['total'] ) ) . '명</strong> · 오늘 +' . esc_html( number_format_i18n( $s['today'] ) ) . ' · 7일 +' . esc_html( number_format_i18n( $s['week'] ) ) . ' · 30일 +' . esc_html( number_format_i18n( $s['month'] ) ) . '</p>';
		echo '<ul>';
		foreach ( get_users( array( 'orderby' => 'registered', 'order' => 'DESC', 'number' => 5 ) ) as $u ) {
			echo '<li>' . esc_html( $u->display_name . ' (' . $u->user_login . ')' ) . ' — ' . esc_html( mysql2date( 'Y.m.d H:i', get_date_from_gmt( $u->user_registered ) ) ) . '</li>';
		}
		echo '</ul><p><a class="button" href="' . esc_url( admin_url( 'users.php?page=utlc-members-users' ) ) . '">회원 현황 자세히 보기</a></p>';
	}

	/** Sign-ups per local day for the last $days days, oldest first. */
	protected static function daily( $days = 30 ) {
		global $wpdb;
		$since = self::local_midnight_utc( $days - 1 );
		$rows  = $wpdb->get_col( $wpdb->prepare( "SELECT user_registered FROM {$wpdb->users} WHERE user_registered >= %s", $since ) );
		$out   = array();
		$tz    = wp_timezone();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$d = new DateTime( 'today', $tz );
			$d->modify( '-' . $i . ' days' );
			$out[ $d->format( 'Y-m-d' ) ] = 0;
		}
		foreach ( $rows as $r ) {
			$d = new DateTime( $r, new DateTimeZone( 'UTC' ) );
			$d->setTimezone( $tz );
			$k = $d->format( 'Y-m-d' );
			if ( isset( $out[ $k ] ) ) {
				$out[ $k ]++;
			}
		}
		return $out;
	}

	public static function page() {
		if ( ! current_user_can( 'list_users' ) ) {
			wp_die( esc_html( '권한이 없습니다.' ) );
		}
		self::flush();
		$s     = self::stats();
		$goal  = self::goal( $s['total'] );
		$daily = self::daily( 30 );
		$max   = max( 1, max( $daily ) );
		$paged = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore
		$q     = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore
		$per   = 50;
		$args  = array( 'orderby' => 'registered', 'order' => 'DESC', 'number' => $per, 'paged' => $paged, 'count_total' => true );
		if ( '' !== $q ) {
			$args['search']         = '*' . $q . '*';
			$args['search_columns'] = array( 'user_login', 'user_email', 'display_name', 'user_nicename' );
		}
		$uq    = new WP_User_Query( $args );
		$pages = max( 1, (int) ceil( $uq->get_total() / $per ) );
		$page_slug = isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : 'utlc-members'; // phpcs:ignore
		$base  = admin_url( ( 'utlc-members-users' === $page_slug ? 'users.php' : 'admin.php' ) . '?page=' . $page_slug );
		?>
		<div class="wrap utlc-members-admin">
			<h1 class="wp-heading-inline">회원 현황</h1>
			<a class="page-title-action" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=utlc_members_csv' ), 'utlc_members_csv' ) ); ?>">전체 회원 CSV 내려받기</a>
			<style>
				.utlc-m-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin:16px 0}
				.utlc-m-card{background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:14px 16px}
				.utlc-m-card b{display:block;font-size:28px;line-height:1.2}
				.utlc-m-card span{color:#646970}
				.utlc-m-gauge{height:12px;background:#f0f0f1;border-radius:99px;overflow:hidden;margin:6px 0 2px}
				.utlc-m-gauge i{display:block;height:100%;background:#ff4500;border-radius:99px}
				.utlc-m-chart{display:flex;align-items:flex-end;gap:3px;height:140px;background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:12px 12px 0}
				.utlc-m-bar{flex:1;display:flex;flex-direction:column;justify-content:flex-end;align-items:center;height:100%;font-size:10px;color:#646970}
				.utlc-m-bar i{display:block;width:100%;background:#ff4500;border-radius:3px 3px 0 0;min-height:2px}
				.utlc-m-axis{display:flex;justify-content:space-between;color:#646970;font-size:12px;margin:4px 2px 16px}
			</style>
			<div class="utlc-m-cards">
				<div class="utlc-m-card"><b><?php echo esc_html( number_format_i18n( $s['total'] ) ); ?></b><span>전체 회원</span>
					<div class="utlc-m-gauge"><i style="width:<?php echo (int) min( 100, round( $s['total'] * 100 / max( 1, $goal ) ) ); ?>%"></i></div>
					<span>목표 <?php echo esc_html( number_format_i18n( $goal ) ); ?>명</span></div>
				<div class="utlc-m-card"><b>+<?php echo esc_html( number_format_i18n( $s['today'] ) ); ?></b><span>오늘 가입</span></div>
				<div class="utlc-m-card"><b>+<?php echo esc_html( number_format_i18n( $s['week'] ) ); ?></b><span>최근 7일</span></div>
				<div class="utlc-m-card"><b>+<?php echo esc_html( number_format_i18n( $s['month'] ) ); ?></b><span>최근 30일</span></div>
			</div>

			<h2>최근 30일 일별 가입</h2>
			<div class="utlc-m-chart">
				<?php foreach ( $daily as $day => $n ) : ?>
					<div class="utlc-m-bar" title="<?php echo esc_attr( $day . ' · ' . $n . '명' ); ?>"><?php echo $n ? (int) $n : ''; ?><i style="height:<?php echo (int) round( $n * 100 / $max ); ?>%"></i></div>
				<?php endforeach; ?>
			</div>
			<div class="utlc-m-axis"><span><?php echo esc_html( substr( (string) key( $daily ), 5 ) ); ?></span><span>오늘</span></div>

			<form method="get" action="<?php echo esc_url( $base ); ?>" style="margin:8px 0">
				<input type="hidden" name="page" value="<?php echo esc_attr( $page_slug ); ?>">
				<input type="search" name="s" value="<?php echo esc_attr( $q ); ?>" placeholder="아이디·이메일·닉네임">
				<button class="button">검색</button>
				<span class="description"><?php echo esc_html( sprintf( '%s명', number_format_i18n( $uq->get_total() ) ) ); ?></span>
			</form>
			<table class="widefat striped">
				<thead><tr><th>#</th><th>닉네임 (아이디)</th><th>이메일</th><th>가입일</th><th>등급</th><th>카르마</th><th>글</th><th>초대한 회원</th></tr></thead>
				<tbody>
				<?php if ( ! $uq->get_results() ) : ?>
					<tr><td colspan="8">회원이 없습니다.</td></tr>
				<?php endif; ?>
				<?php foreach ( $uq->get_results() as $u ) : ?>
					<?php
					$ref  = (int) get_user_meta( $u->ID, '_utlc_referred_by', true );
					$refu = $ref ? get_userdata( $ref ) : null;
					?>
					<tr>
						<td><?php echo esc_html( number_format_i18n( self::member_number( $u->ID ) ) ); ?></td>
						<td><a href="<?php echo esc_url( get_edit_user_link( $u->ID ) ); ?>"><?php echo esc_html( $u->display_name ); ?></a> <span class="description">(<?php echo esc_html( $u->user_login ); ?>)</span>
							<?php if ( function_exists( 'utlc_user_url' ) ) : ?> · <a href="<?php echo esc_url( utlc_user_url( $u ) ); ?>" target="_blank" rel="noopener">프로필</a><?php endif; ?></td>
						<td><?php echo esc_html( $u->user_email ); ?></td>
						<td><?php echo esc_html( mysql2date( 'Y.m.d H:i', get_date_from_gmt( $u->user_registered ) ) ); ?></td>
						<td><?php echo class_exists( 'UTLC_Levels' ) ? UTLC_Levels::badge( $u->ID ) : ''; // phpcs:ignore -- escaped in badge() ?></td>
						<td><?php echo esc_html( number_format_i18n( (int) get_user_meta( $u->ID, '_utlc_karma', true ) ) ); ?></td>
						<td><?php echo esc_html( class_exists( 'UTLC_Levels' ) ? number_format_i18n( UTLC_Levels::post_count( $u->ID ) ) : '' ); ?></td>
						<td><?php echo $refu ? esc_html( $refu->display_name ) : '—'; ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php if ( $pages > 1 ) : ?>
				<p class="tablenav-pages" style="margin-top:12px">
					<?php
					echo wp_kses_post(
						paginate_links(
							array(
								'base'    => add_query_arg( 'paged', '%#%', '' !== $q ? add_query_arg( 's', rawurlencode( $q ), $base ) : $base ),
								'format'  => '',
								'current' => $paged,
								'total'   => $pages,
							)
						)
					);
					?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	public static function csv() {
		if ( ! current_user_can( 'list_users' ) ) {
			wp_die( esc_html( '권한이 없습니다.' ) );
		}
		check_admin_referer( 'utlc_members_csv' );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=members-' . gmdate( 'Ymd' ) . '.csv' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" );
		$safe = function ( $v ) {
			$v = (string) $v;
			return preg_match( '/^[=+\-@\t\r]/', $v ) ? "'" . $v : $v;
		};
		fputcsv( $out, array( '번호', '아이디', '닉네임', '이메일', '가입일', '등급', '카르마', '글 수', '초대한 회원' ) );
		$n = 0;
		foreach ( get_users( array( 'orderby' => 'registered', 'order' => 'ASC', 'number' => -1 ) ) as $u ) {
			$n++;
			$ref = (int) get_user_meta( $u->ID, '_utlc_referred_by', true );
			$rf  = $ref ? get_userdata( $ref ) : null;
			fputcsv(
				$out,
				array_map(
					$safe,
					array(
						$n,
						$u->user_login,
						$u->display_name,
						$u->user_email,
						get_date_from_gmt( $u->user_registered ),
						class_exists( 'UTLC_Levels' ) ? 'Lv.' . UTLC_Levels::user_level( $u->ID ) : '',
						(int) get_user_meta( $u->ID, '_utlc_karma', true ),
						class_exists( 'UTLC_Levels' ) ? UTLC_Levels::post_count( $u->ID ) : '',
						$rf ? $rf->user_login : '',
					)
				)
			);
		}
		fclose( $out );
		exit;
	}
}
