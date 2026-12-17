<?php
/**
 * ZHS Site Audit and SEO Diagnostics - Contextual Quick Fixes
 *
 * Executes safe, reversible WordPress-native fixes directly from audit cards
 * and provides helper status for ZHS AI Alt Text Generator.
 *
 * @package    ZHS_Site_Audit_SEO_Diagnostics
 * @subpackage ZHS_Site_Audit_SEO_Diagnostics/includes
 * @author     MD. Ziaul Hasan <https://mdziaulhasan.com/>
 * @license    GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ZHS_Audit_Quick_Fix {

	/**
	 * Audit engine instance.
	 *
	 * @var ZHS_Audit_Engine
	 */
	private $engine;

	/**
	 * LLMS.txt manager instance.
	 *
	 * @var ZHS_Audit_LLMS_Txt
	 */
	private $llms_txt;

	/**
	 * Constructor.
	 *
	 * @param ZHS_Audit_Engine   $engine   Audit engine.
	 * @param ZHS_Audit_LLMS_Txt $llms_txt LLMS.txt manager.
	 */
	public function __construct( ZHS_Audit_Engine $engine, ZHS_Audit_LLMS_Txt $llms_txt ) {
		$this->engine   = $engine;
		$this->llms_txt = $llms_txt;
	}

	/**
	 * Execute a supported contextual quick fix and re-test the affected diagnostic check(s).
	 *
	 * @param string $fix_id      Quick fix identifier.
	 * @param array  $params      Optional parameters from user input.
	 * @param string $target_url  Current audited page URL.
	 * @param string $mode        Current audit mode ('single', 'multi', 'full_site').
	 * @param array  $target_urls Current audited URL list.
	 * @return array|WP_Error Result array with message and updated check payload.
	 */
	public function execute( $fix_id, $params = array(), $target_url = '', $mode = 'single', $target_urls = array() ) {
		switch ( $fix_id ) {
			case 'enable_llms_txt':
				$this->llms_txt->update_settings(
					array(
						'enabled' => true,
					)
				);
				$recheck = $this->engine->recheck_single_diagnostic( 'check_llms_txt', $target_url, $mode, $target_urls );
				if ( is_wp_error( $recheck ) ) {
					return $recheck;
				}
				return array(
					'fix_id'       => 'enable_llms_txt',
					'check_id'     => 'check_llms_txt',
					'message'      => __( 'Virtual /llms.txt enabled and published! Re-tested check passed.', 'zhs-site-audit-seo-diagnostics' ),
					'recheck_data' => $recheck,
					'llms_status'  => $this->llms_txt->get_status_payload(),
				);

			case 'enable_search_visibility':
				update_option( 'blog_public', '1' );
				$recheck = $this->engine->recheck_single_diagnostic( 'check_canonical_and_robots', $target_url, $mode, $target_urls );
				if ( is_wp_error( $recheck ) ) {
					return $recheck;
				}
				return array(
					'fix_id'       => 'enable_search_visibility',
					'check_id'     => 'check_canonical_and_robots',
					'message'      => __( 'Search engine visibility enabled (blog_public = 1). Check re-tested.', 'zhs-site-audit-seo-diagnostics' ),
					'recheck_data' => $recheck,
				);

			case 'update_site_identity':
				$blogname = isset( $params['blogname'] ) ? sanitize_text_field( (string) $params['blogname'] ) : '';
				$blogdesc = isset( $params['blogdescription'] ) ? sanitize_text_field( (string) $params['blogdescription'] ) : '';

				if ( empty( $blogname ) ) {
					return new WP_Error(
						'zhs_audit_empty_blogname',
						__( 'Site Title cannot be empty.', 'zhs-site-audit-seo-diagnostics' ),
						array( 'status' => 400 )
					);
				}

				update_option( 'blogname', $blogname );
				if ( isset( $params['blogdescription'] ) ) {
					update_option( 'blogdescription', $blogdesc );
				}

				$recheck_title = $this->engine->recheck_single_diagnostic( 'check_title_tag', $target_url, $mode, $target_urls );
				$recheck_brand = $this->engine->recheck_single_diagnostic( 'check_ai_entity_readiness', $target_url, $mode, $target_urls );

				return array(
					'fix_id'           => 'update_site_identity',
					'check_id'         => ! empty( $params['source_check_id'] ) ? sanitize_key( $params['source_check_id'] ) : 'check_title_tag',
					'message'          => __( 'Site Title and Tagline updated! Re-tested Title and AI Brand checks.', 'zhs-site-audit-seo-diagnostics' ),
					'recheck_data'     => ! is_wp_error( $recheck_brand ) ? $recheck_brand : $recheck_title,
					'secondary_checks' => array(
						'check_title_tag'           => ! is_wp_error( $recheck_title ) ? $recheck_title : null,
						'check_ai_entity_readiness' => ! is_wp_error( $recheck_brand ) ? $recheck_brand : null,
					),
					'site_identity'    => array(
						'blogname'        => get_bloginfo( 'name' ),
						'blogdescription' => get_bloginfo( 'description' ),
					),
				);

			default:
				return new WP_Error(
					'zhs_audit_invalid_quick_fix',
					__( 'Unknown quick fix identifier.', 'zhs-site-audit-seo-diagnostics' ),
					array( 'status' => 400 )
				);
		}
	}

	/**
	 * Detect ZHS AI Alt Text Generator install/activation status for contextual helper links.
	 *
	 * @return array Helper metadata with safe WordPress admin link.
	 */
	public function get_alt_text_plugin_helper() {
		if ( ! function_exists( 'is_plugin_active' ) && defined( 'ABSPATH' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$slug       = 'zhs-ai-alt-text-generator';
		$candidates = array(
			'zhs-ai-alt-text-generator/zhs-ai-alt-text-generator.php',
			'zhs-ai-alt-text/zhs-ai-alt-text-generator.php',
		);

		$installed_plugins = function_exists( 'get_plugins' ) ? get_plugins() : array();
		$is_active         = false;
		$is_installed      = false;

		foreach ( $candidates as $plugin_file ) {
			if ( function_exists( 'is_plugin_active' ) && is_plugin_active( $plugin_file ) ) {
				$is_active    = true;
				$is_installed = true;
				break;
			}
			if ( isset( $installed_plugins[ $plugin_file ] ) ) {
				$is_installed = true;
			}
		}

		if ( $is_active ) {
			return array(
				'state' => 'active',
				'label' => __( 'Open ZHS AI Alt Text Generator', 'zhs-site-audit-seo-diagnostics' ),
				'url'   => esc_url_raw( admin_url( 'options-general.php?page=' . $slug ) ),
			);
		}

		if ( $is_installed ) {
			return array(
				'state' => 'installed',
				'label' => __( 'Activate ZHS AI Alt Text Generator', 'zhs-site-audit-seo-diagnostics' ),
				'url'   => esc_url_raw( admin_url( 'plugins.php?s=' . rawurlencode( 'ZHS AI Alt Text' ) ) ),
			);
		}

		return array(
			'state' => 'not_installed',
			'label' => __( 'Fix with ZHS AI Alt Text Generator', 'zhs-site-audit-seo-diagnostics' ),
			'url'   => esc_url_raw( admin_url( 'plugin-install.php?tab=plugin-information&plugin=' . $slug ) ),
		);
	}
}
