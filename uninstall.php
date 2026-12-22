<?php
/**
 * Uninstall: remove every trace of the plugin.
 *
 * The plugin has no custom tables, no transients and no uploaded files, so this
 * deletes four options and clears the two cron hooks — on every site of a
 * multisite network.
 *
 * @package Import_Alarm
 */

defined( 'ABSPATH' ) || exit;
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove the plugin's data for the current site.
 *
 * @return void
 */
function import_alarm_uninstall_site() {
	delete_option( 'import_alarm_settings' );
	delete_option( 'import_alarm_state' );
	delete_option( 'import_alarm_last_check' );
	delete_option( 'import_alarm_last_error' );

	wp_clear_scheduled_hook( 'import_alarm_check' );
	wp_clear_scheduled_hook( 'import_alarm_manual_ping' );
}

if ( is_multisite() ) {
	$import_alarm_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $import_alarm_sites as $import_alarm_site_id ) {
		switch_to_blog( (int) $import_alarm_site_id );
		import_alarm_uninstall_site();
		restore_current_blog();
	}
	unset( $import_alarm_sites, $import_alarm_site_id );
} else {
	import_alarm_uninstall_site();
}
