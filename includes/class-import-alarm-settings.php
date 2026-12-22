<?php
/**
 * Settings page (Tools → Fyrline Import Watchdog) and the save handler.
 *
 * All input is capability-checked, nonce-checked, sanitised and escaped. The
 * token is write-only from the browser's point of view: it is never rendered
 * back into the page.
 *
 * @package Import_Alarm
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings storage and admin UI.
 */
final class Import_Alarm_Settings {

	/** Option name. */
	const OPTION = 'import_alarm_settings';

	/** Settings group. */
	const GROUP = 'import_alarm';

	/** Page slug. */
	const PAGE = 'import-alarm';

	/** Nonce action. */
	const NONCE_ACTION = 'import_alarm_save';

	/** Nonce field name. */
	const NONCE_FIELD = 'import_alarm_nonce';

	/** Placeholder until the pilot host is set. */
	const DEFAULT_BASE_URL = 'https://watchdog.fyrline.tech';

	/** Blank rows offered under the saved schedules. */
	const BLANK_ROWS = 2;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_action( 'admin_post_import_alarm_save', array( __CLASS__, 'handle_save' ) );
	}

	/**
	 * Add the page under Tools.
	 *
	 * @return void
	 */
	public static function add_page() {
		add_management_page(
			__( 'Fyrline Import Watchdog', 'fyrline-import-watchdog' ),
			__( 'Fyrline Import Watchdog', 'fyrline-import-watchdog' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'   => false,
			'base_url'  => self::DEFAULT_BASE_URL,
			'token'     => '',
			'schedules' => array(),
		);
	}

	/**
	 * Current settings, merged over the defaults.
	 *
	 * @return array
	 */
	public static function get() {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$out    = wp_parse_args( $stored, self::defaults() );

		$out['enabled']   = ! empty( $out['enabled'] );
		$out['base_url']  = is_string( $out['base_url'] ) ? $out['base_url'] : self::DEFAULT_BASE_URL;
		$out['token']     = is_string( $out['token'] ) ? $out['token'] : '';
		$out['schedules'] = is_array( $out['schedules'] ) ? array_values( $out['schedules'] ) : array();

		return $out;
	}

	/**
	 * Validate a service base URL. HTTPS anywhere; plain HTTP only for a local
	 * development host.
	 *
	 * @param string $url Candidate URL.
	 * @return bool
	 */
	public static function is_allowed_base_url( $url ) {
		if ( ! is_string( $url ) || '' === $url ) {
			return false;
		}
		if ( 0 === strpos( $url, 'https://' ) ) {
			return true;
		}
		if ( preg_match( '#^http://(localhost|127\.0\.0\.1)(:\d+)?(/|$)#i', $url ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Sanitise a raw $_POST payload into the stored shape.
	 *
	 * @param array $post Raw request data.
	 * @return array
	 */
	public static function sanitize( $post ) {
		$existing = self::get();
		$raw      = ( isset( $post['import_alarm_settings'] ) && is_array( $post['import_alarm_settings'] ) )
			? $post['import_alarm_settings']
			: array();

		$out            = self::defaults();
		$out['enabled'] = ! empty( $raw['enabled'] );

		$url = isset( $raw['base_url'] ) ? esc_url_raw( trim( (string) $raw['base_url'] ) ) : '';
		if ( ! self::is_allowed_base_url( $url ) ) {
			$url = self::is_allowed_base_url( $existing['base_url'] ) ? $existing['base_url'] : self::DEFAULT_BASE_URL;
		}
		$out['base_url'] = untrailingslashit( $url );

		$token = isset( $raw['token'] ) ? trim( sanitize_text_field( (string) $raw['token'] ) ) : '';
		if ( '' !== $token ) {
			$out['token'] = $token;
		} elseif ( ! empty( $raw['clear_token'] ) ) {
			$out['token'] = '';
		} else {
			// Blank field means "keep the stored token".
			$out['token'] = $existing['token'];
		}
		if ( function_exists( 'mb_substr' ) ) {
			$out['token'] = mb_substr( $out['token'], 0, 200 );
		} else {
			$out['token'] = substr( $out['token'], 0, 200 );
		}

		$rows    = ( isset( $raw['schedules'] ) && is_array( $raw['schedules'] ) ) ? $raw['schedules'] : array();
		$clean   = array();
		$service = array();

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			if ( ! empty( $row['delete'] ) ) {
				continue;
			}

			$label = isset( $row['label'] ) ? sanitize_text_field( (string) $row['label'] ) : '';
			$wpai  = isset( $row['wpai_id'] ) ? max( 0, (int) $row['wpai_id'] ) : 0;
			$sid   = isset( $row['service_id'] ) ? max( 0, (int) $row['service_id'] ) : 0;
			$mins  = isset( $row['interval'] ) ? max( 0, (int) $row['interval'] ) : 0;
			$grace = isset( $row['grace'] ) ? max( 0, (int) $row['grace'] ) : 0;

			if ( '' === $label && 0 === $sid ) {
				continue;
			}
			if ( $sid > 0 && isset( $service[ $sid ] ) ) {
				continue; // the same service schedule can only appear once
			}

			$interval_seconds = min( 43200, max( 1, $mins ) ) * 60; // 1 minute .. 30 days
			$grace_seconds    = min( 1440, max( 0, $grace ) ) * 60; // 0 .. 24 hours

			if ( '' === $label ) {
				/* translators: %d: service schedule id. */
				$label = sprintf( __( 'Import %d', 'fyrline-import-watchdog' ), $sid );
			}
			if ( function_exists( 'mb_substr' ) ) {
				$label = mb_substr( $label, 0, 80 );
			} else {
				$label = substr( $label, 0, 80 );
			}

			$clean[] = array(
				'label'            => $label,
				'wpai_id'          => $wpai,
				'service_id'       => $sid,
				'interval_seconds' => $interval_seconds,
				'grace_seconds'    => $grace_seconds,
			);
			if ( $sid > 0 ) {
				$service[ $sid ] = true;
			}
		}

		$out['schedules'] = array_values( $clean );

		return $out;
	}

	/**
	 * Verify the request and persist the settings.
	 *
	 * Kept separate from handle_save() so the guard can be tested without the
	 * redirect and exit that a real admin request needs.
	 *
	 * @param array $post Raw request data (usually $_POST).
	 * @return array|WP_Error Saved settings, or an error.
	 */
	public static function submit( $post ) {
		$post = wp_unslash( $post );

		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'import_alarm_forbidden', __( 'You are not allowed to change Fyrline Import Watchdog settings.', 'fyrline-import-watchdog' ) );
		}

		$nonce = isset( $post[ self::NONCE_FIELD ] ) ? sanitize_text_field( (string) $post[ self::NONCE_FIELD ] ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return new WP_Error( 'import_alarm_bad_nonce', __( 'The form expired. Reload the page and try again.', 'fyrline-import-watchdog' ) );
		}

		$clean = self::sanitize( $post );
		update_option( self::OPTION, $clean, false );

		return $clean;
	}

	/**
	 * admin-post.php callback for the settings form.
	 *
	 * @return void
	 */
	public static function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change Fyrline Import Watchdog settings.', 'fyrline-import-watchdog' ), 403 );
		}

		$result = self::submit( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified inside submit().
		$flag   = is_wp_error( $result ) ? 'error' : 'saved';

		wp_safe_redirect( admin_url( 'tools.php?page=' . self::PAGE . '&import_alarm_msg=' . $flag ) );
		exit;
	}

	/**
	 * Render the page wrapper.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to view this page.', 'fyrline-import-watchdog' ), 403 );
		}

		$notice = isset( $_GET['import_alarm_msg'] ) ? sanitize_key( wp_unslash( $_GET['import_alarm_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag.
		if ( 'saved' === $notice ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'fyrline-import-watchdog' ) . '</p></div>';
		} elseif ( 'error' === $notice ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Settings were not saved. The form may have expired — reload and try again.', 'fyrline-import-watchdog' ) . '</p></div>';
		}

		self::render( self::get() );
	}

	/**
	 * Render the settings form. The token is never printed.
	 *
	 * @param array $settings Settings to display.
	 * @return void
	 */
	public static function render( $settings ) {
		$settings = wp_parse_args( is_array( $settings ) ? $settings : array(), self::defaults() );
		$rows     = is_array( $settings['schedules'] ) ? $settings['schedules'] : array();
		$has_tok  = '' !== (string) $settings['token'];

		$last_check = (int) get_option( 'import_alarm_last_check', 0 );
		$last_error = (string) get_option( 'import_alarm_last_error', '' );

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Fyrline Import Watchdog', 'fyrline-import-watchdog' ) . '</h1>';
		echo '<p>' . esc_html__( 'Fyrline Import Watchdog watches scheduled imports. Your site sends a heartbeat when an import starts and finishes; if a run goes silent, the plugin emails you once — and once more when the import recovers.', 'fyrline-import-watchdog' ) . '</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="import_alarm_save" />';
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );

		echo '<table class="form-table" role="presentation"><tbody>';

		echo '<tr><th scope="row">' . esc_html__( 'Monitoring', 'fyrline-import-watchdog' ) . '</th><td>';
		echo '<label><input type="checkbox" name="import_alarm_settings[enabled]" value="1"' . checked( ! empty( $settings['enabled'] ), true, false ) . ' /> ';
		echo esc_html__( 'Send heartbeats and check for silent imports', 'fyrline-import-watchdog' ) . '</label>';
		echo '</td></tr>';

		echo '<tr><th scope="row"><label for="import-alarm-base-url">' . esc_html__( 'Service URL', 'fyrline-import-watchdog' ) . '</label></th><td>';
		echo '<input type="url" class="regular-text code" id="import-alarm-base-url" name="import_alarm_settings[base_url]" value="' . esc_attr( $settings['base_url'] ) . '" />';
		echo '<p class="description">' . esc_html__( 'Base URL of the Fyrline Import Watchdog service, without a trailing slash. HTTPS only (plain HTTP is accepted for localhost).', 'fyrline-import-watchdog' ) . '</p>';
		echo '</td></tr>';

		echo '<tr><th scope="row"><label for="import-alarm-token">' . esc_html__( 'Token', 'fyrline-import-watchdog' ) . '</label></th><td>';
		echo '<input type="password" class="regular-text code" id="import-alarm-token" name="import_alarm_settings[token]" value="" autocomplete="new-password" spellcheck="false" placeholder="' . esc_attr( $has_tok ? __( 'Token saved — leave blank to keep it', 'fyrline-import-watchdog' ) : __( 'Paste your account token', 'fyrline-import-watchdog' ) ) . '" />';
		if ( $has_tok ) {
			echo '<p class="description">' . esc_html__( 'A token is saved. It is stored in this site\'s options and is never shown again.', 'fyrline-import-watchdog' ) . '</p>';
			echo '<label><input type="checkbox" name="import_alarm_settings[clear_token]" value="1" /> ' . esc_html__( 'Remove the saved token', 'fyrline-import-watchdog' ) . '</label>';
		} else {
			echo '<p class="description">' . esc_html__( 'The token from your Fyrline Import Watchdog account. It is sent as a bearer token; nothing else is transmitted.', 'fyrline-import-watchdog' ) . '</p>';
		}
		echo '</td></tr>';

		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Watched imports', 'fyrline-import-watchdog' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'One row per import. "WP All Import ID" is the numeric id shown on the WP All Import manage-imports screen; 0 means the row is not tied to WP All Import and is pinged by your own code. "Service schedule ID" is the id the Fyrline Import Watchdog service returned when the schedule was created.', 'fyrline-import-watchdog' ) . '</p>';

		echo '<table class="widefat striped" style="max-width:960px"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Label', 'fyrline-import-watchdog' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'WP All Import ID', 'fyrline-import-watchdog' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Service schedule ID', 'fyrline-import-watchdog' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Every (minutes)', 'fyrline-import-watchdog' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Grace (minutes)', 'fyrline-import-watchdog' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Remove', 'fyrline-import-watchdog' ) . '</th>';
		echo '</tr></thead><tbody>';

		$index = 0;
		foreach ( $rows as $row ) {
			self::render_row( $index, $row );
			$index++;
		}
		for ( $i = 0; $i < self::BLANK_ROWS; $i++ ) {
			self::render_row( $index, array() );
			$index++;
		}

		echo '</tbody></table>';

		echo '<p class="description">' . esc_html__( 'Expected interval and grace must match the values stored on the service for that schedule. They are shown here for reference and are not used to compute deadlines.', 'fyrline-import-watchdog' ) . '</p>';

		submit_button( __( 'Save settings', 'fyrline-import-watchdog' ) );

		echo '</form>';

		echo '<h2>' . esc_html__( 'Last check', 'fyrline-import-watchdog' ) . '</h2>';
		if ( $last_check > 0 ) {
			echo '<p>' . sprintf(
				/* translators: %s: date and time in UTC. */
				esc_html__( 'Last status check: %s UTC.', 'fyrline-import-watchdog' ),
				esc_html( gmdate( 'Y-m-d H:i:s', $last_check ) )
			) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'No status check has run yet. WordPress runs it every five minutes once monitoring is enabled.', 'fyrline-import-watchdog' ) . '</p>';
		}
		if ( '' !== $last_error ) {
			echo '<p><strong>' . esc_html__( 'Last error:', 'fyrline-import-watchdog' ) . '</strong> ' . esc_html( $last_error ) . '</p>';
		}

		echo '</div>';
	}

	/**
	 * Render one schedule row.
	 *
	 * @param int   $index Row index.
	 * @param array $row   Row values.
	 * @return void
	 */
	private static function render_row( $index, $row ) {
		$row = wp_parse_args(
			is_array( $row ) ? $row : array(),
			array(
				'label'            => '',
				'wpai_id'          => 0,
				'service_id'       => 0,
				'interval_seconds' => 0,
				'grace_seconds'    => 0,
			)
		);
		$name = 'import_alarm_settings[schedules][' . (int) $index . ']';

		echo '<tr>';
		echo '<td><input type="text" class="regular-text" name="' . esc_attr( $name . '[label]' ) . '" value="' . esc_attr( $row['label'] ) . '" maxlength="80" /></td>';
		echo '<td><input type="number" class="small-text" min="0" step="1" name="' . esc_attr( $name . '[wpai_id]' ) . '" value="' . esc_attr( (string) (int) $row['wpai_id'] ) . '" /></td>';
		echo '<td><input type="number" class="small-text" min="0" step="1" name="' . esc_attr( $name . '[service_id]' ) . '" value="' . esc_attr( (string) (int) $row['service_id'] ) . '" /></td>';
		echo '<td><input type="number" class="small-text" min="1" step="1" name="' . esc_attr( $name . '[interval]' ) . '" value="' . esc_attr( (string) ( (int) $row['interval_seconds'] > 0 ? (int) $row['interval_seconds'] / 60 : '' ) ) . '" /></td>';
		echo '<td><input type="number" class="small-text" min="0" step="1" name="' . esc_attr( $name . '[grace]' ) . '" value="' . esc_attr( (string) ( (int) $row['grace_seconds'] > 0 ? (int) $row['grace_seconds'] / 60 : '' ) ) . '" /></td>';
		echo '<td><input type="checkbox" name="' . esc_attr( $name . '[delete]' ) . '" value="1" /></td>';
		echo '</tr>';
	}
}
