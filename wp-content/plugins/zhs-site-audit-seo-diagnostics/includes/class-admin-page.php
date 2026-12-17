<?php
/**
 * ZHS Site Audit and SEO Diagnostics - Admin Page & Assets Loader
 *
 * Registers the administration menu, enqueues SaaS UI styles/scripts,
 * and renders the dashboard template.
 *
 * @package    ZHS_Site_Audit_SEO_Diagnostics
 * @subpackage ZHS_Site_Audit_SEO_Diagnostics/includes
 * @author     MD. Ziaul Hasan <https://mdziaulhasan.com/>
 * @license    GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ZHS_Audit_Admin_Page {

	/**
	 * Hook suffix for the admin menu page.
	 *
	 * @var string
	 */
	private $page_hook;

	/**
	 * Audit engine instance.
	 *
	 * @var ZHS_Audit_Engine
	 */
	private $engine;

	/**
	 * LLMS.txt manager instance.
	 *
	 * @var ZHS_Audit_LLMS_Txt|null
	 */
	private $llms_txt;

	/**
	 * Quick fix manager instance.
	 *
	 * @var ZHS_Audit_Quick_Fix|null
	 */
	private $quick_fix;

	/**
	 * Health digest manager instance.
	 *
	 * @var ZHS_Audit_Health_Digest|null
	 */
	private $digest;

	/**
	 * Constructor.
	 *
	 * @param ZHS_Audit_Engine             $engine    Audit engine.
	 * @param ZHS_Audit_LLMS_Txt|null      $llms_txt  LLMS.txt manager.
	 * @param ZHS_Audit_Quick_Fix|null     $quick_fix Quick fix manager.
	 * @param ZHS_Audit_Health_Digest|null $digest    Health digest manager.
	 */
	public function __construct( ZHS_Audit_Engine $engine, ZHS_Audit_LLMS_Txt $llms_txt = null, ZHS_Audit_Quick_Fix $quick_fix = null, ZHS_Audit_Health_Digest $digest = null ) {
		$this->engine    = $engine;
		$this->llms_txt  = $llms_txt;
		$this->quick_fix = $quick_fix;
		$this->digest    = $digest;

		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Register the WordPress admin menu item.
	 */
	public function register_menu() {
		$svg_icon = 'data:image/svg+xml;base64,' . base64_encode(
			'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#22c55e" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line><path d="M11 8v6"></path><path d="M8 11h6"></path></svg>'
		);

		$this->page_hook = add_menu_page(
			__( 'ZHS Site Audit and SEO Diagnostics', 'zhs-site-audit-seo-diagnostics' ),
			__( 'Site Audit', 'zhs-site-audit-seo-diagnostics' ),
			'manage_options',
			'zhs-site-audit-seo-diagnostics',
			array( $this, 'render_dashboard' ),
			$svg_icon,
			75
		);
	}

	/**
	 * Enqueue frontend assets on the SEO Inspector admin screen only.
	 *
	 * @param string $hook_suffix Admin screen identifier.
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( $hook_suffix !== $this->page_hook ) {
			return;
		}

		// CSS styles
		wp_enqueue_style(
			'zhs-audit-admin-css',
			ZHS_AUDIT_URL . 'assets/css/dashboard.css',
			array(),
			ZHS_AUDIT_VERSION
		);


		// JavaScript logic
		wp_enqueue_script(
			'zhs-audit-admin-js',
			ZHS_AUDIT_URL . 'assets/js/dashboard.js',
			array(),
			ZHS_AUDIT_VERSION,
			true
		);

		// Preload active cached audit state matching the user's persistent scope
		$active_info   = $this->engine->get_active_cached_audit();
		$initial_audit = $active_info['audit'];
		$active_scope  = $active_info['scope'];

		$review_meta     = get_user_meta( get_current_user_id(), 'zhs_audit_review_prompt', true );
		$show_review_bar = ( 'dismissed' !== $review_meta && ( ! is_numeric( $review_meta ) || time() > (int) $review_meta ) );

		wp_localize_script(
			'zhs-audit-admin-js',
			'zhsAuditConfig',
			array(
				'restUrl'            => esc_url_raw( rest_url( 'zhs-audit/v1/' ) ),
				'nonce'              => wp_create_nonce( 'wp_rest' ),
				'siteUrl'            => home_url( '/' ),
				'authorName'         => 'MD. Ziaul Hasan',
				'authorUri'          => 'https://mdziaulhasan.com/',
				'initialData'        => $initial_audit,
				'scannablePages'     => $this->engine->get_scannable_pages(),
				'auditMode'          => $active_scope['mode'] ?? 'single',
				'scopeLabel'         => $initial_audit['scope_label'] ?? ( $initial_audit['page_name'] ?? __( 'Front Page (Homepage)', 'zhs-site-audit-seo-diagnostics' ) ),
				'targetUrl'          => $active_scope['target_url'] ?? home_url( '/' ),
				'currentPageName'    => $initial_audit['page_name'] ?? __( 'Front Page (Homepage)', 'zhs-site-audit-seo-diagnostics' ),
				'scannedUrls'        => $active_scope['target_urls'] ?? array( home_url( '/' ) ),
				'llmsStatus'         => $this->llms_txt ? $this->llms_txt->get_status_payload() : array( 'enabled' => false ),
				'altHelper'          => $this->quick_fix ? $this->quick_fix->get_alt_text_plugin_helper() : array(),
				'digestStatus'       => $this->digest ? $this->digest->get_status_payload() : array( 'enabled' => false ),
				'showReviewNudge'    => $show_review_bar,
				'reviewUrl'          => 'https://wordpress.org/support/plugin/zhs-site-audit-seo-diagnostics/reviews/#new-post',
				'siteIdentity'       => array(
					'blogname'        => get_bloginfo( 'name' ),
					'blogdescription' => get_bloginfo( 'description' ),
				),
				'i18n'               => array(
					'runningAudit'       => __( 'Running live audit & inspecting DOM...', 'zhs-site-audit-seo-diagnostics' ),
					'auditComplete'      => __( 'SEO Audit completed successfully!', 'zhs-site-audit-seo-diagnostics' ),
					'auditError'         => __( 'Audit encountered a network error. Please try again.', 'zhs-site-audit-seo-diagnostics' ),
					'recheckBtn'         => __( 'Re-check Audit', 'zhs-site-audit-seo-diagnostics' ),
					'rechecking'         => __( 'Auditing...', 'zhs-site-audit-seo-diagnostics' ),
					'exporting'          => __( 'Preparing print report...', 'zhs-site-audit-seo-diagnostics' ),
					'copySuccess'        => __( 'JSON report copied to clipboard!', 'zhs-site-audit-seo-diagnostics' ),
					'allChecks'          => __( 'All Checks', 'zhs-site-audit-seo-diagnostics' ),
					'pass'               => __( 'Pass', 'zhs-site-audit-seo-diagnostics' ),
					'partial'            => __( 'Warning', 'zhs-site-audit-seo-diagnostics' ),
					'fail'               => __( 'Fail', 'zhs-site-audit-seo-diagnostics' ),
					'fullWebsite'        => __( 'Full Website Audit', 'zhs-site-audit-seo-diagnostics' ),
					'selectAll'          => __( 'Select All', 'zhs-site-audit-seo-diagnostics' ),
					'clearAll'           => __( 'Clear All', 'zhs-site-audit-seo-diagnostics' ),
					'runAudit'           => __( 'Run Audit', 'zhs-site-audit-seo-diagnostics' ),
					/* translators: %d: Number of selected pages */
					'pagesSelected'      => __( '%d Pages Selected', 'zhs-site-audit-seo-diagnostics' ),
					'affectedPages'      => __( 'Affected Pages', 'zhs-site-audit-seo-diagnostics' ),
					'retestBtn'          => __( 'Re-test', 'zhs-site-audit-seo-diagnostics' ),
					'retesting'          => __( 'Testing...', 'zhs-site-audit-seo-diagnostics' ),
					'retestIssue'        => __( 'Re-test Issue', 'zhs-site-audit-seo-diagnostics' ),
					'issueResolved'      => __( 'Resolved! Issue verified and passed successfully.', 'zhs-site-audit-seo-diagnostics' ),
					'issueStillDetected' => __( 'Issue still detected. Please review recommendations.', 'zhs-site-audit-seo-diagnostics' ),
					'applyingFix'        => __( 'Applying fix...', 'zhs-site-audit-seo-diagnostics' ),
					'copiedUrl'          => __( 'Copied /llms.txt URL to clipboard!', 'zhs-site-audit-seo-diagnostics' ),
					'savingSettings'     => __( 'Saving...', 'zhs-site-audit-seo-diagnostics' ),
					'sendingTestEmail'   => __( 'Sending test email...', 'zhs-site-audit-seo-diagnostics' ),
				),
			)
		);
	}

	/**
	 * Render the primary admin dashboard template.
	 */
	public function render_dashboard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'zhs-site-audit-seo-diagnostics' ) );
		}

		$template_path = ZHS_AUDIT_DIR . 'templates/dashboard-view.php';

		if ( file_exists( $template_path ) ) {
			include $template_path;
		} else {
			echo wp_kses_post( '<div class="notice notice-error"><p>' . esc_html__( 'SEO Inspector dashboard template missing.', 'zhs-site-audit-seo-diagnostics' ) . '</p></div>' );
		}
	}
}
