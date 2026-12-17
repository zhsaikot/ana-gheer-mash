<?php
/**
 * ZHS Site Audit and SEO Diagnostics - Dashboard View Template
 *
 * Modern SaaS UI template for the SEO Inspector & Site Audit dashboard.
 *
 * @package    ZHS_Site_Audit_SEO_Diagnostics
 * @subpackage ZHS_Site_Audit_SEO_Diagnostics/templates
 * @author     MD. Ziaul Hasan <https://mdziaulhasan.com/>
 * @license    GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Retrieve active cached audit matching the user's persistent scope
$active_info     = $this->engine->get_active_cached_audit();
$initial_audit   = $active_info['audit'];
$active_scope    = $active_info['scope'];

$overall_score   = $initial_audit['score'] ?? 0;
$grade           = $initial_audit['grade'] ?? 'N/A';
$grade_label     = $initial_audit['grade_label'] ?? '';
$passed_count    = $initial_audit['passed_count'] ?? 0;
$partial_count   = $initial_audit['partial_count'] ?? 0;
$failed_count    = $initial_audit['failed_count'] ?? 0;
$categories      = $initial_audit['category_scores'] ?? array();
$checks          = $initial_audit['checks'] ?? array();
$site_url        = $initial_audit['site_url'] ?? home_url( '/' );
$page_name       = $initial_audit['page_name'] ?? __( 'Front Page (Homepage)', 'zhs-site-audit-seo-diagnostics' );
$page_url        = $initial_audit['page_url'] ?? $site_url;
$audit_mode      = $active_scope['mode'] ?? ( $initial_audit['audit_mode'] ?? 'single' );
$scope_label     = ( $audit_mode === 'single' ) ? $page_name : ( $initial_audit['scope_label'] ?? $page_name );
$scannable_pages = $initial_audit['scannable_pages'] ?? $this->engine->get_scannable_pages();
$last_audit      = ! empty( $initial_audit['formatted_date'] ) ? $initial_audit['formatted_date'] : current_time( 'mysql' );
$active_urls     = ! empty( $active_scope['target_urls'] ) ? $active_scope['target_urls'] : ( $initial_audit['scanned_urls'] ?? array( home_url( '/' ) ) );
$llms_status     = $this->llms_txt ? $this->llms_txt->get_status_payload() : array( 'enabled' => false, 'include_pages' => true, 'include_posts' => true, 'custom_notes' => '', 'url' => home_url( '/llms.txt' ), 'has_physical' => false, 'preview_markdown' => '' );
$digest_status   = $this->digest ? $this->digest->get_status_payload() : array( 'enabled' => false, 'frequency' => 'monthly', 'recipient' => get_option( 'admin_email' ), 'next_scheduled' => '' );
$alt_helper      = $this->quick_fix ? $this->quick_fix->get_alt_text_plugin_helper() : array( 'url' => admin_url( 'plugin-install.php?tab=plugin-information&plugin=zhs-ai-alt-text-generator' ), 'label' => __( 'Fix with ZHS AI Alt Text Generator', 'zhs-site-audit-seo-diagnostics' ) );
?>

<div id="seo-inspector-app" class="si-dashboard-wrap">

	<!-- Top Notification Banner (Live Scanning / Errors) -->
	<div id="si-notification-banner" class="si-notification" style="display: none;">
		<div class="si-notification-icon">
			<svg class="si-spin" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M21 12a9 9 0 1 1-6.219-8.56"></path></svg>
		</div>
		<div class="si-notification-text" id="si-notification-msg"><?php esc_html_e( 'Running live SEO audit...', 'zhs-site-audit-seo-diagnostics' ); ?></div>
	</div>

	<!-- SaaS Top Bar Header -->
	<header class="si-topbar">
		<div class="si-topbar-brand">
			<div class="si-brand-icon">
				<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
					<circle cx="11" cy="11" r="8"></circle>
					<line x1="21" y1="21" x2="16.65" y2="16.65"></line>
					<path d="M11 8v6"></path>
					<path d="M8 11h6"></path>
				</svg>
			</div>
			<div class="si-brand-info">
				<div class="si-brand-title-row">
					<h1 class="si-brand-title"><?php esc_html_e( 'ZHS Site Audit &amp; SEO Diagnostics', 'zhs-site-audit-seo-diagnostics' ); ?></h1>
					<span class="si-badge-version">v<?php echo esc_html( ZHS_AUDIT_VERSION ); ?></span>
				</div>
				<div class="si-brand-meta">
					<span class="si-audited-page-chip">
						<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"></circle><line x1="2" y1="12" x2="22" y2="12"></line><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"></path></svg>
						<strong id="si-current-page-name"><?php echo esc_html( $scope_label ); ?></strong>
					</span>
					<span class="si-meta-divider">&bull;</span>
					<span class="si-site-url">
						<span class="si-status-dot online"></span>
						<a id="si-current-page-url" href="<?php echo esc_url( $page_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $page_url ); ?></a>
					</span>
					<span class="si-meta-divider">&bull;</span>
					<span class="si-last-scan">
						<?php esc_html_e( 'Last Audited:', 'zhs-site-audit-seo-diagnostics' ); ?>
						<strong id="si-last-audit-time"><?php echo esc_html( $last_audit ); ?></strong>
					</span>
				</div>
			</div>
		</div>

		<div class="si-topbar-actions">
			<!-- Multi-Page & Full Website Selector Dropdown -->
			<div class="si-multiselect-dropdown" id="si-multiselect-wrap">
				<button type="button" class="si-multiselect-trigger" id="si-multiselect-trigger" aria-haspopup="true" aria-expanded="false" title="<?php esc_attr_e( 'Select pages to audit or scan full website', 'zhs-site-audit-seo-diagnostics' ); ?>">
					<span class="si-ms-icon">
						<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"></circle><line x1="2" y1="12" x2="22" y2="12"></line><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"></path></svg>
					</span>
					<span class="si-multiselect-label" id="si-multiselect-label">
						<?php
						if ( 'full_site' === $audit_mode ) {
							echo esc_html__( 'Full Website Audit', 'zhs-site-audit-seo-diagnostics' );
						} elseif ( 'single' === $audit_mode ) {
							echo esc_html( $scope_label );
						} else {
							/* translators: %d: Total number of selected pages */
							printf( esc_html__( '%d Pages Selected', 'zhs-site-audit-seo-diagnostics' ), (int) count( $active_urls ) );
						}
						?>
					</span>
					<span class="si-multiselect-badge" id="si-multiselect-badge"><?php echo esc_html( ( $audit_mode === 'full_site' ) ? 'All' : ( ( $audit_mode === 'single' ) ? '1' : (string) count( $active_urls ) ) ); ?></span>
					<svg class="si-ms-chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"></polyline></svg>
				</button>

				<!-- Dropdown Popover Panel -->
				<div class="si-multiselect-panel" id="si-multiselect-panel" style="display: none;">
					<div class="si-ms-panel-header">
						<div class="si-ms-search-wrap">
							<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
							<input type="text" id="si-ms-search-input" class="si-ms-search-input" placeholder="<?php esc_attr_e( 'Filter pages & posts...', 'zhs-site-audit-seo-diagnostics' ); ?>">
						</div>
						<div class="si-ms-actions">
							<button type="button" class="si-ms-btn-link" id="si-ms-select-all"><?php esc_html_e( 'Select All', 'zhs-site-audit-seo-diagnostics' ); ?></button>
							<span class="si-ms-sep">&bull;</span>
							<button type="button" class="si-ms-btn-link" id="si-ms-clear-all"><?php esc_html_e( 'Clear', 'zhs-site-audit-seo-diagnostics' ); ?></button>
						</div>
					</div>

					<div class="si-ms-options-list" id="si-ms-options-list">
						<!-- Master Option: Full Website Audit -->
						<label class="si-ms-item master-item" for="si-cb-full-site">
							<input type="checkbox" id="si-cb-full-site" class="si-ms-checkbox master-checkbox" value="__full_site__" <?php checked( $audit_mode, 'full_site' ); ?>>
							<div class="si-ms-item-body">
								<div class="si-ms-item-title-row">
									<strong class="si-ms-item-title"><?php esc_html_e( 'Full Website Audit', 'zhs-site-audit-seo-diagnostics' ); ?></strong>
									<span class="si-ms-tag tag-master"><?php esc_html_e( 'Recommended', 'zhs-site-audit-seo-diagnostics' ); ?></span>
								</div>
								<span class="si-ms-item-desc"><?php esc_html_e( 'Scan all core published pages & posts across the entire site', 'zhs-site-audit-seo-diagnostics' ); ?></span>
							</div>
						</label>

						<div class="si-ms-divider">
							<span><?php esc_html_e( 'Or select individual pages to audit:', 'zhs-site-audit-seo-diagnostics' ); ?></span>
						</div>

						<!-- Scannable Pages List -->
						<?php if ( ! empty( $scannable_pages ) ) : ?>
							<?php foreach ( $scannable_pages as $idx => $sp ) :
								$is_front   = ( $sp['id'] === 'front' );
								$tag_class  = $is_front ? 'tag-front' : ( strpos( $sp['title'], 'Post' ) !== false ? 'tag-post' : 'tag-page' );
								$tag_name   = $is_front ? __( 'Front Page', 'zhs-site-audit-seo-diagnostics' ) : ( strpos( $sp['title'], 'Post' ) !== false ? __( 'Post', 'zhs-site-audit-seo-diagnostics' ) : __( 'Page', 'zhs-site-audit-seo-diagnostics' ) );
								$is_checked = ( $audit_mode === 'full_site' ) ? true : in_array( $sp['url'], $active_urls, true );
							?>
								<label class="si-ms-item page-item" data-search="<?php echo esc_attr( strtolower( $sp['title'] . ' ' . $sp['url'] ) ); ?>">
									<input type="checkbox" class="si-ms-checkbox page-checkbox" value="<?php echo esc_url( $sp['url'] ); ?>" data-title="<?php echo esc_attr( $sp['title'] ); ?>" <?php checked( $is_checked ); ?>>
									<div class="si-ms-item-body">
										<div class="si-ms-item-title-row">
											<span class="si-ms-item-title"><?php echo esc_html( $sp['title'] ); ?></span>
											<span class="si-ms-tag <?php echo esc_attr( $tag_class ); ?>"><?php echo esc_html( $tag_name ); ?></span>
										</div>
										<span class="si-ms-item-desc"><?php echo esc_html( $sp['url'] ); ?></span>
									</div>
								</label>
							<?php endforeach; ?>
						<?php endif; ?>
					</div>

					<div class="si-ms-footer">
						<div class="si-ms-status-summary">
							<?php
							$selected_count = ( 'full_site' === $audit_mode ) ? count( $scannable_pages ) : count( $active_urls );
							if ( 'full_site' === $audit_mode ) {
								/* translators: %d: Total number of pages */
								$selected_summary = sprintf( esc_html__( 'Full website selected (%d pages)', 'zhs-site-audit-seo-diagnostics' ), count( $scannable_pages ) );
							} elseif ( 'single' === $audit_mode ) {
								$selected_summary = esc_html__( '1 page selected', 'zhs-site-audit-seo-diagnostics' );
							} else {
								/* translators: %d: Number of selected pages */
								$selected_summary = sprintf( esc_html__( '%d pages selected', 'zhs-site-audit-seo-diagnostics' ), $selected_count );
							}
							?>
							<span id="si-ms-selected-summary"><?php echo esc_html( $selected_summary ); ?></span>
						</div>
						<div class="si-ms-footer-btns">
							<button type="button" class="si-btn si-btn-primary si-btn-sm" id="si-btn-run-ms-audit">
								<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
								<span><?php esc_html_e( 'Apply &amp; Run Audit', 'zhs-site-audit-seo-diagnostics' ); ?></span>
							</button>
						</div>
					</div>
				</div>
			</div>
			<!-- Re-check Audit Button -->
			<button id="si-btn-recheck" class="si-btn si-btn-primary" type="button" title="<?php esc_attr_e( 'Trigger a fresh live scan of front-end DOM and database', 'zhs-site-audit-seo-diagnostics' ); ?>">
				<svg class="si-btn-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
					<path d="M21.5 2v6h-6M2.5 22v-6h6M2 11.5a10 10 0 0 1 18.8-4.3M22 12.5a10 10 0 0 1-18.8 4.2"/>
				</svg>
				<span class="si-btn-label"><?php esc_html_e( 'Re-check Audit', 'zhs-site-audit-seo-diagnostics' ); ?></span>
			</button>

			<!-- Export Report Button (Print/PDF) -->
			<button id="si-btn-export" class="si-btn si-btn-secondary" type="button" title="<?php esc_attr_e( 'Generate clean printable report / PDF for clients', 'zhs-site-audit-seo-diagnostics' ); ?>">
				<svg class="si-btn-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
					<polyline points="6 9 6 2 18 2 18 9"></polyline>
					<path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
					<rect x="6" y="14" width="12" height="8"></rect>
				</svg>
				<span class="si-btn-label"><?php esc_html_e( 'Export Report', 'zhs-site-audit-seo-diagnostics' ); ?></span>
			</button>

			<!-- Export JSON Button -->
			<button id="si-btn-json" class="si-btn si-btn-outline" type="button" title="<?php esc_attr_e( 'Download structured JSON audit report', 'zhs-site-audit-seo-diagnostics' ); ?>">
				<svg class="si-btn-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
					<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
					<polyline points="7 10 12 15 17 10"></polyline>
					<line x1="12" y1="15" x2="12" y2="3"></line>
				</svg>
				<span class="si-btn-label"><?php esc_html_e( 'JSON', 'zhs-site-audit-seo-diagnostics' ); ?></span>
			</button>

			<!-- /llms.txt Generator Modal Trigger -->
			<button id="si-btn-llms-modal" class="si-btn si-btn-outline si-btn-tool" type="button" title="<?php esc_attr_e( 'Configure and preview virtual /llms.txt for AI crawlers', 'zhs-site-audit-seo-diagnostics' ); ?>">
				<span class="si-tool-dot <?php echo ! empty( $llms_status['enabled'] ) || ! empty( $llms_status['has_physical'] ) ? 'active' : ''; ?>" id="si-llms-tool-dot"></span>
				<span class="si-btn-label">/llms.txt</span>
			</button>

			<!-- Health Email Digest Modal Trigger -->
			<button id="si-btn-digest-modal" class="si-btn si-btn-outline si-btn-tool" type="button" title="<?php esc_attr_e( 'Schedule automated weekly or monthly health email digests', 'zhs-site-audit-seo-diagnostics' ); ?>">
				<span class="si-tool-dot <?php echo ! empty( $digest_status['enabled'] ) ? 'active' : ''; ?>" id="si-digest-tool-dot"></span>
				<span class="si-btn-label"><?php esc_html_e( 'Digest', 'zhs-site-audit-seo-diagnostics' ); ?></span>
			</button>

			<!-- Author Profile Attribution -->
			<div class="si-author-badge">
				<a href="https://mdziaulhasan.com/" target="_blank" rel="noopener noreferrer" class="si-author-link" title="<?php esc_attr_e( 'Lead Developer: MD. Ziaul Hasan', 'zhs-site-audit-seo-diagnostics' ); ?>">
					<div class="si-author-avatar">ZH</div>
					<div class="si-author-text">
						<span class="si-author-role"><?php esc_html_e( 'Plugin Author', 'zhs-site-audit-seo-diagnostics' ); ?></span>
						<span class="si-author-name">
							MD. Ziaul Hasan
							<svg class="si-verified-check" width="13" height="13" viewBox="0 0 24 24" fill="#0ea5e9"><circle cx="12" cy="12" r="10"></circle><polyline points="8 12 11 15 16 9" stroke="#ffffff" stroke-width="2.5" fill="none"></polyline></svg>
						</span>
					</div>
				</a>
			</div>
		</div>
	</header>

	<!-- Non-intrusive Post-Export Review Nudge -->
	<div id="si-review-nudge" class="si-review-nudge" style="display: none;">
		<div class="si-review-nudge-content">
			<span class="si-review-stars" aria-hidden="true">&#9733;&#9733;&#9733;&#9733;&#9733;</span>
			<span class="si-review-text">
				<?php esc_html_e( 'Report ready! Finding ZHS Site Audit useful? A quick 5-star review on WordPress.org helps other site owners discover it.', 'zhs-site-audit-seo-diagnostics' ); ?>
			</span>
		</div>
		<div class="si-review-nudge-actions">
			<a href="https://wordpress.org/support/plugin/zhs-site-audit-seo-diagnostics/reviews/#new-post" target="_blank" rel="noopener noreferrer" class="si-btn si-btn-primary si-btn-sm" id="si-btn-leave-review">
				<?php esc_html_e( 'Leave a 5-Star Review', 'zhs-site-audit-seo-diagnostics' ); ?>
			</a>
			<button type="button" class="si-ms-btn-link si-review-dismiss" data-review-action="later"><?php esc_html_e( 'Maybe Later', 'zhs-site-audit-seo-diagnostics' ); ?></button>
			<button type="button" class="si-ms-btn-link si-review-dismiss" data-review-action="dismissed"><?php esc_html_e( 'Already Reviewed', 'zhs-site-audit-seo-diagnostics' ); ?></button>
		</div>
	</div>

	<!-- KPI Summary Cards Grid -->
	<section class="si-kpi-grid">
		<!-- KPI 1: Overall Audit Score & Donut Dial -->
		<div class="si-kpi-card si-kpi-score-card">
			<div class="si-score-dial-wrap">
				<svg class="si-score-dial" viewBox="0 0 120 120">
					<circle class="si-dial-bg" cx="60" cy="60" r="50"></circle>
					<circle id="si-dial-progress" class="si-dial-stroke" cx="60" cy="60" r="50" style="stroke-dashoffset: <?php echo esc_attr( 314.159 * ( 1 - ( $overall_score / 100 ) ) ); ?>;"></circle>
				</svg>
				<div class="si-score-number-overlay">
					<span id="si-score-value" class="si-score-digit"><?php echo esc_html( $overall_score ); ?></span>
					<span class="si-score-percent">%</span>
				</div>
			</div>
			<div class="si-kpi-score-content">
				<span class="si-kpi-label"><?php esc_html_e( 'Overall Audit Score', 'zhs-site-audit-seo-diagnostics' ); ?></span>
				<div class="si-grade-pill-row">
					<span id="si-grade-badge" class="si-grade-pill grade-<?php echo esc_attr( strtolower( substr( $grade, 0, 1 ) ) ); ?>">
						<?php echo esc_html( 'Grade ' . $grade ); ?>
					</span>
				</div>
				<p id="si-grade-desc" class="si-grade-desc"><?php echo esc_html( $grade_label ); ?></p>
			</div>
		</div>

		<!-- KPI 2: Passed Checks -->
		<div class="si-kpi-card si-kpi-stat-card pass-stat" data-status-filter="pass" role="button" tabindex="0" title="<?php esc_attr_e( 'Click to filter passed checks', 'zhs-site-audit-seo-diagnostics' ); ?>">
			<div class="si-stat-header">
				<span class="si-stat-icon pass">
					<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
				</span>
				<span class="si-badge-pill pass-pill"><?php esc_html_e( 'PASS', 'zhs-site-audit-seo-diagnostics' ); ?></span>
			</div>
			<div class="si-stat-body">
				<div class="si-stat-count" id="si-passed-count"><?php echo esc_html( $passed_count ); ?></div>
				<div class="si-stat-title"><?php esc_html_e( 'Passed Checks', 'zhs-site-audit-seo-diagnostics' ); ?></div>
				<div class="si-stat-subtext"><?php esc_html_e( 'Optimal compliance with SEO standards', 'zhs-site-audit-seo-diagnostics' ); ?></div>
			</div>
		</div>

		<!-- KPI 3: Partial / Warnings -->
		<div class="si-kpi-card si-kpi-stat-card partial-stat" data-status-filter="partial" role="button" tabindex="0" title="<?php esc_attr_e( 'Click to filter partial warnings', 'zhs-site-audit-seo-diagnostics' ); ?>">
			<div class="si-stat-header">
				<span class="si-stat-icon partial">
					<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
				</span>
				<span class="si-badge-pill partial-pill"><?php esc_html_e( 'PARTIAL', 'zhs-site-audit-seo-diagnostics' ); ?></span>
			</div>
			<div class="si-stat-body">
				<div class="si-stat-count" id="si-partial-count"><?php echo esc_html( $partial_count ); ?></div>
				<div class="si-stat-title"><?php esc_html_e( 'Warnings / Partial', 'zhs-site-audit-seo-diagnostics' ); ?></div>
				<div class="si-stat-subtext"><?php esc_html_e( 'Minor tweaks required for full score', 'zhs-site-audit-seo-diagnostics' ); ?></div>
			</div>
		</div>

		<!-- KPI 4: Failed Checks -->
		<div class="si-kpi-card si-kpi-stat-card fail-stat" data-status-filter="fail" role="button" tabindex="0" title="<?php esc_attr_e( 'Click to filter failed checks', 'zhs-site-audit-seo-diagnostics' ); ?>">
			<div class="si-stat-header">
				<span class="si-stat-icon fail">
					<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><line x1="15" y1="9" x2="9" y2="15"></line><line x1="9" y1="9" x2="15" y2="15"></line></svg>
				</span>
				<span class="si-badge-pill fail-pill"><?php esc_html_e( 'FAIL', 'zhs-site-audit-seo-diagnostics' ); ?></span>
			</div>
			<div class="si-stat-body">
				<div class="si-stat-count" id="si-failed-count"><?php echo esc_html( $failed_count ); ?></div>
				<div class="si-stat-title"><?php esc_html_e( 'Critical Issues', 'zhs-site-audit-seo-diagnostics' ); ?></div>
				<div class="si-stat-subtext"><?php esc_html_e( 'High-impact bottlenecks to resolve', 'zhs-site-audit-seo-diagnostics' ); ?></div>
			</div>
		</div>

		<!-- KPI 5: Category Mini-Scores Overview Card -->
		<div class="si-kpi-card si-kpi-categories-card">
			<div class="si-categories-header">
				<span class="si-kpi-label"><?php esc_html_e( 'Category Breakdown', 'zhs-site-audit-seo-diagnostics' ); ?></span>
				<span class="si-badge-pill info-pill">4 Core Pillars</span>
			</div>

			<div class="si-category-bars-list" id="si-category-bars">
				<!-- Usability -->
				<?php
				$usab = $categories['usability'] ?? array( 'score_10' => 0, 'percentage' => 0 );
				$acce = $categories['accessibility'] ?? array( 'score_10' => 0, 'percentage' => 0 );
				$seop = $categories['seo'] ?? array( 'score_10' => 0, 'percentage' => 0 );
				$geop = $categories['geo_ai'] ?? array( 'score_10' => 0, 'percentage' => 0 );
				?>
				<div class="si-cat-bar-item" data-category="usability">
					<div class="si-cat-bar-meta">
						<span class="si-cat-name"><?php esc_html_e( 'Usability', 'zhs-site-audit-seo-diagnostics' ); ?></span>
						<span class="si-cat-score" id="score-val-usability"><?php echo esc_html( $usab['score_10'] ); ?>/10</span>
					</div>
					<div class="si-progress-track">
						<div class="si-progress-fill" id="bar-fill-usability" style="width: <?php echo esc_attr( $usab['percentage'] ); ?>%;"></div>
					</div>
				</div>

				<!-- Accessibility -->
				<div class="si-cat-bar-item" data-category="accessibility">
					<div class="si-cat-bar-meta">
						<span class="si-cat-name"><?php esc_html_e( 'Accessibility', 'zhs-site-audit-seo-diagnostics' ); ?></span>
						<span class="si-cat-score" id="score-val-accessibility"><?php echo esc_html( $acce['score_10'] ); ?>/10</span>
					</div>
					<div class="si-progress-track">
						<div class="si-progress-fill" id="bar-fill-accessibility" style="width: <?php echo esc_attr( $acce['percentage'] ); ?>%;"></div>
					</div>
				</div>

				<!-- SEO -->
				<div class="si-cat-bar-item" data-category="seo">
					<div class="si-cat-bar-meta">
						<span class="si-cat-name"><?php esc_html_e( 'SEO Essentials', 'zhs-site-audit-seo-diagnostics' ); ?></span>
						<span class="si-cat-score" id="score-val-seo"><?php echo esc_html( $seop['score_10'] ); ?>/10</span>
					</div>
					<div class="si-progress-track">
						<div class="si-progress-fill" id="bar-fill-seo" style="width: <?php echo esc_attr( $seop['percentage'] ); ?>%;"></div>
					</div>
				</div>

				<!-- GEO & AI Readiness -->
				<div class="si-cat-bar-item" data-category="geo_ai">
					<div class="si-cat-bar-meta">
						<span class="si-cat-name"><?php esc_html_e( 'GEO &amp; AI-Readiness', 'zhs-site-audit-seo-diagnostics' ); ?></span>
						<span class="si-cat-score" id="score-val-geo_ai"><?php echo esc_html( $geop['score_10'] ); ?>/10</span>
					</div>
					<div class="si-progress-track">
						<div class="si-progress-fill" id="bar-fill-geo_ai" style="width: <?php echo esc_attr( $geop['percentage'] ); ?>%;"></div>
					</div>
				</div>
			</div>
		</div>
	</section>

	<!-- Main Audit Checks Section -->
	<section class="si-checks-section">
		<!-- Toolbar & Filters -->
		<div class="si-toolbar">
			<!-- Category Tabs -->
			<div class="si-filter-tabs" id="si-category-tabs">
				<button class="si-tab-btn active" data-category="all" type="button">
					<?php esc_html_e( 'All Checks', 'zhs-site-audit-seo-diagnostics' ); ?>
					<span class="si-tab-count" id="tab-count-all">18</span>
				</button>
				<button class="si-tab-btn" data-category="usability" type="button">
					<?php esc_html_e( 'Usability', 'zhs-site-audit-seo-diagnostics' ); ?>
					<span class="si-tab-count" id="tab-count-usability">5</span>
				</button>
				<button class="si-tab-btn" data-category="accessibility" type="button">
					<?php esc_html_e( 'Accessibility', 'zhs-site-audit-seo-diagnostics' ); ?>
					<span class="si-tab-count" id="tab-count-accessibility">4</span>
				</button>
				<button class="si-tab-btn" data-category="seo" type="button">
					<?php esc_html_e( 'SEO Essentials', 'zhs-site-audit-seo-diagnostics' ); ?>
					<span class="si-tab-count" id="tab-count-seo">6</span>
				</button>
				<button class="si-tab-btn" data-category="geo_ai" type="button">
					<?php esc_html_e( 'GEO &amp; AI-Readiness', 'zhs-site-audit-seo-diagnostics' ); ?>
					<span class="si-tab-count" id="tab-count-geo_ai">3</span>
				</button>
			</div>

			<!-- Search and Status Controls -->
			<div class="si-toolbar-controls">
				<!-- Search Filter -->
				<div class="si-search-input-wrap">
					<svg class="si-search-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
					<input type="text" id="si-search-input" class="si-search-input" placeholder="<?php esc_attr_e( 'Search checks...', 'zhs-site-audit-seo-diagnostics' ); ?>" autocomplete="off" />
				</div>

				<!-- Status Filter Pills -->
				<div class="si-status-pills" id="si-status-pills">
					<button class="si-pill-btn active" data-status="all" type="button"><?php esc_html_e( 'All', 'zhs-site-audit-seo-diagnostics' ); ?></button>
					<button class="si-pill-btn" data-status="pass" type="button"><?php esc_html_e( 'Passed', 'zhs-site-audit-seo-diagnostics' ); ?></button>
					<button class="si-pill-btn" data-status="partial" type="button"><?php esc_html_e( 'Warnings', 'zhs-site-audit-seo-diagnostics' ); ?></button>
					<button class="si-pill-btn" data-status="fail" type="button"><?php esc_html_e( 'Failed', 'zhs-site-audit-seo-diagnostics' ); ?></button>
				</div>

				<!-- Expand/Collapse Toggle -->
				<button id="si-toggle-all-btn" class="si-toggle-all-btn" type="button" title="<?php esc_attr_e( 'Expand or collapse all check detail panels', 'zhs-site-audit-seo-diagnostics' ); ?>">
					<span id="si-toggle-all-text"><?php esc_html_e( 'Expand All', 'zhs-site-audit-seo-diagnostics' ); ?></span>
				</button>
			</div>
		</div>

		<!-- Checks Accordion List Container -->
		<div class="si-checks-list" id="si-checks-list">
			<?php if ( ! empty( $checks ) ) : ?>
				<?php foreach ( $checks as $check ) :
					$status      = $check['status'] ?? 'fail';
					$cat         = $check['category'] ?? 'seo';
					$cat_label   = $check['category_label'] ?? ucfirst( $cat );
					$impact      = $check['impact'] ?? 'medium';
					$title       = $check['title'] ?? '';
					$summary     = $check['summary'] ?? '';
					$details        = $check['details'] ?? '';
					$rec            = $check['recommendation'] ?? '';
					$check_page     = $check['page_name'] ?? $page_name;
					$check_url      = $check['page_url'] ?? $page_url;
					$affected_pages = $check['affected_pages'] ?? array();
					$total_scanned  = $check['total_scanned_pages'] ?? 1;
					$passed_count   = $check['passed_pages_count'] ?? ( $status === 'pass' ? 1 : 0 );
					$check_id       = $check['id'] ?? '';
				?>
					<div class="si-check-card status-<?php echo esc_attr( $status ); ?>"
						 data-check-id="<?php echo esc_attr( $check_id ); ?>"
						 data-category="<?php echo esc_attr( $cat ); ?>"
						 data-status="<?php echo esc_attr( $status ); ?>"
						 data-search="<?php echo esc_attr( strtolower( $title . ' ' . $summary . ' ' . $cat_label . ' ' . $check_page ) ); ?>">

						<div class="si-check-header" tabindex="0" role="button" aria-expanded="false">
							<div class="si-check-status-col">
								<?php if ( $status === 'pass' ) : ?>
									<span class="si-status-badge pass" title="<?php esc_attr_e( 'Passed Check (Score 1.0)', 'zhs-site-audit-seo-diagnostics' ); ?>">
										<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
									</span>
								<?php elseif ( $status === 'partial' ) : ?>
									<span class="si-status-badge partial" title="<?php esc_attr_e( 'Partial Warning (Score 0.5)', 'zhs-site-audit-seo-diagnostics' ); ?>">
										<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
									</span>
								<?php else : ?>
									<span class="si-status-badge fail" title="<?php esc_attr_e( 'Failed Check (Score 0.0)', 'zhs-site-audit-seo-diagnostics' ); ?>">
										<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><line x1="15" y1="9" x2="9" y2="15"></line><line x1="9" y1="9" x2="15" y2="15"></line></svg>
									</span>
								<?php endif; ?>
							</div>

							<div class="si-check-info-col">
								<div class="si-check-title-row">
									<h3 class="si-check-title"><?php echo esc_html( $title ); ?></h3>
									<span class="si-badge-cat cat-<?php echo esc_attr( $cat ); ?>"><?php echo esc_html( $cat_label ); ?></span>
									<span class="si-badge-impact impact-<?php echo esc_attr( $impact ); ?>"><?php echo esc_html( ucfirst( $impact ) . ' Impact' ); ?></span>
								</div>
								<p class="si-check-summary"><?php echo esc_html( $summary ); ?></p>
							</div>

														<div class="si-check-actions-col">
								<button type="button" class="si-btn-recheck-single" data-check-id="<?php echo esc_attr( $check_id ); ?>" title="<?php esc_attr_e( 'Re-test this diagnostic check', 'zhs-site-audit-seo-diagnostics' ); ?>">
									<svg class="si-recheck-icon" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 4 23 10 17 10"></polyline><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"></path></svg>
									<span class="si-recheck-text"><?php esc_html_e( 'Re-test', 'zhs-site-audit-seo-diagnostics' ); ?></span>
								</button>
							</div>

							<div class="si-check-toggle-col">
								<svg class="si-chevron-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
									<polyline points="6 9 12 15 18 9"></polyline>
								</svg>
							</div>
						</div>

						<div class="si-check-body" style="display: none;">
							<?php if ( ! empty( $affected_pages ) ) : ?>
								<!-- Affected Pages Breakdown (Multi-Page / Full Site) -->
								<div class="si-affected-pages-section">
									<div class="si-affected-header">
										<span class="si-affected-badge">
											<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
											<strong>
												<?php
												/* translators: 1: Number of affected pages, 2: Total number of scanned pages */
												echo esc_html( sprintf( __( 'Affected Pages (%1$d of %2$d scanned):', 'zhs-site-audit-seo-diagnostics' ), count( $affected_pages ), (int) $total_scanned ) );
												?>
											</strong>
										</span>
									</div>
									<div class="si-affected-list">
										<?php foreach ( $affected_pages as $ap ) :
											$ap_status = $ap['status'] ?? 'fail';
										?>
											<div class="si-affected-item status-<?php echo esc_attr( $ap_status ); ?>">
												<div class="si-affected-item-meta">
													<span class="si-item-status-dot <?php echo esc_attr( $ap_status ); ?>"></span>
													<strong class="si-item-page-name"><?php echo esc_html( $ap['page_name'] ); ?></strong>
													<span class="si-page-sep">&bull;</span>
													<a href="<?php echo esc_url( $ap['page_url'] ); ?>" target="_blank" rel="noopener noreferrer" class="si-page-url-link">
														<span><?php echo esc_html( $ap['page_url'] ); ?></span>
														<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><polyline points="15 3 21 3 21 9"></polyline><line x1="10" y1="14" x2="21" y2="3"></line></svg>
													</a>
												</div>
												<?php if ( ! empty( $ap['snippet'] ) ) : ?>
													<div class="si-item-snippet"><?php echo esc_html( $ap['snippet'] ); ?></div>
												<?php endif; ?>
											</div>
										<?php endforeach; ?>
									</div>
								</div>
							<?php elseif ( $total_scanned > 1 ) : ?>
								<!-- All Scanned Pages Passed -->
								<div class="si-passed-scope-chip">
									<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
									<span>
										<?php
										/* translators: %d: Total number of audited pages */
										echo esc_html( sprintf( __( 'Passed across all %d audited pages on your website.', 'zhs-site-audit-seo-diagnostics' ), (int) $total_scanned ) );
										?>
									</span>
								</div>
							<?php else : ?>
								<!-- Single Page Location Chip -->
								<div class="si-page-location-chip">
									<span class="si-page-label">
										<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>
										<strong><?php esc_html_e( 'Page:', 'zhs-site-audit-seo-diagnostics' ); ?></strong>
										<span class="si-chip-page-name"><?php echo esc_html( $check_page ); ?></span>
									</span>
									<span class="si-page-sep">&bull;</span>
									<a href="<?php echo esc_url( $check_url ); ?>" target="_blank" rel="noopener noreferrer" class="si-page-url-link" title="<?php esc_attr_e( 'Open audited page in a new browser tab', 'zhs-site-audit-seo-diagnostics' ); ?>">
										<span><?php echo esc_html( $check_url ); ?></span>
										<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><polyline points="15 3 21 3 21 9"></polyline><line x1="10" y1="14" x2="21" y2="3"></line></svg>
									</a>
								</div>
							<?php endif; ?>

							<div class="si-check-detail-grid">
								<!-- Detected Findings -->
								<div class="si-detail-block findings-block">
									<div class="si-detail-heading">
										<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>
										<?php esc_html_e( 'Detected Findings &amp; Evidence', 'zhs-site-audit-seo-diagnostics' ); ?>
									</div>
									<div class="si-detail-content">
										<p class="si-findings-text"><?php echo wp_kses( nl2br( esc_html( $details ) ), array( 'br' => array() ) ); ?></p>
									</div>
								</div>

								<!-- Recommendation / Action Item -->
								<div class="si-detail-block rec-block">
									<div class="si-detail-heading">
										<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line></svg>
										<?php esc_html_e( 'Actionable Recommendation', 'zhs-site-audit-seo-diagnostics' ); ?>
									</div>
									<div class="si-detail-content">
										<p class="si-rec-text"><?php echo wp_kses( nl2br( esc_html( $rec ) ), array( 'br' => array() ) ); ?></p>
									</div>
								</div>
														</div>

							<div class="si-check-footer-bar">
								<span class="si-check-footer-hint"><?php esc_html_e( 'Fixed this issue? Click Re-test to verify immediately without scanning the entire site.', 'zhs-site-audit-seo-diagnostics' ); ?></span>
								<div class="si-check-footer-btns">
									<?php if ( ! empty( $check['quick_fix'] ) && 'pass' !== $status ) :
										$qf       = $check['quick_fix'];
										$qf_id    = $qf['id'] ?? '';
										$qf_type  = $qf['type'] ?? 'action';
										$qf_label = $qf['label'] ?? __( 'Quick Fix', 'zhs-site-audit-seo-diagnostics' );
									?>
										<?php if ( 'alt_text_helper' === $qf_id ) : ?>
											<a href="<?php echo esc_url( $alt_helper['url'] ); ?>" target="_blank" rel="noopener noreferrer" class="si-btn-quick-fix is-helper" title="<?php esc_attr_e( 'Fix missing alt attributes automatically with ZHS AI Alt Text Generator', 'zhs-site-audit-seo-diagnostics' ); ?>">
												<span><?php echo esc_html( $alt_helper['label'] ); ?></span>
												<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><polyline points="15 3 21 3 21 9"></polyline><line x1="10" y1="14" x2="21" y2="3"></line></svg>
											</a>
										<?php else : ?>
											<button type="button" class="si-btn-quick-fix" data-fix-id="<?php echo esc_attr( $qf_id ); ?>" data-fix-type="<?php echo esc_attr( $qf_type ); ?>" data-fix-modal="<?php echo esc_attr( $qf['modal'] ?? '' ); ?>" data-check-id="<?php echo esc_attr( $check_id ); ?>">
												<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon></svg>
												<span class="si-qf-text"><?php echo esc_html( $qf_label ); ?></span>
											</button>
										<?php endif; ?>
									<?php endif; ?>
									<button type="button" class="si-btn-recheck-single si-btn-recheck-footer" data-check-id="<?php echo esc_attr( $check_id ); ?>" title="<?php esc_attr_e( 'Re-test this diagnostic check', 'zhs-site-audit-seo-diagnostics' ); ?>">
										<svg class="si-recheck-icon" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 4 23 10 17 10"></polyline><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"></path></svg>
										<span class="si-recheck-text"><?php esc_html_e( 'Re-test Issue', 'zhs-site-audit-seo-diagnostics' ); ?></span>
									</button>
								</div>
							</div>
						</div>
					</div>
				<?php endforeach; ?>
			<?php else : ?>
				<div class="si-empty-state">
					<p><?php esc_html_e( 'No audit data available. Click "Re-check Audit" to perform your first scan.', 'zhs-site-audit-seo-diagnostics' ); ?></p>
				</div>
			<?php endif; ?>
		</div>
	</section>

	<!-- Clean Footer -->
	<footer class="si-dashboard-footer">
		<div class="si-footer-left">
			<span><?php esc_html_e( 'ZHS Site Audit &bull; 18-Point Modern SEO &amp; Diagnostics Engine', 'zhs-site-audit-seo-diagnostics' ); ?></span>
		</div>
		<div class="si-footer-right">
			<span><?php esc_html_e( 'Engineered by', 'zhs-site-audit-seo-diagnostics' ); ?></span>
			<a href="https://mdziaulhasan.com/" target="_blank" rel="noopener noreferrer" class="si-footer-author">MD. Ziaul Hasan</a>
		</div>
	</footer>

	<!-- Modal 1: Virtual /llms.txt Generator -->
	<div id="si-modal-llms" class="si-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="si-modal-llms-title" style="display: none;">
		<div class="si-modal-card si-modal-lg">
			<div class="si-modal-header">
				<div>
					<h2 id="si-modal-llms-title"><?php esc_html_e( 'AI Crawler Index (/llms.txt) Generator', 'zhs-site-audit-seo-diagnostics' ); ?></h2>
					<p class="si-modal-subtitle"><?php esc_html_e( 'Serve a live, standards-compliant /llms.txt route for ChatGPT, Claude, Gemini &amp; Perplexity with zero server file permissions needed.', 'zhs-site-audit-seo-diagnostics' ); ?></p>
				</div>
				<button type="button" class="si-modal-close" data-close-modal="si-modal-llms" aria-label="<?php esc_attr_e( 'Close modal', 'zhs-site-audit-seo-diagnostics' ); ?>">&times;</button>
			</div>
			<div class="si-modal-body">
				<?php if ( ! empty( $llms_status['has_physical'] ) ) : ?>
					<div class="si-modal-alert warning">
						<?php esc_html_e( 'A physical llms.txt file already exists in your website root directory. Virtual serving is automatically paused to avoid overwriting your file.', 'zhs-site-audit-seo-diagnostics' ); ?>
					</div>
				<?php endif; ?>

				<div class="si-form-row si-toggle-row">
					<label class="si-switch-label" for="si-llms-enabled">
						<input type="checkbox" id="si-llms-enabled" <?php checked( ! empty( $llms_status['enabled'] ) ); ?>>
						<span><?php esc_html_e( 'Enable Virtual /llms.txt Endpoint', 'zhs-site-audit-seo-diagnostics' ); ?></span>
					</label>
					<div class="si-endpoint-actions">
						<a href="<?php echo esc_url( $llms_status['url'] ); ?>" target="_blank" rel="noopener noreferrer" id="si-llms-open-url" class="si-ms-btn-link"><?php esc_html_e( 'Open Live /llms.txt', 'zhs-site-audit-seo-diagnostics' ); ?> &rarr;</a>
						<button type="button" class="si-ms-btn-link" id="si-llms-copy-url"><?php esc_html_e( 'Copy URL', 'zhs-site-audit-seo-diagnostics' ); ?></button>
					</div>
				</div>

				<div class="si-form-check-grid">
					<label class="si-check-inline"><input type="checkbox" id="si-llms-include-pages" <?php checked( ! empty( $llms_status['include_pages'] ) ); ?>> <?php esc_html_e( 'Include Core Published Pages', 'zhs-site-audit-seo-diagnostics' ); ?></label>
					<label class="si-check-inline"><input type="checkbox" id="si-llms-include-posts" <?php checked( ! empty( $llms_status['include_posts'] ) ); ?>> <?php esc_html_e( 'Include Top 10 Recent Posts', 'zhs-site-audit-seo-diagnostics' ); ?></label>
				</div>

				<div class="si-form-group">
					<label for="si-llms-custom-notes"><?php esc_html_e( 'Custom Brand &amp; AI Guidance Notes (Optional)', 'zhs-site-audit-seo-diagnostics' ); ?></label>
					<textarea id="si-llms-custom-notes" rows="3" placeholder="<?php esc_attr_e( 'e.g. Official site of Acme Studio. Focus on our WordPress engineering tutorials and enterprise pricing docs.', 'zhs-site-audit-seo-diagnostics' ); ?>"><?php echo esc_textarea( $llms_status['custom_notes'] ?? '' ); ?></textarea>
				</div>

				<div class="si-form-group">
					<label for="si-llms-preview"><?php esc_html_e( 'Live Generated Markdown Preview', 'zhs-site-audit-seo-diagnostics' ); ?></label>
					<pre id="si-llms-preview" class="si-code-preview"><?php echo esc_html( $llms_status['preview_markdown'] ?? '' ); ?></pre>
				</div>
			</div>
			<div class="si-modal-footer">
				<button type="button" class="si-btn si-btn-outline" data-close-modal="si-modal-llms"><?php esc_html_e( 'Cancel', 'zhs-site-audit-seo-diagnostics' ); ?></button>
				<button type="button" class="si-btn si-btn-primary" id="si-btn-save-llms"><?php esc_html_e( 'Save &amp; Verify /llms.txt', 'zhs-site-audit-seo-diagnostics' ); ?></button>
			</div>
		</div>
	</div>

	<!-- Modal 2: Automated Site Health Email Digest -->
	<div id="si-modal-digest" class="si-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="si-modal-digest-title" style="display: none;">
		<div class="si-modal-card">
			<div class="si-modal-header">
				<div>
					<h2 id="si-modal-digest-title"><?php esc_html_e( 'Scheduled Site Health Email Digest', 'zhs-site-audit-seo-diagnostics' ); ?></h2>
					<p class="si-modal-subtitle"><?php esc_html_e( 'Receive automated WordPress health summaries with your Score, Grade, and top priority fixes via WP-Cron.', 'zhs-site-audit-seo-diagnostics' ); ?></p>
				</div>
				<button type="button" class="si-modal-close" data-close-modal="si-modal-digest" aria-label="<?php esc_attr_e( 'Close modal', 'zhs-site-audit-seo-diagnostics' ); ?>">&times;</button>
			</div>
			<div class="si-modal-body">
				<div class="si-form-row">
					<label class="si-switch-label" for="si-digest-enabled">
						<input type="checkbox" id="si-digest-enabled" <?php checked( ! empty( $digest_status['enabled'] ) ); ?>>
						<span><?php esc_html_e( 'Enable Automated Health Digest Emails', 'zhs-site-audit-seo-diagnostics' ); ?></span>
					</label>
				</div>

				<div class="si-form-group">
					<label for="si-digest-frequency"><?php esc_html_e( 'Delivery Frequency', 'zhs-site-audit-seo-diagnostics' ); ?></label>
					<select id="si-digest-frequency">
						<option value="weekly" <?php selected( $digest_status['frequency'] ?? 'monthly', 'weekly' ); ?>><?php esc_html_e( 'Weekly Summary', 'zhs-site-audit-seo-diagnostics' ); ?></option>
						<option value="monthly" <?php selected( $digest_status['frequency'] ?? 'monthly', 'monthly' ); ?>><?php esc_html_e( 'Monthly Summary (Recommended)', 'zhs-site-audit-seo-diagnostics' ); ?></option>
					</select>
				</div>

				<div class="si-form-group">
					<label for="si-digest-recipient"><?php esc_html_e( 'Recipient Email Address', 'zhs-site-audit-seo-diagnostics' ); ?></label>
					<input type="email" id="si-digest-recipient" value="<?php echo esc_attr( $digest_status['recipient'] ?? get_option( 'admin_email' ) ); ?>" placeholder="admin@example.com">
				</div>

				<p class="si-digest-meta" id="si-digest-next-run">
					<?php
					if ( ! empty( $digest_status['next_scheduled'] ) ) {
						/* translators: %s: Next scheduled email date/time */
						echo esc_html( sprintf( __( 'Next scheduled report: %s', 'zhs-site-audit-seo-diagnostics' ), $digest_status['next_scheduled'] ) );
					} else {
						esc_html_e( 'Schedule status: Currently paused.', 'zhs-site-audit-seo-diagnostics' );
					}
					?>
				</p>
			</div>
			<div class="si-modal-footer si-modal-footer-split">
				<button type="button" class="si-btn si-btn-outline" id="si-btn-test-digest"><?php esc_html_e( 'Send Test Email', 'zhs-site-audit-seo-diagnostics' ); ?></button>
				<div>
					<button type="button" class="si-btn si-btn-outline" data-close-modal="si-modal-digest"><?php esc_html_e( 'Close', 'zhs-site-audit-seo-diagnostics' ); ?></button>
					<button type="button" class="si-btn si-btn-primary" id="si-btn-save-digest"><?php esc_html_e( 'Save Schedule', 'zhs-site-audit-seo-diagnostics' ); ?></button>
				</div>
			</div>
		</div>
	</div>

	<!-- Modal 3: Site Title & Brand Identity Quick Fix -->
	<div id="si-modal-identity" class="si-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="si-modal-identity-title" style="display: none;">
		<div class="si-modal-card">
			<div class="si-modal-header">
				<div>
					<h2 id="si-modal-identity-title"><?php esc_html_e( 'Quick Fix: Site Title &amp; Brand Tagline', 'zhs-site-audit-seo-diagnostics' ); ?></h2>
					<p class="si-modal-subtitle"><?php esc_html_e( 'Replace default WordPress branding so search engines and AI models accurately identify your site.', 'zhs-site-audit-seo-diagnostics' ); ?></p>
				</div>
				<button type="button" class="si-modal-close" data-close-modal="si-modal-identity" aria-label="<?php esc_attr_e( 'Close modal', 'zhs-site-audit-seo-diagnostics' ); ?>">&times;</button>
			</div>
			<div class="si-modal-body">
				<div class="si-form-group">
					<label for="si-identity-blogname"><?php esc_html_e( 'Site Title (Brand Name)', 'zhs-site-audit-seo-diagnostics' ); ?></label>
					<input type="text" id="si-identity-blogname" value="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>">
				</div>
				<div class="si-form-group">
					<label for="si-identity-blogdesc"><?php esc_html_e( 'Tagline (Short Value Proposition)', 'zhs-site-audit-seo-diagnostics' ); ?></label>
					<input type="text" id="si-identity-blogdesc" value="<?php echo esc_attr( get_bloginfo( 'description' ) ); ?>">
				</div>
			</div>
			<div class="si-modal-footer">
				<button type="button" class="si-btn si-btn-outline" data-close-modal="si-modal-identity"><?php esc_html_e( 'Cancel', 'zhs-site-audit-seo-diagnostics' ); ?></button>
				<button type="button" class="si-btn si-btn-primary" id="si-btn-save-identity"><?php esc_html_e( 'Update &amp; Re-test', 'zhs-site-audit-seo-diagnostics' ); ?></button>
			</div>
		</div>
	</div>

</div>
