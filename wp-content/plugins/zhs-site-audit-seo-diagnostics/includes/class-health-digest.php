<?php
/**
 * ZHS Site Audit and SEO Diagnostics - Scheduled Site Health Email Digest
 *
 * Manages WordPress WP-Cron scheduling (weekly or monthly) and delivers
 * concise HTML site health summaries directly to the administrator inbox.
 *
 * @package    ZHS_Site_Audit_SEO_Diagnostics
 * @subpackage ZHS_Site_Audit_SEO_Diagnostics/includes
 * @author     MD. Ziaul Hasan <https://mdziaulhasan.com/>
 * @license    GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ZHS_Audit_Health_Digest {

	/**
	 * Option key storing digest settings.
	 */
	const OPTION_KEY = 'zhs_audit_digest_settings';

	/**
	 * Cron hook identifier.
	 */
	const CRON_HOOK = 'zhs_audit_health_digest_cron';

	/**
	 * Audit engine instance.
	 *
	 * @var ZHS_Audit_Engine
	 */
	private $engine;

	/**
	 * Constructor.
	 *
	 * @param ZHS_Audit_Engine $engine Audit engine.
	 */
	public function __construct( ZHS_Audit_Engine $engine ) {
		$this->engine = $engine;
	}

	/**
	 * Register cron filters and execution hook.
	 */
	public function register_hooks() {
		add_filter( 'cron_schedules', array( $this, 'register_monthly_interval' ) );
		add_action( self::CRON_HOOK, array( $this, 'run_scheduled_digest' ) );
	}

	/**
	 * Add a 30-day 'monthly' recurrence interval to WP-Cron.
	 *
	 * @param array $schedules Existing schedules.
	 * @return array
	 */
	public function register_monthly_interval( $schedules ) {
		if ( ! isset( $schedules['monthly'] ) ) {
			$schedules['monthly'] = array(
				'interval' => 30 * DAY_IN_SECONDS,
				'display'  => __( 'Once Monthly', 'zhs-site-audit-seo-diagnostics' ),
			);
		}
		return $schedules;
	}

	/**
	 * Retrieve digest configuration merged with defaults.
	 *
	 * @return array
	 */
	public function get_settings() {
		$defaults = array(
			'enabled'   => false,
			'frequency' => 'monthly',
			'recipient' => (string) get_option( 'admin_email' ),
			'last_sent' => '',
		);

		$saved = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		$merged = wp_parse_args( $saved, $defaults );
		if ( empty( $merged['recipient'] ) || ! is_email( $merged['recipient'] ) ) {
			$merged['recipient'] = (string) get_option( 'admin_email' );
		}

		return $merged;
	}

	/**
	 * Update digest settings and reschedule WP-Cron cleanly.
	 *
	 * @param array $input Raw user settings.
	 * @return array|WP_Error Updated settings or validation error.
	 */
	public function update_settings( $input ) {
		$current = $this->get_settings();

		$enabled   = isset( $input['enabled'] ) ? (bool) $input['enabled'] : (bool) $current['enabled'];
		$frequency = isset( $input['frequency'] ) ? sanitize_key( (string) $input['frequency'] ) : $current['frequency'];
		if ( ! in_array( $frequency, array( 'weekly', 'monthly' ), true ) ) {
			$frequency = 'monthly';
		}

		$recipient = isset( $input['recipient'] ) ? sanitize_email( (string) $input['recipient'] ) : $current['recipient'];
		if ( empty( $recipient ) || ! is_email( $recipient ) ) {
			return new WP_Error(
				'zhs_audit_invalid_email',
				__( 'Please enter a valid recipient email address.', 'zhs-site-audit-seo-diagnostics' ),
				array( 'status' => 400 )
			);
		}

		$updated = array(
			'enabled'   => $enabled,
			'frequency' => $frequency,
			'recipient' => $recipient,
			'last_sent' => $current['last_sent'],
		);

		update_option( self::OPTION_KEY, $updated, false );
		$this->sync_cron_schedule( $updated );

		return $this->get_status_payload();
	}

	/**
	 * Unschedule any active cron hook and schedule next event if enabled.
	 *
	 * @param array|null $settings Optional settings array.
	 */
	public function sync_cron_schedule( $settings = null ) {
		if ( null === $settings ) {
			$settings = $this->get_settings();
		}

		wp_clear_scheduled_hook( self::CRON_HOOK );

		if ( ! empty( $settings['enabled'] ) ) {
			$recurrence = ( 'weekly' === $settings['frequency'] ) ? 'weekly' : 'monthly';
			$delay      = ( 'weekly' === $recurrence ) ? WEEK_IN_SECONDS : ( 30 * DAY_IN_SECONDS );
			wp_schedule_event( time() + $delay, $recurrence, self::CRON_HOOK );
		}
	}

	/**
	 * Unschedule cron job cleanly upon plugin deactivation.
	 */
	public static function clear_scheduled_cron() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Cron callback: run audit against active scope and send email digest.
	 */
	public function run_scheduled_digest() {
		$settings = $this->get_settings();
		if ( empty( $settings['enabled'] ) ) {
			return;
		}

		$scope = $this->engine->get_active_scope();
		$audit = $this->engine->run_audit(
			true,
			$scope['target_url'] ?? '',
			$scope['mode'] ?? 'single',
			$scope['target_urls'] ?? array()
		);

		$this->send_digest_email( $settings['recipient'], $audit, false );
	}

	/**
	 * Send an immediate test digest email using latest active audit data.
	 *
	 * @param string $recipient Optional target email override.
	 * @return bool|WP_Error True on mail handoff success, WP_Error on validation failure.
	 */
	public function send_test_email( $recipient = '' ) {
		$settings = $this->get_settings();
		$email    = ! empty( $recipient ) ? sanitize_email( $recipient ) : $settings['recipient'];

		if ( empty( $email ) || ! is_email( $email ) ) {
			return new WP_Error(
				'zhs_audit_invalid_email',
				__( 'Please enter a valid recipient email address.', 'zhs-site-audit-seo-diagnostics' ),
				array( 'status' => 400 )
			);
		}

		$active = $this->engine->get_active_cached_audit();
		$audit  = $active['audit'];
		if ( empty( $audit['checks'] ) ) {
			$scope = $active['scope'];
			$audit = $this->engine->run_audit(
				true,
				$scope['target_url'] ?? '',
				$scope['mode'] ?? 'single',
				$scope['target_urls'] ?? array()
			);
		}

		return $this->send_digest_email( $email, $audit, true );
	}

	/**
	 * Format and dispatch HTML digest email via wp_mail().
	 *
	 * @param string $recipient Email address.
	 * @param array  $audit     Audit result payload.
	 * @param bool   $is_test   Whether triggered manually as a test.
	 * @return bool
	 */
	private function send_digest_email( $recipient, $audit, $is_test = false ) {
		$site_name = wp_strip_all_tags( html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ) );
		$score     = isset( $audit['score'] ) ? (int) $audit['score'] : 0;
		$grade     = isset( $audit['grade'] ) ? (string) $audit['grade'] : 'N/A';
		$passed    = isset( $audit['passed_count'] ) ? (int) $audit['passed_count'] : 0;
		$partial   = isset( $audit['partial_count'] ) ? (int) $audit['partial_count'] : 0;
		$failed    = isset( $audit['failed_count'] ) ? (int) $audit['failed_count'] : 0;
		$dash_url  = admin_url( 'admin.php?page=zhs-site-audit-seo-diagnostics' );

		$priority_items = array();
		if ( ! empty( $audit['checks'] ) && is_array( $audit['checks'] ) ) {
			foreach ( $audit['checks'] as $chk ) {
				if ( isset( $chk['status'] ) && 'pass' !== $chk['status'] ) {
					$priority_items[] = $chk;
				}
				if ( count( $priority_items ) >= 3 ) {
					break;
				}
			}
		}

		$subject = $is_test
			/* translators: 1: Site name, 2: Audit score percentage */
			? sprintf( __( '[Test] %1$s SEO & GEO Health Digest: %2$d%% Score', 'zhs-site-audit-seo-diagnostics' ), $site_name, $score )
			/* translators: 1: Site name, 2: Audit score percentage, 3: Letter grade */
			: sprintf( __( '%1$s Site Health Digest: %2$d%% (Grade %3$s)', 'zhs-site-audit-seo-diagnostics' ), $site_name, $score, $grade );

		$issues_html = '';
		if ( ! empty( $priority_items ) ) {
			$issues_html .= '<h3 style="margin:20px 0 10px;font-size:15px;color:#0f172a;">' . esc_html__( 'Top Priority Items to Fix', 'zhs-site-audit-seo-diagnostics' ) . '</h3><ul style="padding-left:18px;margin:0;color:#334155;">';
			foreach ( $priority_items as $item ) {
				$badge_color  = ( 'fail' === $item['status'] ) ? '#dc2626' : '#d97706';
				$issues_html .= sprintf(
					'<li style="margin-bottom:8px;"><strong style="color:%1$s;">[%2$s]</strong> <strong>%3$s:</strong> %4$s</li>',
					esc_attr( $badge_color ),
					esc_html( strtoupper( $item['status'] ) ),
					esc_html( $item['title'] ?? '' ),
					esc_html( $item['summary'] ?? '' )
				);
			}
			$issues_html .= '</ul>';
		} else {
			$issues_html .= '<p style="margin:18px 0;padding:12px;background:#ecfdf5;border-radius:8px;color:#065f46;font-weight:600;">' . esc_html__( 'All 18 SEO, Usability, Accessibility & GEO checks passed!', 'zhs-site-audit-seo-diagnostics' ) . '</p>';
		}

		$body = sprintf(
			'<div style="font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,sans-serif;max-width:600px;margin:20px auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;">
				<div style="background:#0f172a;color:#ffffff;padding:24px;">
					<div style="font-size:12px;text-transform:uppercase;letter-spacing:1px;color:#38bdf8;font-weight:700;">%1$s</div>
					<h2 style="margin:6px 0 0;font-size:20px;">%2$s</h2>
				</div>
				<div style="padding:24px;">
					<div style="display:flex;gap:16px;padding:16px;background:#f8fafc;border-radius:10px;border:1px solid #e2e8f0;margin-bottom:18px;">
						<div>
							<div style="font-size:12px;color:#64748b;">%3$s</div>
							<div style="font-size:28px;font-weight:800;color:#0284c7;">%4$d%% <span style="font-size:14px;color:#0f172a;">(Grade %5$s)</span></div>
						</div>
					</div>
					<p style="margin:0 0 16px;font-size:14px;color:#334155;">%6$s</p>
					%7$s
					<div style="margin-top:24px;">
						<a href="%8$s" style="display:inline-block;background:#0284c7;color:#ffffff;text-decoration:none;padding:11px 20px;border-radius:8px;font-weight:600;font-size:14px;">%9$s</a>
					</div>
				</div>
				<div style="padding:14px 24px;background:#f8fafc;border-top:1px solid #e2e8f0;font-size:12px;color:#64748b;">%10$s</div>
			</div>',
			esc_html__( 'ZHS Site Audit & SEO Diagnostics', 'zhs-site-audit-seo-diagnostics' ),
			esc_html( $site_name ),
			esc_html__( 'Overall Site Health Score', 'zhs-site-audit-seo-diagnostics' ),
			$score,
			esc_html( $grade ),
			sprintf(
				/* translators: 1: Passed count, 2: Warning count, 3: Failed count */
				esc_html__( 'Summary: %1$d Passed • %2$d Warnings • %3$d Failed across 18 diagnostic checks.', 'zhs-site-audit-seo-diagnostics' ),
				$passed,
				$partial,
				$failed
			),
			$issues_html,
			esc_url( $dash_url ),
			esc_html__( 'Open Full Audit Dashboard', 'zhs-site-audit-seo-diagnostics' ),
			esc_html__( 'Sent locally from your WordPress site with zero external cloud tracking.', 'zhs-site-audit-seo-diagnostics' )
		);

		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		$sent    = wp_mail( $recipient, $subject, $body, $headers );

		if ( $sent && ! $is_test ) {
			$settings              = $this->get_settings();
			$settings['last_sent'] = current_time( 'mysql' );
			update_option( self::OPTION_KEY, $settings, false );
		}

		return (bool) $sent;
	}

	/**
	 * Return status payload including next scheduled timestamp for UI display.
	 *
	 * @return array
	 */
	public function get_status_payload() {
		$settings       = $this->get_settings();
		$next_timestamp = wp_next_scheduled( self::CRON_HOOK );

		return array(
			'enabled'        => (bool) $settings['enabled'],
			'frequency'      => (string) $settings['frequency'],
			'recipient'      => (string) $settings['recipient'],
			'last_sent'      => (string) $settings['last_sent'],
			'next_scheduled' => $next_timestamp ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $next_timestamp ) : '',
		);
	}
}
