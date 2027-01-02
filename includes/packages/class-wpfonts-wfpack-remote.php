<?php
/**
 * Safe official HTTPS URL remote fetcher for wfpack/v1.2 font packages.
 *
 * Bypasses low shared-host `upload_max_filesize` limits while enforcing strict
 * HTTPS, allowlisted Windfonts/Wenfeng hosts, and SSRF private-range IP blocking.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WPFonts_Wfpack_Remote', false ) ) {

	/**
	 * Validates and downloads official .wfpack/.zip URLs to a temporary file.
	 */
	final class WPFonts_Wfpack_Remote {

		/**
		 * Official live public hosts allowed for direct server-side package fetch.
		 *
		 * @var string[]
		 */
		const ALLOWED_HOSTS = array(
			'wenfeng.org',
			'cn.windfonts.com',
			'hk.windfonts.com',
			'en.windfonts.com',
			'jp.windfonts.com',
		);

		/**
		 * Validate a candidate remote package URL (scheme, host, traversal, extension).
		 *
		 * @param string $url Candidate URL.
		 * @return array{url:string,host:string,filename:string}|\WP_Error
		 */
		public static function validate_url( $url ) {
			$raw = trim( (string) $url );
			if ( '' === $raw || strlen( $raw ) > 512 || 1 === preg_match( '/[\x00-\x20\x7F<>"\']/', $raw ) ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::REMOTE_BLOCKED );
			}
			$parts = parse_url( $raw ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- CLI test compatibility.
			if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) || empty( $parts['path'] ) ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::REMOTE_BLOCKED );
			}
			if ( 'https' !== strtolower( (string) $parts['scheme'] ) ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::REMOTE_BLOCKED );
			}
			if ( ! empty( $parts['user'] ) || ! empty( $parts['pass'] ) || ! empty( $parts['port'] ) || ! empty( $parts['fragment'] ) ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::REMOTE_BLOCKED );
			}
			$host = strtolower( (string) $parts['host'] );
			if ( ! in_array( $host, self::ALLOWED_HOSTS, true ) ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::REMOTE_BLOCKED );
			}
			$path = (string) $parts['path'];
			$low  = strtolower( $path );
			if ( false !== strpos( $path, '..' ) || false !== strpos( $path, '\\' ) || false !== strpos( $low, '%2e%2e' ) || false !== strpos( $low, '%00' ) ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::REMOTE_BLOCKED );
			}
			$filename = basename( $path );
			if ( ! preg_match( '/^[a-z0-9][a-z0-9._-]{1,96}\.(?:wfpack|zip)$/i', $filename ) ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::REMOTE_BLOCKED );
			}
			return array(
				'url'      => $raw,
				'host'     => $host,
				'filename' => $filename,
			);
		}

		/**
		 * Reject private, loopback, or reserved IP addresses to prevent SSRF.
		 *
		 * @param string $host Allowlisted domain name.
		 * @return bool True when resolved IPs are strictly public (or filter-approved in tests).
		 */
		public static function host_resolves_public( $host ) {
			if ( function_exists( 'apply_filters' ) ) {
				$override = apply_filters( 'wpfonts_wfpack_remote_dns_override', null, $host );
				if ( is_bool( $override ) ) {
					return $override;
				}
			}
			$ips = @gethostbynamel( (string) $host );
			if ( ! is_array( $ips ) || array() === $ips ) {
				return false;
			}
			foreach ( $ips as $ip ) {
				if ( false === filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
					return false;
				}
			}
			return true;
		}

		/**
		 * Download an allowlisted official package URL to a temporary file and install it.
		 *
		 * @param string $url Official HTTPS `.wfpack` or `.zip` URL.
		 * @return array<string, mixed>|\WP_Error
		 */
		public static function download_and_install( $url ) {
			$checked = self::validate_url( $url );
			if ( is_wp_error( $checked ) ) {
				return $checked;
			}
			if ( ! self::host_resolves_public( $checked['host'] ) ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::REMOTE_BLOCKED );
			}

			$tmp = function_exists( 'wp_tempnam' )
				? wp_tempnam( $checked['filename'] )
				: tempnam( sys_get_temp_dir(), 'wfpack-' );
			if ( ! is_string( $tmp ) || '' === $tmp ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::BAD_ARCHIVE );
			}

			try {
				$fetched = self::fetch_to_file( $checked['url'], $tmp );
				if ( is_wp_error( $fetched ) ) {
					return $fetched;
				}
				return WPFonts_Packages::install_local_zip( $tmp, $checked['filename'] );
			} finally {
				if ( is_file( $tmp ) ) {
					@unlink( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
				}
			}
		}

		/**
		 * Fetch HTTPS bytes into `$dest` with strict size limit and zero blind redirects.
		 *
		 * @param string $url  Validated HTTPS URL.
		 * @param string $dest Temporary file path.
		 * @return true|\WP_Error
		 */
		private static function fetch_to_file( $url, $dest ) {
			if ( function_exists( 'apply_filters' ) ) {
				$custom = apply_filters( 'wpfonts_wfpack_remote_http_fetcher', null, $url, $dest );
				if ( true === $custom || is_wp_error( $custom ) ) {
					return $custom;
				}
			}
			if ( ! function_exists( 'wp_remote_get' ) ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::REMOTE_BLOCKED );
			}
			// wenpai-lint-disable-next-line no-sync-http-on-render -- triggered only by POST admin action or WP-CLI install, never on GET render.
			$response = wp_remote_get(
				$url,
				array(
					'timeout'             => 60,
					'redirection'         => 0,
					'limit_response_size' => WPFonts_Wfpack_Verifier::MAX_ARCHIVE_BYTES + 1,
					'stream'              => true,
					'filename'            => $dest,
					'headers'             => array(
						'Accept' => 'application/vnd.windfonts.pack+zip, application/zip',
					),
				)
			);
			if ( is_wp_error( $response ) ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::BAD_ARCHIVE );
			}
			$code = (int) wp_remote_retrieve_response_code( $response );
			if ( $code < 200 || $code >= 300 ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::BAD_ARCHIVE );
			}
			$size = is_file( $dest ) ? filesize( $dest ) : 0;
			if ( false === $size || $size < 1 ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::BAD_ARCHIVE );
			}
			if ( $size > WPFonts_Wfpack_Verifier::MAX_ARCHIVE_BYTES ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::TOO_LARGE );
			}
			return true;
		}
	}
}
