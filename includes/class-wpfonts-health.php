<?php
/**
 * Server-side Windfonts API key check and locale coverage health advice.
 *
 * The key is sent only as a request header to the fixed status URL.
 * It is not written into the URL, the response we store, or the HTML.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Interprets GET /api/key/status and locale font compatibility.
 */
class WPFonts_Health {

	/**
	 * Map an HTTP result to valid, invalid, or unreachable.
	 *
	 * @param int    $code HTTP status. 0 when there was no response.
	 * @param string $body Response body. May be empty or not JSON.
	 * @return string valid|invalid|unreachable
	 */
	public static function interpret( $code, $body ) {
		$code  = (int) $code;
		$error = '';
		if ( is_string( $body ) && '' !== $body ) {
			$json = json_decode( $body, true );
			if ( is_array( $json ) && isset( $json['errorCode'] ) ) {
				$error = (string) $json['errorCode'];
			}
		}

		if ( in_array( $error, array( 'invalid_api_key', 'invalid_api_key_format' ), true ) ) {
			return 'invalid';
		}
		if ( 'missing_api_key' === $error ) {
			return 'unreachable';
		}
		if ( $code >= 200 && $code < 300 ) {
			return 'valid';
		}
		if ( 401 === $code || 403 === $code ) {
			return 'invalid';
		}
		return 'unreachable';
	}

	/**
	 * Ask Windfonts whether this key is accepted.
	 *
	 * @param string $key API key. Not logged.
	 * @return string valid|invalid|unreachable
	 */
	public static function query( $key ) {
		$key = (string) $key;
		if ( '' === $key || ! function_exists( 'wp_remote_get' ) ) {
			return 'unreachable';
		}
		if ( class_exists( 'WPFonts_Ecosystem', false ) && ! WPFonts_Ecosystem::is_service_enabled( 'windfonts_cloud' ) ) {
			return 'unreachable';
		}

		// wenpai-lint-disable-next-line no-sync-http-on-render -- triggered only by admin_post_wpfonts_recheck or POST save.
		$response = wp_remote_get(
			WPFonts_Link::KEY_STATUS_URL,
			array(
				'timeout'             => 8,
				'redirection'         => 0,
				'limit_response_size' => 8192,
				'headers'             => array(
					'Accept'    => 'application/json',
					'X-API-Key' => $key,
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return 'unreachable';
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );
		return self::interpret( $code, $body );
	}

	/**
	 * Read-only locale font recommendation and missing-glyph check.
	 *
	 * @param array|null $settings Public settings row.
	 * @param string     $locale   Optional locale override.
	 * @return array{status:string,locale:string,recommended:string,label:string,message:string}
	 */
	public static function locale_check( $settings = null, $locale = '' ) {
		if ( class_exists( 'WPFonts_CJK', false ) && method_exists( 'WPFonts_CJK', 'locale_health_hint' ) ) {
			return WPFonts_CJK::locale_health_hint( $settings, $locale );
		}
		return array(
			'status'      => 'ok',
			'locale'      => (string) $locale,
			'recommended' => 'wenfeng-syhtcjk',
			'label'       => '思源黑体 CJK',
			'message'     => '',
		);
	}
}
