<?php
/**
 * The five-minute status check that turns a silent import into one email.
 *
 * @package Import_Alarm
 */

defined( 'ABSPATH' ) || exit;

/**
 * Cron-driven poller for /v1/status.
 */
final class Import_Alarm_Checker {

	/** Option: Unix time of the last successful check. */
	const LAST_CHECK_OPTION = 'import_alarm_last_check';

	/** Option: last transport/auth error, shown on the settings page. */
	const LAST_ERROR_OPTION = 'import_alarm_last_error';

	/**
	 * Register the cron callback.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( Import_Alarm_Plugin::CRON_HOOK, array( __CLASS__, 'run' ) );
	}

	/**
	 * One check. Sends nothing when the plugin is disabled or has no token.
	 *
	 * @return void
	 */
	public static function run() {
		$settings = Import_Alarm_Settings::get();

		if ( empty( $settings['enabled'] ) ) {
			return;
		}

		$client = new Import_Alarm_Client( $settings['base_url'], $settings['token'] );
		if ( ! $client->has_token() ) {
			self::record_error( __( 'No token is configured, so no status check was made.', 'fyrline-import-watchdog' ) );
			return;
		}

		$status = $client->status();
		if ( is_wp_error( $status ) ) {
			self::record_error( $status->get_error_message() );
			return;
		}

		$state  = get_option( Import_Alarm_Alerts::STATE_OPTION, array() );
		$result = Import_Alarm_Alerts::evaluate( $status, is_array( $state ) ? $state : array(), time() );

		$to = (string) get_option( 'admin_email' );
		foreach ( $result['mails'] as $mail ) {
			if ( '' === $to ) {
				break;
			}
			wp_mail( $to, $mail['subject'], $mail['body'] );
		}

		update_option( Import_Alarm_Alerts::STATE_OPTION, $result['state'], false );
		update_option( self::LAST_CHECK_OPTION, time(), false );
		update_option( self::LAST_ERROR_OPTION, '', false );
	}

	/**
	 * Store a human-readable error for the settings page.
	 *
	 * @param string $message Error text.
	 * @return void
	 */
	private static function record_error( $message ) {
		update_option( self::LAST_ERROR_OPTION, substr( (string) $message, 0, 300 ), false );
	}
}
