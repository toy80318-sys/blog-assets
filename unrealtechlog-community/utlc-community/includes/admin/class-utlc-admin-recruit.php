<?php
/**
 * wp-admin: 지원서 관리 (all applications) and member level column on the Users screen.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class UTLC_Admin_Recruit {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_post_utlc_admin_application', array( __CLASS__, 'handle_status' ) );
		add_action( 'admin_post_utlc_admin_applications_csv', array( __CLASS__, 'handle_csv' ) );
		add_filter( 'manage_users_columns', array( __CLASS__, 'user_columns' ) );
		add_filter( 'manage_users_custom_column', array( __CLASS__, 'user_column' ), 10, 3 );
	}

	public static function menu() {
		add_submenu_page( 'utlc-community', '지원서 관리', '지원서 관리', 'moderate_comments', 'utlc-applications', array( __CLASS__, 'page' ) );
	}

	protected static function table() {
		global $wpdb;
		return $wpdb->prefix . 'utlc_applications';
	}

	protected static function statuses() {
		return class_exists( 'UTLC_Recruit' ) ? UTLC_Recruit::STATUSES : array( 'received' => '접수' );
	}

	/** Rows for the current filter (status, source = all|apply|post). */
	protected static function rows( $status, $source, $limit, $offset ) {
		global $wpdb;
		$t      = self::table();
		$where  = array( '1=1' );
		$params = array();
		if ( '' !== $status ) {
			$where[]  = 'status = %s';
			$params[] = $status;
		}
		if ( 'apply' === $source ) {
			$where[] = 'post_id = 0';
		} elseif ( 'post' === $source ) {
			$where[] = 'post_id > 0';
		}
		$w     = implode( ' AND ', $where );
		$total = (int) $wpdb->get_var( $params ? $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE {$w}", $params ) : "SELECT COUNT(*) FROM {$t} WHERE {$w}" ); // phpcs:ignore
		$sql   = "SELECT * FROM {$t} WHERE {$w} ORDER BY id DESC";
		if ( $limit > 0 ) {
			$sql     .= ' LIMIT %d OFFSET %d';
			$params[] = $limit;
			$params[] = $offset;
		}
		$rows = $params ? $wpdb->get_results( $wpdb->prepare( $sql, $params ) ) : $wpdb->get_results( $sql ); // phpcs:ignore
		return array( $rows, $total );
	}

	protected static function filters() {
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore
		$source = isset( $_GET['source'] ) ? sanitize_key( wp_unslash( $_GET['source'] ) ) : ''; // phpcs:ignore
		if ( ! array_key_exists( $status, self::statuses() ) ) {
			$status = '';
		}
		if ( ! in_array( $source, array( 'apply', 'post' ), true ) ) {
			$source = '';
		}
		return array( $status, $source );
	}

	public static function page() {
		if ( ! current_user_can( 'moderate_comments' ) ) {
			return;
		}
		list( $status, $source ) = self::filters();
		$pg       = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore
		$per      = 30;
		list( $rows, $total ) = self::rows( $status, $source, $per, ( $pg - 1 ) * $per );
		$base     = admin_url( 'admin.php?page=utlc-applications' );
		$csv      = wp_nonce_url( add_query_arg( array( 'action' => 'utlc_admin_applications_csv', 'status' => $status, 'source' => $source ), admin_url( 'admin-post.php' ) ), 'utlc_applications_csv' );
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline">지원서 관리</h1>
			<a class="page-title-action" href="<?php echo esc_url( $csv ); ?>">CSV 내려받기</a>
			<p class="description">채용 공고·실무 참여 글에 들어온 지원서와 <a href="<?php echo esc_url( home_url( '/apply/' ) ); ?>" target="_blank">/apply/</a> 실무 참여 신청서를 모두 모아 봅니다. 지원자 개인정보는 모집 목적으로만 사용하세요.</p>
			<?php if ( ! empty( $_GET['updated'] ) ) : // phpcs:ignore ?>
				<div class="notice notice-success is-dismissible"><p>상태를 바꿨습니다.</p></div>
			<?php endif; ?>
			<ul class="subsubsub">
				<li><a href="<?php echo esc_url( $base ); ?>"<?php echo ( '' === $status && '' === $source ) ? ' class="current"' : ''; ?>>전체</a> |</li>
				<li><a href="<?php echo esc_url( add_query_arg( 'source', 'apply', $base ) ); ?>"<?php echo 'apply' === $source ? ' class="current"' : ''; ?>>실무 참여 신청(/apply/)</a> |</li>
				<li><a href="<?php echo esc_url( add_query_arg( 'source', 'post', $base ) ); ?>"<?php echo 'post' === $source ? ' class="current"' : ''; ?>>공고 지원</a> |</li>
				<?php
				$i = 0;
				$n = count( self::statuses() );
				foreach ( self::statuses() as $k => $l ) :
					$i++;
					?>
					<li><a href="<?php echo esc_url( add_query_arg( 'status', $k, $base ) ); ?>"<?php echo $k === $status ? ' class="current"' : ''; ?>><?php echo esc_html( $l ); ?></a><?php echo $i < $n ? ' |' : ''; ?></li>
				<?php endforeach; ?>
			</ul>
			<table class="widefat striped" style="margin-top:12px">
				<thead><tr><th>지원일</th><th>지원 대상</th><th>지원자</th><th>연락처</th><th>포트폴리오</th><th>내용</th><th>상태</th></tr></thead>
				<tbody>
				<?php if ( ! $rows ) : ?>
					<tr><td colspan="7">지원서가 없습니다.</td></tr>
				<?php endif; ?>
				<?php foreach ( $rows as $a ) :
					$au = get_userdata( (int) $a->applicant_id );
					?>
					<tr>
						<td><?php echo esc_html( get_date_from_gmt( $a->created_at, 'Y-m-d H:i' ) ); ?></td>
						<td>
							<?php if ( (int) $a->post_id ) : ?>
								<a href="<?php echo esc_url( get_permalink( (int) $a->post_id ) ); ?>" target="_blank"><?php echo esc_html( get_the_title( (int) $a->post_id ) ); ?></a>
							<?php else : ?>
								실무 참여 신청
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( $a->name ); ?><?php if ( $au ) : ?><br><a href="<?php echo esc_url( get_edit_user_link( $au->ID ) ); ?>"><?php echo esc_html( $au->user_login ); ?></a><?php endif; ?></td>
						<td><?php echo esc_html( $a->contact ); ?></td>
						<td><?php echo $a->portfolio ? '<a href="' . esc_url( $a->portfolio ) . '" target="_blank" rel="noopener nofollow">열기 ↗</a>' : '-'; ?></td>
						<td style="max-width:360px"><?php echo nl2br( esc_html( wp_trim_words( $a->message, 60, '…' ) ) ); ?></td>
						<td>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="utlc_admin_application">
								<input type="hidden" name="id" value="<?php echo (int) $a->id; ?>">
								<?php wp_nonce_field( 'utlc_admin_application_' . (int) $a->id ); ?>
								<select name="status">
									<?php foreach ( self::statuses() as $k => $l ) : ?>
										<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $a->status, $k ); ?>><?php echo esc_html( $l ); ?></option>
									<?php endforeach; ?>
								</select>
								<button class="button button-small" type="submit">저장</button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php
			$pages = (int) ceil( $total / $per );
			if ( $pages > 1 ) {
				echo '<div class="tablenav"><div class="tablenav-pages">';
				echo paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $pg, 'total' => $pages ) ); // phpcs:ignore
				echo '</div></div>';
			}
			?>
		</div>
		<?php
	}

	public static function handle_status() {
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		check_admin_referer( 'utlc_admin_application_' . $id );
		if ( ! current_user_can( 'moderate_comments' ) ) {
			wp_die( esc_html( '권한이 없습니다.' ), '', array( 'response' => 403 ) );
		}
		$status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
		if ( $id && array_key_exists( $status, self::statuses() ) ) {
			global $wpdb;
			$wpdb->update( self::table(), array( 'status' => $status ), array( 'id' => $id ), array( '%s' ), array( '%d' ) );
		}
		wp_safe_redirect( add_query_arg( 'updated', 1, wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=utlc-applications' ) ) );
		exit;
	}

	public static function handle_csv() {
		check_admin_referer( 'utlc_applications_csv' );
		if ( ! current_user_can( 'moderate_comments' ) ) {
			wp_die( esc_html( '권한이 없습니다.' ), '', array( 'response' => 403 ) );
		}
		list( $status, $source ) = self::filters();
		list( $rows ) = self::rows( $status, $source, 0, 0 );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="applications-' . gmdate( 'Ymd' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // BOM so Excel opens Korean correctly.
		fputcsv( $out, array( '지원일', '지원 대상', '이름', '연락처', '포트폴리오', '내용', '상태' ) );
		$labels = self::statuses();
		foreach ( $rows as $a ) {
			$cells = array(
				get_date_from_gmt( $a->created_at, 'Y-m-d H:i' ),
				(int) $a->post_id ? get_the_title( (int) $a->post_id ) : '실무 참여 신청',
				$a->name,
				$a->contact,
				$a->portfolio,
				$a->message,
				isset( $labels[ $a->status ] ) ? $labels[ $a->status ] : $a->status,
			);
			// Neutralise spreadsheet formulas in user-supplied cells.
			foreach ( $cells as &$c ) {
				$c = (string) $c;
				if ( '' !== $c && in_array( $c[0], array( '=', '+', '-', '@' ), true ) ) {
					$c = "'" . $c;
				}
			}
			unset( $c );
			fputcsv( $out, $cells );
		}
		fclose( $out );
		exit;
	}

	public static function user_columns( $cols ) {
		$cols['utlc_level'] = '커뮤니티 등급';
		return $cols;
	}

	public static function user_column( $val, $col, $user_id ) {
		if ( 'utlc_level' !== $col || ! class_exists( 'UTLC_Levels' ) ) {
			return $val;
		}
		$lv  = UTLC_Levels::user_level( $user_id );
		$set = (int) get_user_meta( $user_id, '_utlc_level', true ) > 0 ? ' (지정)' : '';
		return esc_html( 'Lv.' . $lv . ' ' . UTLC_Levels::name( $lv ) . $set );
	}
}
