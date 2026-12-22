<?php
/**
 * Plugin Name:       Fyrline Import Watchdog
 * Plugin URI:        https://watchdog.fyrline.tech/
 * Description:       Dead-man's switch for scheduled imports. Sends a heartbeat to the Fyrline Import Watchdog service when an import starts and finishes, and emails you once when an import goes silent.
 * Version:           1.1.0
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            Fyrline
 * Author URI:        https://profiles.wordpress.org/darknesshasfallen/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       fyrline-import-watchdog
 *
 * @package Import_Alarm
 */

defined( 'ABSPATH' ) || exit;

define( 'IMPORT_ALARM_VERSION', '1.1.0' );
define( 'IMPORT_ALARM_FILE', __FILE__ );
define( 'IMPORT_ALARM_DIR', __DIR__ . '/' );

require_once IMPORT_ALARM_DIR . 'includes/class-import-alarm-plugin.php';
require_once IMPORT_ALARM_DIR . 'includes/class-import-alarm-client.php';
require_once IMPORT_ALARM_DIR . 'includes/class-import-alarm-alerts.php';
require_once IMPORT_ALARM_DIR . 'includes/class-import-alarm-settings.php';
require_once IMPORT_ALARM_DIR . 'includes/class-import-alarm-checker.php';
require_once IMPORT_ALARM_DIR . 'includes/class-import-alarm-imports.php';

register_activation_hook( __FILE__, array( 'Import_Alarm_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Import_Alarm_Plugin', 'deactivate' ) );

Import_Alarm_Plugin::instance()->boot();
