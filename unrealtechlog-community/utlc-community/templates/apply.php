<?php
/**
 * /apply/ — 실무 참여 신청 (general application to join real projects).
 */
if ( ! defined( 'ABSPATH' ) ) exit;
$projects = class_exists( 'UTLC_Core' ) ? UTLC_Core::board( 'projects' ) : null;
$jobs     = class_exists( 'UTLC_Core' ) ? UTLC_Core::board( 'jobs' ) : null;
?>
<div class="utlc-page">
	<div class="utlc-content">
		<div class="utlc-card utlc-card--pad utlc-apply-page">
			<h1>실무 참여 신청</h1>
			<p class="utlc-muted">언리얼테크로그와 빅픽쳐랩이 진행하는 시네마틱·게임·광고·AI 영상 프로젝트에 참여하고 싶다면 신청서를 남겨 주세요. 분야와 일정이 맞는 프로젝트가 생기면 연락드립니다.</p>
			<ul class="utlc-apply-page__steps">
				<li>1. 신청서 작성 (포트폴리오 링크가 있으면 검토가 빨라요)</li>
				<li>2. 운영진 검토 후 상태가 프로필의 <strong>지원 현황</strong>에 표시됩니다</li>
				<li>3. 참여가 확정되면 남긴 연락처로 안내드립니다</li>
			</ul>
			<?php echo class_exists( 'UTLC_Recruit' ) ? UTLC_Recruit::apply_box( 0 ) : ''; // phpcs:ignore -- escaped by UTLC_Recruit ?>
		</div>
	</div>
	<aside class="utlc-sidebar">
		<div class="utlc-card utlc-side-card">
			<div class="utlc-side-card__head">모집 중인 공고 보기</div>
			<div class="utlc-side-card__body">
				<?php if ( $projects ) : ?>
					<p><a href="<?php echo esc_url( utlc_board_url( $projects ) ); ?>">🛠️ r/projects 실무 참여</a></p>
				<?php endif; ?>
				<?php if ( $jobs ) : ?>
					<p><a href="<?php echo esc_url( utlc_board_url( $jobs ) ); ?>">💼 r/jobs 채용 공고</a></p>
				<?php endif; ?>
				<p class="utlc-muted">특정 공고에 지원하려면 그 글 아래의 지원하기 버튼을 쓰세요.</p>
			</div>
		</div>
	</aside>
</div>
