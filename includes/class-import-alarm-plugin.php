<?php
/**
 * Plugin bootstrap: wires the settings page, the five-minute status check and
 * the WP All Import heartbeat hooks.
 *
 * @package Import_Alarm
 */

defined( 'ABSPATH' ) || exit;

/**
 * Small service locator for the plugin's parts.
 */
final class Import_Alarm_Plugin {

	/** WP-Cron hook for the five-minute status check. */
	const CRON_HOOK = 'import_alarm_check';

	/** Name of the custom five-minute schedule. */
	const CRON_SCHEDULE = 'import_alarm_5min';

	/** @var Import_Alarm_Plugin|null */
	private static $instance = null;

	/**
	 * Singleton accessor.
	 *
	 * @return Import_Alarm_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register hooks. Called once, at plugin load.
	 *
	 * @return void
	 */
	public function boot() {
		add_filter( 'cron_schedules', array( $this, 'add_cron_schedule' ) );

		Import_Alarm_Settings::init();
		Import_Alarm_Checker::init();
		Import_Alarm_Imports::init();

		add_action( 'plugins_loaded', array( $this, 'load_textdomain' ) );
		add_action( 'init', array( __CLASS__, 'maybe_schedule' ) );
	}

	/**
	 * Add the five-minute cron interval WordPress does not ship with.
	 *
	 * @param array $schedules Existing schedules.
	 * @return array
	 */
	public function add_cron_schedule( $schedules ) {
		if ( ! isset( $schedules[ self::CRON_SCHEDULE ] ) ) {
			$schedules[ self::CRON_SCHEDULE ] = array(
				'interval' => 300,
				'display'  => __( 'Every five minutes (Fyrline Import Watchdog)', 'fyrline-import-watchdog' ),
			);
		}
		return $schedules;
	}

	/**
	 * Load translations.
	 *
	 * @return void
	 */
	public function load_textdomain() {
		// WordPress.org loads translations for hosted plugins automatically (WP 4.6+).
	}

	/**
	 * Schedule the status check on activation.
	 *
	 * The five-minute interval is registered by this plugin, so it is available
	 * by the time activation runs; if it ever is not, fall back to hourly rather
	 * than leave the site unwatched.
	 *
	 * @return void
	 */
	public static function activate() {
		if ( wp_next_scheduled( self::CRON_HOOK ) ) {
			return;
		}
		wp_schedule_event( time() + 60, self::CRON_SCHEDULE, self::CRON_HOOK );
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 60, 'hourly', self::CRON_HOOK );
		}
	}

	/**
	 * Re-create the cron event if it went missing (plugin copied in by hand,
	 * cron option cleared by another plugin, and so on).
	 *
	 * @return void
	 */
	public static function maybe_schedule() {
		if ( wp_next_scheduled( self::CRON_HOOK ) ) {
			return;
		}
		wp_schedule_event( time() + 60, self::CRON_SCHEDULE, self::CRON_HOOK );
	}

	/**
	 * Remove the status check on deactivation. Data is left in place on purpose;
	 * uninstall.php removes it.
	 *
	 * @return void
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}
}
