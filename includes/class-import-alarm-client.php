<?php
/**
 * HTTP client for the Fyrline Import Watchdog service.
 *
 * Only two calls are ever made: POST /v1/heartbeat and GET /v1/status. Both
 * carry the bearer token and nothing else leaves the site.
 *
 * @package Import_Alarm
 */

defined( 'ABSPATH' ) || exit;

/**
 * Thin, testable wrapper around wp_remote_post()/wp_remote_get().
 */
final class Import_Alarm_Client {

	/** Request timeout in seconds. */
	const TIMEOUT = 10;

	/** User agent sent with every request. */
	const USER_AGENT = 'fyrline-import-watchdog/1.0 (+service)';

	/** @var string */
	private $base_url;

	/** @var string */
	private $token;

	/** @var callable */
	private $post;

	/** @var callable */
	private $get;

	/**
	 * @param string        $base_url Service base URL, e.g. https://alarm.example.com.
	 * @param string        $token    Account token.
	 * @param callable|null $post     Optional HTTP POST replacement (tests).
	 * @param callable|null $get      Optional HTTP GET replacement (tests).
	 */
	public function __construct( $base_url, $token, $post = null, $get = null ) {
		$this->base_url = untrailingslashit( (string) $base_url );
		$this->token    = (string) $token;
		$this->post     = $post ? $post : 'wp_remote_post';
		$this->get      = $get ? $get : 'wp_remote_get';
	}

	/**
	 * Whether a token is configured. Nothing is sent without one.
	 *
	 * @return bool
	 */
	public function has_token() {
		return '' !== $this->token;
	}

	/**
	 * Read the account status.
	 *
	 * @return array|WP_Error
	 */
	public function status() {
		return $this->request( 'GET', '/v1/status' );
	}

	/**
	 * Send a heartbeat.
	 *
	 * @param int      $service_id  Service schedule id (schedule "import_id").
	 * @param string   $kind        Either 'start' or 'finish'.
	 * @param int|null $count       Rows reported on a finish heartbeat.
	 * @return array|WP_Error
	 */
	public function heartbeat( $service_id, $kind, $count = null ) {
		$service_id = (int) $service_id;
		if ( $service_id <= 0 ) {
			return new WP_Error( 'import_alarm_bad_schedule', __( 'No service schedule id is configured for this import.', 'fyrline-import-watchdog' ) );
		}
		if ( 'start' !== $kind && 'finish' !== $kind ) {
			return new WP_Error( 'import_alarm_bad_kind', __( 'Heartbeat kind must be start or finish.', 'fyrline-import-watchdog' ) );
		}

		$body = array(
			'kind'      => $kind,
			'import_id' => $service_id,
			'ts'        => gmdate( 'c' ),
		);
		if ( null !== $count ) {
			$body['count'] = max( 0, (int) $count );
		}
		if ( 'finish' === $kind && ! isset( $body['count'] ) ) {
			$body['count'] = 0;
		}

		return $this->request( 'POST', '/v1/heartbeat', $body );
	}

	/**
	 * Perform one request.
	 *
	 * @param string     $method 'GET' or 'POST'.
	 * @param string     $path   Path beginning with a slash.
	 * @param array|null $body   JSON body for POST.
	 * @return array|WP_Error Decoded JSON on success.
	 */
	private function request( $method, $path, $body = null ) {
		if ( ! $this->has_token() ) {
			return new WP_Error( 'import_alarm_no_token', __( 'No Fyrline Import Watchdog token is configured.', 'fyrline-import-watchdog' ) );
		}
		if ( '' === $this->base_url || ! preg_match( '#^https?://#i', $this->base_url ) ) {
			return new WP_Error( 'import_alarm_bad_base_url', __( 'The Fyrline Import Watchdog service URL is missing or invalid.', 'fyrline-import-watchdog' ) );
		}

		$args = array(
			'method'      => $method,
			'timeout'     => self::TIMEOUT,
			'sslverify'   => true,
			'redirection' => 0,
			'user-agent'  => self::USER_AGENT,
			'headers'     => array(
				'Authorization' => 'Bearer ' . $this->token,
				'Accept'        => 'application/json',
			),
		);

		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}

		$url = $this->base_url . $path;

		if ( 'GET' === $method ) {
			$response = call_user_func( $this->get, $url, $args );
		} else {
			$response = call_user_func( $this->post, $url, $args );
		}

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$raw  = (string) wp_remote_retrieve_body( $response );

		if ( $code < 200 || $code >= 300 ) {
			$detail = '';
			$parsed = json_decode( $raw, true );
			if ( is_array( $parsed ) && isset( $parsed['detail'] ) && is_string( $parsed['detail'] ) ) {
				$detail = ' ' . substr( $parsed['detail'], 0, 200 );
			}
			return new WP_Error(
				'import_alarm_http_' . $code,
				sprintf(
					/* translators: 1: HTTP status code, 2: short server detail. */
					__( 'Fyrline Import Watchdog service returned HTTP %1$d.%2$s', 'fyrline-import-watchdog' ),
					$code,
					$detail
				)
			);
		}

		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'import_alarm_bad_response', __( 'Fyrline Import Watchdog service returned a response that is not JSON.', 'fyrline-import-watchdog' ) );
		}

		return $data;
	}
}
