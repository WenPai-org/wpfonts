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

			// 1-RTT 64 KiB Range pre-flight for .wfpack: authenticate Ed25519 signature BEFORE downloading megabytes of slices.
			if ( '.wfpack' === strtolower( substr( $checked['filename'], -7 ) ) ) {
				$preflight = self::preflight_range( $checked['url'] );
				if ( is_wp_error( $preflight ) ) {
					return $preflight;
				}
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
		 * 1-RTT 64 KiB HTTP Range remote pre-flight check (`Range: bytes=-65536`).
		 *
		 * Returns true when verified (or when upstream does not support 206 Range so full download proceeds),
		 * and returns WP_Error immediately when a 206 tail carries a tampered/invalid/revoked signature or unsupported format.
		 *
		 * @param string     $url     Validated official HTTPS `.wfpack` URL.
		 * @param array|null $key_doc Optional keyring override.
		 * @return true|array<string, mixed>|\WP_Error
		 */
		public static function preflight_range( $url, $key_doc = null ) {
			$range_res = null;
			if ( function_exists( 'apply_filters' ) ) {
				$range_res = apply_filters( 'wpfonts_wfpack_remote_range_fetcher', null, $url, WPFonts_Wfpack_Tail::RANGE_TAIL_BYTES );
			}
			if ( null === $range_res ) {
				if ( ! function_exists( 'wp_remote_get' ) ) {
					return true;
				}
				// wenpai-lint-disable-next-line no-sync-http-on-render -- triggered only by explicit POST admin install or WP-CLI.
				$resp = wp_remote_get(
					$url,
					array(
						'timeout'             => 15,
						'redirection'         => 0,
						'limit_response_size' => WPFonts_Wfpack_Tail::RANGE_TAIL_BYTES + 1,
						'headers'             => array(
							'Range'  => 'bytes=-' . WPFonts_Wfpack_Tail::RANGE_TAIL_BYTES,
							'Accept' => 'application/vnd.windfonts.pack+zip, application/zip',
						),
					)
				);
				if ( is_wp_error( $resp ) ) {
					return true;
				}
				$status = (int) wp_remote_retrieve_response_code( $resp );
				if ( 206 !== $status ) {
					return true;
				}
				$cr   = (string) wp_remote_retrieve_header( $resp, 'content-range' );
				$body = (string) wp_remote_retrieve_body( $resp );
				if ( ! preg_match( '#/(\d+)$#', trim( $cr ), $m ) ) {
					return true;
				}
				$range_res = array(
					'status'      => 206,
					'total_bytes' => (int) $m[1],
					'body'        => $body,
				);
			}
			if ( ! is_array( $range_res ) || 206 !== (int) ( $range_res['status'] ?? 0 ) ) {
				return true;
			}
			$total = (int) ( $range_res['total_bytes'] ?? 0 );
			$body  = (string) ( $range_res['body'] ?? '' );
			if ( $total > WPFonts_Wfpack_Verifier::MAX_ARCHIVE_BYTES ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::TOO_LARGE );
			}
			$entries = WPFonts_Wfpack_Tail::parse_tail_range_entries( $body, $total );
			if ( is_wp_error( $entries ) ) {
				return $entries;
			}
			if ( ! isset( $entries['windfonts.manifest.json'] ) || ! isset( $entries['windfonts.sig'] ) ) {
				return true; // Older non-tail-packed archive: let full streaming verifier handle it.
			}
			$manifest_raw = $entries['windfonts.manifest.json'];
			$manifest     = json_decode( $manifest_raw, true );
			if ( ! is_array( $manifest ) ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::NOT_FONT_PACK );
			}
			$fmt = isset( $manifest['format'] ) ? (string) $manifest['format'] : '';
			if ( 0 !== strpos( $fmt, 'wfpack/v1' ) ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::UNSUPPORTED_FORMAT );
			}
			if ( WPFonts_Wfpack_Checks::contains_secret_key( $manifest ) ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::SECRET_REFUSED );
			}
			if ( ! WPFonts_Wfpack_Checks::axes_are_valid( $manifest ) ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::UNSAFE_FILE );
			}
			$sig_env = json_decode( $entries['windfonts.sig'], true );
			$sig_res = WPFonts_Wfpack_Keys::verify_signature( $manifest_raw, $sig_env, $key_doc );
			if ( empty( $sig_res['ok'] ) ) {
				return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::SIG_INVALID );
			}
			return array(
				'ok'          => true,
				'total_bytes' => $total,
				'tail_bytes'  => strlen( $body ),
				'key_id'      => (string) $sig_res['key_id'],
				'manifest'    => $manifest,
			);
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
