<?php
/**
 * ZHS Site Audit and SEO Diagnostics - REST API Endpoints
 *
 * Exposes REST API routes for executing audits and retrieving results asynchronously.
 *
 * @package    ZHS_Site_Audit_SEO_Diagnostics
 * @subpackage ZHS_Site_Audit_SEO_Diagnostics/includes
 * @author     MD. Ziaul Hasan <https://mdziaulhasan.com/>
 * @license    GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ZHS_Audit_Rest_API {

	/**
	 * REST route namespace.
	 */
	const REST_NAMESPACE = 'zhs-audit/v1';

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
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register plugin REST routes.
	 */
	public function register_routes() {
		// GET /zhs-audit/v1/audit - Retrieve latest cached audit
		register_rest_route(
			self::REST_NAMESPACE,
			'/audit',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_audit' ),
				'permission_callback' => array( $this, 'check_permissions' ),
			)
		);

		// POST /zhs-audit/v1/audit/run - Force live audit re-check
		register_rest_route(
			self::REST_NAMESPACE,
			'/audit/run',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'run_audit' ),
				'permission_callback' => array( $this, 'check_permissions' ),
			)
		);

		// POST /zhs-audit/v1/audit/recheck-single - Re-test an individual diagnostic check
		register_rest_route(
			self::REST_NAMESPACE,
			'/audit/recheck-single',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'recheck_single' ),
				'permission_callback' => array( $this, 'check_permissions' ),
			)
		);

		// POST /zhs-audit/v1/audit/scope - Persist user selection scope
		register_rest_route(
			self::REST_NAMESPACE,
			'/audit/scope',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'save_scope' ),
				'permission_callback' => array( $this, 'check_permissions' ),
			)
		);

		// POST /zhs-audit/v1/audit/clear - Clear cached audit
		register_rest_route(
			self::REST_NAMESPACE,
			'/audit/clear',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'clear_cache' ),
				'permission_callback' => array( $this, 'check_permissions' ),
			)
		);

		// GET & POST /zhs-audit/v1/llms-txt - Retrieve or update /llms.txt generator settings
		register_rest_route(
			self::REST_NAMESPACE,
			'/llms-txt',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_llms_txt' ),
					'permission_callback' => array( $this, 'check_permissions' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save_llms_txt' ),
					'permission_callback' => array( $this, 'check_permissions' ),
				),
			)
		);

		// POST /zhs-audit/v1/quick-fix - Execute a contextual quick fix
		register_rest_route(
			self::REST_NAMESPACE,
			'/quick-fix',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'run_quick_fix' ),
				'permission_callback' => array( $this, 'check_permissions' ),
			)
		);

		// GET & POST /zhs-audit/v1/digest - Retrieve or update scheduled digest email settings
		register_rest_route(
			self::REST_NAMESPACE,
			'/digest',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_digest' ),
					'permission_callback' => array( $this, 'check_permissions' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save_digest' ),
					'permission_callback' => array( $this, 'check_permissions' ),
				),
			)
		);

		// POST /zhs-audit/v1/digest/test - Send an immediate test digest email
		register_rest_route(
			self::REST_NAMESPACE,
			'/digest/test',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'send_test_digest' ),
				'permission_callback' => array( $this, 'check_permissions' ),
			)
		);

		// POST /zhs-audit/v1/review-dismiss - Persist review prompt state cleanly
		register_rest_route(
			self::REST_NAMESPACE,
			'/review-dismiss',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'dismiss_review' ),
				'permission_callback' => array( $this, 'check_permissions' ),
			)
		);
	}

	/**
	 * Permission check: Only administrators / users with manage_options capability,
	 * with strict CSRF verification for write requests.
	 *
	 * @param WP_REST_Request $request
	 * @return bool|WP_Error
	 */
	public function check_permissions( $request ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error(
				'zhs_audit_forbidden',
				__( 'You do not have permission to access SEO Inspector audit diagnostics.', 'zhs-site-audit-seo-diagnostics' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		// Enforce CSRF nonce validation for state-changing requests
		if ( in_array( $request->get_method(), array( 'POST', 'PUT', 'DELETE', 'PATCH' ), true ) ) {
			$nonce = $request->get_header( 'x_wp_nonce' );
			if ( ! $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
				return new WP_Error(
					'zhs_audit_invalid_nonce',
					__( 'Invalid or missing CSRF token (X-WP-Nonce).', 'zhs-site-audit-seo-diagnostics' ),
					array( 'status' => 403 )
				);
			}
		}

		return true;
	}

	/**
	 * GET callback: Retrieve cached audit data or trigger initial audit if empty.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response
	 */
	public function get_audit( $request ) {
		$url_param  = $request->get_param( 'url' );
		$urls_param = $request->get_param( 'urls' );
		$mode_param = $request->get_param( 'mode' );

		// If no parameters provided, default to user's saved persistent scope
		if ( empty( $mode_param ) && empty( $url_param ) && empty( $urls_param ) ) {
			$active_scope = $this->engine->get_active_scope();
			$mode         = $active_scope['mode'] ?? 'single';
			$target_url   = $active_scope['target_url'] ?? '';
			$target_urls  = $active_scope['target_urls'] ?? array();
		} else {
			$mode        = sanitize_key( $mode_param ?: 'single' );
			$target_url  = '';
			$target_urls = array();

			if ( ! empty( $url_param ) ) {
				$target_url = esc_url_raw( $url_param );
			}

			if ( ! empty( $urls_param ) ) {
				if ( is_array( $urls_param ) ) {
					$target_urls = array_map( 'esc_url_raw', $urls_param );
				} elseif ( is_string( $urls_param ) ) {
					$target_urls = array_map( 'esc_url_raw', array_filter( array_map( 'trim', explode( ',', $urls_param ) ) ) );
				}
			}
		}

		$audit = $this->engine->run_audit( false, $target_url, $mode, $target_urls );
		return new WP_REST_Response(
			array(
				'success' => true,
				'data'    => $audit,
				'message' => __( 'Audit data retrieved successfully.', 'zhs-site-audit-seo-diagnostics' ),
			),
			200
		);
	}

	/**
	 * POST callback: Force a fresh live audit scan.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response
	 */
	public function run_audit( $request ) {
		$target_url  = '';
		$target_urls = array();
		$mode        = 'single';

		$json_params = $request->get_json_params();
		if ( is_array( $json_params ) ) {
			if ( ! empty( $json_params['mode'] ) ) {
				$mode = sanitize_key( $json_params['mode'] );
			}
			if ( ! empty( $json_params['url'] ) ) {
				$target_url = esc_url_raw( $json_params['url'] );
			}
			if ( ! empty( $json_params['urls'] ) && is_array( $json_params['urls'] ) ) {
				$target_urls = array_map( 'esc_url_raw', $json_params['urls'] );
			}
		}

		// Fallback to request parameters
		if ( empty( $target_url ) && ! empty( $request->get_param( 'url' ) ) ) {
			$target_url = esc_url_raw( $request->get_param( 'url' ) );
		}
		if ( empty( $target_urls ) && ! empty( $request->get_param( 'urls' ) ) ) {
			$urls_param = $request->get_param( 'urls' );
			if ( is_array( $urls_param ) ) {
				$target_urls = array_map( 'esc_url_raw', $urls_param );
			} elseif ( is_string( $urls_param ) ) {
				$target_urls = array_map( 'esc_url_raw', array_filter( array_map( 'trim', explode( ',', $urls_param ) ) ) );
			}
		}
		if ( $mode === 'single' && ! empty( $request->get_param( 'mode' ) ) ) {
			$mode = sanitize_key( $request->get_param( 'mode' ) );
		}

		$audit = $this->engine->run_audit( true, $target_url, $mode, $target_urls );
		return new WP_REST_Response(
			array(
				'success' => true,
				'data'    => $audit,
				'message' => __( 'Live audit completed successfully.', 'zhs-site-audit-seo-diagnostics' ),
			),
			200
		);
	}

	/**
	 * POST callback: Re-test a single diagnostic check on demand.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function recheck_single( $request ) {
		$check_id    = '';
		$target_url  = '';
		$target_urls = array();
		$mode        = 'single';

		$json_params = $request->get_json_params();
		if ( is_array( $json_params ) ) {
			if ( ! empty( $json_params['check_id'] ) ) {
				$check_id = sanitize_key( $json_params['check_id'] );
			}
			if ( ! empty( $json_params['mode'] ) ) {
				$mode = sanitize_key( $json_params['mode'] );
			}
			if ( ! empty( $json_params['url'] ) ) {
				$target_url = esc_url_raw( $json_params['url'] );
			}
			if ( ! empty( $json_params['urls'] ) && is_array( $json_params['urls'] ) ) {
				$target_urls = array_map( 'esc_url_raw', $json_params['urls'] );
			}
		}

		// Fallback to request parameters
		if ( empty( $check_id ) && ! empty( $request->get_param( 'check_id' ) ) ) {
			$check_id = sanitize_key( $request->get_param( 'check_id' ) );
		}
		if ( empty( $target_url ) && ! empty( $request->get_param( 'url' ) ) ) {
			$target_url = esc_url_raw( $request->get_param( 'url' ) );
		}
		if ( empty( $target_urls ) && ! empty( $request->get_param( 'urls' ) ) ) {
			$urls_param = $request->get_param( 'urls' );
			if ( is_array( $urls_param ) ) {
				$target_urls = array_map( 'esc_url_raw', $urls_param );
			} elseif ( is_string( $urls_param ) ) {
				$target_urls = array_map( 'esc_url_raw', array_filter( array_map( 'trim', explode( ',', $urls_param ) ) ) );
			}
		}
		if ( $mode === 'single' && ! empty( $request->get_param( 'mode' ) ) ) {
			$mode = sanitize_key( $request->get_param( 'mode' ) );
		}

		if ( empty( $check_id ) ) {
			return new WP_Error(
				'zhs_audit_missing_check_id',
				__( 'Diagnostic check ID is required for re-testing.', 'zhs-site-audit-seo-diagnostics' ),
				array( 'status' => 400 )
			);
		}

		$result = $this->engine->recheck_single_diagnostic( $check_id, $target_url, $mode, $target_urls );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response(
			array(
				'success' => true,
				'data'    => $result,
				'message' => __( 'Diagnostic check re-tested successfully.', 'zhs-site-audit-seo-diagnostics' ),
			),
			200
		);
	}

	/**
	 * POST callback: Persist user's active audit scope into WordPress database.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response
	 */
	public function save_scope( $request ) {
		$mode        = 'single';
		$target_url  = '';
		$target_urls = array();

		$json = $request->get_json_params();
		if ( is_array( $json ) ) {
			if ( ! empty( $json['mode'] ) ) {
				$mode = sanitize_key( $json['mode'] );
			}
			if ( ! empty( $json['url'] ) ) {
				$target_url = esc_url_raw( $json['url'] );
			}
			if ( ! empty( $json['urls'] ) && is_array( $json['urls'] ) ) {
				$target_urls = array_map( 'esc_url_raw', $json['urls'] );
			}
		}

		if ( empty( $target_url ) && ! empty( $request->get_param( 'url' ) ) ) {
			$target_url = esc_url_raw( $request->get_param( 'url' ) );
		}
		if ( empty( $target_urls ) && ! empty( $request->get_param( 'urls' ) ) ) {
			$urls_p = $request->get_param( 'urls' );
			if ( is_array( $urls_p ) ) {
				$target_urls = array_map( 'esc_url_raw', $urls_p );
			} elseif ( is_string( $urls_p ) ) {
				$target_urls = array_map( 'esc_url_raw', array_filter( array_map( 'trim', explode( ',', $urls_p ) ) ) );
			}
		}
		if ( $mode === 'single' && ! empty( $request->get_param( 'mode' ) ) ) {
			$mode = sanitize_key( $request->get_param( 'mode' ) );
		}

		$this->engine->save_active_scope( $mode, $target_url, $target_urls );

		return new WP_REST_Response(
			array(
				'success' => true,
				'message' => __( 'Audit scope selection saved successfully.', 'zhs-site-audit-seo-diagnostics' ),
			),
			200
		);
	}

	/**
	 * POST callback: Clear audit cache.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response
	 */
	public function clear_cache( $request ) {
		delete_option( ZHS_Audit_Engine::OPTION_CACHE_KEY );
		return new WP_REST_Response(
			array(
				'success' => true,
				'message' => __( 'Audit cache cleared successfully.', 'zhs-site-audit-seo-diagnostics' ),
			),
			200
		);
	}

	/**
	 * GET callback: Retrieve current /llms.txt configuration and live preview.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_llms_txt() {
		if ( ! $this->llms_txt ) {
			return new WP_Error( 'zhs_audit_missing_module', __( '/llms.txt module unavailable.', 'zhs-site-audit-seo-diagnostics' ), array( 'status' => 500 ) );
		}

		return new WP_REST_Response(
			array(
				'success' => true,
				'data'    => $this->llms_txt->get_status_payload(),
			),
			200
		);
	}

	/**
	 * POST callback: Update /llms.txt settings and re-test check_llms_txt.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function save_llms_txt( $request ) {
		if ( ! $this->llms_txt ) {
			return new WP_Error( 'zhs_audit_missing_module', __( '/llms.txt module unavailable.', 'zhs-site-audit-seo-diagnostics' ), array( 'status' => 500 ) );
		}

		$json  = $request->get_json_params();
		$input = is_array( $json ) ? $json : $request->get_params();

		$this->llms_txt->update_settings( $input );
		$scope   = $this->engine->get_active_scope();
		$recheck = $this->engine->recheck_single_diagnostic(
			'check_llms_txt',
			$scope['target_url'] ?? '',
			$scope['mode'] ?? 'single',
			$scope['target_urls'] ?? array()
		);

		return new WP_REST_Response(
			array(
				'success'      => true,
				'data'         => $this->llms_txt->get_status_payload(),
				'recheck_data' => is_wp_error( $recheck ) ? null : $recheck,
				'message'      => __( '/llms.txt settings saved and verified.', 'zhs-site-audit-seo-diagnostics' ),
			),
			200
		);
	}

	/**
	 * POST callback: Execute contextual quick fix.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function run_quick_fix( $request ) {
		if ( ! $this->quick_fix ) {
			return new WP_Error( 'zhs_audit_missing_module', __( 'Quick Fix module unavailable.', 'zhs-site-audit-seo-diagnostics' ), array( 'status' => 500 ) );
		}

		$json   = $request->get_json_params();
		$params = is_array( $json ) ? $json : $request->get_params();
		$fix_id = ! empty( $params['fix_id'] ) ? sanitize_key( $params['fix_id'] ) : '';

		if ( empty( $fix_id ) ) {
			return new WP_Error( 'zhs_audit_missing_fix_id', __( 'Quick fix identifier is required.', 'zhs-site-audit-seo-diagnostics' ), array( 'status' => 400 ) );
		}

		$scope       = $this->engine->get_active_scope();
		$mode        = ! empty( $params['mode'] ) ? sanitize_key( $params['mode'] ) : ( $scope['mode'] ?? 'single' );
		$target_url  = ! empty( $params['url'] ) ? esc_url_raw( $params['url'] ) : ( $scope['target_url'] ?? '' );
		$target_urls = ! empty( $params['urls'] ) && is_array( $params['urls'] ) ? array_map( 'esc_url_raw', $params['urls'] ) : ( $scope['target_urls'] ?? array() );

		$result = $this->quick_fix->execute( $fix_id, $params, $target_url, $mode, $target_urls );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response(
			array(
				'success' => true,
				'data'    => $result,
				'message' => $result['message'] ?? __( 'Quick fix applied successfully.', 'zhs-site-audit-seo-diagnostics' ),
			),
			200
		);
	}

	/**
	 * GET callback: Retrieve email digest settings.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_digest() {
		if ( ! $this->digest ) {
			return new WP_Error( 'zhs_audit_missing_module', __( 'Health Digest module unavailable.', 'zhs-site-audit-seo-diagnostics' ), array( 'status' => 500 ) );
		}

		return new WP_REST_Response(
			array(
				'success' => true,
				'data'    => $this->digest->get_status_payload(),
			),
			200
		);
	}

	/**
	 * POST callback: Save scheduled health email digest settings.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function save_digest( $request ) {
		if ( ! $this->digest ) {
			return new WP_Error( 'zhs_audit_missing_module', __( 'Health Digest module unavailable.', 'zhs-site-audit-seo-diagnostics' ), array( 'status' => 500 ) );
		}

		$json  = $request->get_json_params();
		$input = is_array( $json ) ? $json : $request->get_params();

		$updated = $this->digest->update_settings( $input );
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}

		return new WP_REST_Response(
			array(
				'success' => true,
				'data'    => $updated,
				'message' => __( 'Health digest schedule updated successfully.', 'zhs-site-audit-seo-diagnostics' ),
			),
			200
		);
	}

	/**
	 * POST callback: Send test health digest email immediately.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function send_test_digest( $request ) {
		if ( ! $this->digest ) {
			return new WP_Error( 'zhs_audit_missing_module', __( 'Health Digest module unavailable.', 'zhs-site-audit-seo-diagnostics' ), array( 'status' => 500 ) );
		}

		$json      = $request->get_json_params();
		$recipient = is_array( $json ) && ! empty( $json['recipient'] ) ? $json['recipient'] : (string) $request->get_param( 'recipient' );

		$sent = $this->digest->send_test_email( $recipient );
		if ( is_wp_error( $sent ) ) {
			return $sent;
		}

		if ( ! $sent ) {
			return new WP_Error(
				'zhs_audit_mail_failed',
				__( 'WordPress wp_mail() could not send the email on this server (verify local SMTP/mail config).', 'zhs-site-audit-seo-diagnostics' ),
				array( 'status' => 500 )
			);
		}

		return new WP_REST_Response(
			array(
				'success' => true,
				'message' => __( 'Test site health digest email sent! Please check your inbox.', 'zhs-site-audit-seo-diagnostics' ),
			),
			200
		);
	}

	/**
	 * POST callback: Persist review prompt dismissal status.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response
	 */
	public function dismiss_review( $request ) {
		$json   = $request->get_json_params();
		$action = is_array( $json ) && ! empty( $json['status'] ) ? sanitize_key( $json['status'] ) : 'dismissed';

		if ( 'later' === $action ) {
			update_user_meta( get_current_user_id(), 'zhs_audit_review_prompt', time() + ( 14 * DAY_IN_SECONDS ) );
		} else {
			update_user_meta( get_current_user_id(), 'zhs_audit_review_prompt', 'dismissed' );
		}

		return new WP_REST_Response(
			array(
				'success' => true,
			),
			200
		);
	}
}
