<?php
/**
 * Heartbeat senders: WP All Import hooks and the manual ping.
 *
 * Read-only with respect to content: these callbacks only send two small HTTP
 * requests. They never touch posts, terms, files or import settings.
 *
 * @package Import_Alarm
 */

defined( 'ABSPATH' ) || exit;

/**
 * Heartbeats triggered by import lifecycle events.
 */
final class Import_Alarm_Imports {

	/**
	 * Register hooks.
	 *
	 * Verified against WP All Import's action reference:
	 * - pmxi_before_xml_import( int $import_id )
	 * - pmxi_after_xml_import( int $import_id, object $import )
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'pmxi_before_xml_import', array( __CLASS__, 'on_import_start' ), 10, 1 );
		add_action( 'pmxi_after_xml_import', array( __CLASS__, 'on_import_finish' ), 10, 2 );
		add_action( 'import_alarm_manual_ping', array( __CLASS__, 'ping_manual' ), 10, 1 );
	}

	/**
	 * Import started.
	 *
	 * @param int $wpai_id WP All Import import id.
	 * @return void
	 */
	public static function on_import_start( $wpai_id ) {
		self::send_for_import( $wpai_id, 'start', null );
	}

	/**
	 * Import finished.
	 *
	 * @param int         $wpai_id WP All Import import id.
	 * @param object|null $import  Import record with run statistics.
	 * @return void
	 */
	public static function on_import_finish( $wpai_id, $import = null ) {
		self::send_for_import( $wpai_id, 'finish', self::count_from_import( $import ) );
	}

	/**
	 * Ping the rows that are not tied to WP All Import.
	 *
	 * Fire `do_action( 'import_alarm_manual_ping' )` from your own import job (or
	 * from a WP-Cron event scheduled right after it). Pass a service schedule id
	 * to ping exactly one row.
	 *
	 * @param int $only_service_id Optional service schedule id.
	 * @return void
	 */
	public static function ping_manual( $only_service_id = 0 ) {
		$client = self::client();
		if ( null === $client ) {
			return;
		}

		$only_service_id = (int) $only_service_id;
		foreach ( self::schedules() as $row ) {
			if ( 0 !== (int) $row['wpai_id'] ) {
				continue;
			}
			if ( $only_service_id > 0 && (int) $row['service_id'] !== $only_service_id ) {
				continue;
			}
			if ( (int) $row['service_id'] <= 0 ) {
				continue;
			}
			$client->heartbeat( (int) $row['service_id'], 'start' );
			$client->heartbeat( (int) $row['service_id'], 'finish', 0 );
		}
	}

	/**
	 * Send a heartbeat for every row watching a given WP All Import id.
	 *
	 * @param int      $wpai_id WP All Import import id.
	 * @param string   $kind    'start' or 'finish'.
	 * @param int|null $count   Rows reported.
	 * @return void
	 */
	private static function send_for_import( $wpai_id, $kind, $count ) {
		$wpai_id = (int) $wpai_id;
		if ( $wpai_id <= 0 ) {
			return;
		}

		$client = self::client();
		if ( null === $client ) {
			return;
		}

		foreach ( self::schedules() as $row ) {
			if ( (int) $row['wpai_id'] !== $wpai_id ) {
				continue;
			}
			if ( (int) $row['service_id'] <= 0 ) {
				continue;
			}
			$client->heartbeat( (int) $row['service_id'], $kind, $count );
		}
	}

	/**
	 * Build a client, or null when monitoring is off or unconfigured.
	 *
	 * @return Import_Alarm_Client|null
	 */
	private static function client() {
		$settings = Import_Alarm_Settings::get();
		if ( empty( $settings['enabled'] ) || '' === (string) $settings['token'] ) {
			return null;
		}
		$client = new Import_Alarm_Client( $settings['base_url'], $settings['token'] );
		return $client->has_token() ? $client : null;
	}

	/**
	 * Configured schedule rows.
	 *
	 * @return array
	 */
	private static function schedules() {
		$settings = Import_Alarm_Settings::get();
		return is_array( $settings['schedules'] ) ? $settings['schedules'] : array();
	}

	/**
	 * Pull a row count out of the import record WP All Import passes in.
	 *
	 * @param mixed $import Import record.
	 * @return int
	 */
	private static function count_from_import( $import ) {
		if ( ! is_object( $import ) ) {
			return 0;
		}
		foreach ( array( 'imported', 'created', 'updated' ) as $property ) {
			if ( isset( $import->$property ) && is_numeric( $import->$property ) ) {
				return max( 0, (int) $import->$property );
			}
		}
		return 0;
	}
}
