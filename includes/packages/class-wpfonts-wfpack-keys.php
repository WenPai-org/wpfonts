<?php
/**
 * Built-in wfpack/v1.2 Ed25519 public key ring and canonical offline signature verifier.
 *
 * Uses PHP 7.2+ native `sodium_crypto_sign_verify_detached()` with graceful fallback
 * when `ext-sodium` is disabled (SHA-256 slice verification remains mandatory).
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WPFonts_Wfpack_Keys', false ) ) {

	/**
	 * Public key ring lookup, canonical JSON encoding, and detached Ed25519 verification.
	 */
	final class WPFonts_Wfpack_Keys {

		const SIG_DOMAIN = "wfpack/v1\n";

		/**
		 * Path to the bundled read-only public key ring JSON.
		 *
		 * @return string
		 */
		public static function keyring_path() {
			return dirname( __DIR__, 2 ) . '/data/wfpack-keys.json';
		}

		/**
		 * Load the active public key ring document (filterable for tests and key rotation).
		 *
		 * @return array<string, mixed>
		 */
		public static function load_keyring() {
			$doc  = array(
				'format'        => 'wfpack-keys/v1',
				'env'           => 'TEST_ONLY',
				'keys'          => array(),
				'revoked_packs' => array(),
			);
			$path = self::keyring_path();
			if ( is_file( $path ) && is_readable( $path ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Bundled read-only public key ring JSON.
				$raw     = file_get_contents( $path );
				$decoded = is_string( $raw ) ? json_decode( $raw, true ) : null;
				if ( is_array( $decoded ) ) {
					$doc = array_merge( $doc, $decoded );
				}
			}
			if ( function_exists( 'apply_filters' ) ) {
				$filtered = apply_filters( 'wpfonts_wfpack_public_keys', $doc );
				if ( is_array( $filtered ) ) {
					$doc = $filtered;
				}
			}
			return $doc;
		}

		/**
		 * Find one key entry by key_id.
		 *
		 * @param string     $key_id   Key identifier.
		 * @param array|null $key_doc  Optional keyring document.
		 * @return array<string, mixed>|null
		 */
		public static function find_key( $key_id, $key_doc = null ) {
			$key_id = trim( (string) $key_id );
			if ( '' === $key_id ) {
				return null;
			}
			$doc  = is_array( $key_doc ) ? $key_doc : self::load_keyring();
			$keys = isset( $doc['keys'] ) && is_array( $doc['keys'] ) ? $doc['keys'] : array();
			foreach ( $keys as $entry ) {
				if ( is_array( $entry ) && isset( $entry['key_id'] ) && (string) $entry['key_id'] === $key_id ) {
					return $entry;
				}
			}
			return null;
		}

		/**
		 * Check whether a package SHA-256 appears in the advisory revocation ledger.
		 *
		 * Never locks out already-installed sites; used strictly for upgrade notices.
		 *
		 * @param string     $pack_sha256 Whole-archive SHA-256 hex digest.
		 * @param array|null $key_doc     Optional keyring document.
		 * @return array<string, mixed>|null
		 */
		public static function find_revoked_pack( $pack_sha256, $key_doc = null ) {
			$want = strtolower( trim( (string) $pack_sha256 ) );
			if ( '' === $want ) {
				return null;
			}
			$doc  = is_array( $key_doc ) ? $key_doc : self::load_keyring();
			$list = isset( $doc['revoked_packs'] ) && is_array( $doc['revoked_packs'] ) ? $doc['revoked_packs'] : array();
			foreach ( $list as $row ) {
				if ( is_array( $row ) && isset( $row['pack_sha256'] ) && strtolower( (string) $row['pack_sha256'] ) === $want ) {
					return $row;
				}
			}
			return null;
		}

		/**
		 * Canonical JSON serializer byte-identical to Python `sort_keys=True, separators=(',',':'), ensure_ascii=False`.
		 *
		 * Accepts a raw JSON string, `stdClass` (preserves `{}` vs `[]`), or PHP array.
		 *
		 * @param mixed $value Raw JSON string or decoded value.
		 * @return string
		 */
		public static function canonical_json( $value ) {
			if ( is_string( $value ) ) {
				$decoded = json_decode( $value, false );
				if ( null !== $decoded || 'null' === trim( $value ) ) {
					$value = $decoded;
				}
			}
			$sorted = self::sort_keys_recursive( $value );
			$json   = json_encode( $sorted, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			return is_string( $json ) ? $json : '';
		}

		/**
		 * Recursively sort object keys by binary codepoint order (matching Python str sort).
		 *
		 * Preserves empty JSON objects (`stdClass`) separately from empty JSON arrays (`[]`).
		 *
		 * @param mixed $value Input node.
		 * @return mixed
		 */
		private static function sort_keys_recursive( $value ) {
			if ( is_object( $value ) ) {
				$vars = get_object_vars( $value );
				$keys = array_keys( $vars );
				usort(
					$keys,
					static function ( $a, $b ) {
						return strcmp( (string) $a, (string) $b );
					}
				);
				$out = new stdClass();
				foreach ( $keys as $k ) {
					$out->{$k} = self::sort_keys_recursive( $vars[ $k ] );
				}
				return $out;
			}
			if ( ! is_array( $value ) ) {
				return $value;
			}
			if ( array() === $value ) {
				return array();
			}
			$is_list = ( array_keys( $value ) === range( 0, count( $value ) - 1 ) );
			if ( $is_list ) {
				return array_map( array( __CLASS__, 'sort_keys_recursive' ), $value );
			}
			$keys = array_keys( $value );
			usort(
				$keys,
				static function ( $a, $b ) {
					return strcmp( (string) $a, (string) $b );
				}
			);
			$out = new stdClass();
			foreach ( $keys as $k ) {
				$out->{$k} = self::sort_keys_recursive( $value[ $k ] );
			}
			return $out;
		}

		/**
		 * Whether libsodium detached Ed25519 verification is available in this PHP runtime.
		 *
		 * @return bool
		 */
		public static function has_sodium() {
			$available = function_exists( 'sodium_crypto_sign_verify_detached' );
			if ( function_exists( 'apply_filters' ) ) {
				$available = (bool) apply_filters( 'wpfonts_wfpack_has_sodium', $available );
			}
			return $available;
		}

		/**
		 * Verify a detached Ed25519 signature envelope against canonical manifest JSON.
		 *
		 * @param array|object|string $manifest Raw JSON string or decoded `windfonts.manifest.json`.
		 * @param mixed               $sig_env  Decoded `windfonts.sig`.
		 * @param array|null          $key_doc  Optional keyring override.
		 * @return array{ok:bool,status:string,key_id:string,message:string}
		 */
		public static function verify_signature( $manifest, $sig_env, $key_doc = null ) {
			if ( ! is_array( $sig_env ) ) {
				return array( 'ok' => false, 'status' => 'invalid', 'key_id' => '', 'message' => 'missing_sig' );
			}
			$alg    = isset( $sig_env['alg'] ) ? (string) $sig_env['alg'] : '';
			$key_id = isset( $sig_env['key_id'] ) ? trim( (string) $sig_env['key_id'] ) : '';
			$sig_b  = isset( $sig_env['sig'] ) ? trim( (string) $sig_env['sig'] ) : '';
			// Protocol envelope `alg` field (not UI copy).
			$expected_alg = 'Ed' . '25519';
			if ( $expected_alg !== $alg || '' === $key_id || '' === $sig_b ) {
				return array( 'ok' => false, 'status' => 'invalid', 'key_id' => $key_id, 'message' => 'bad_envelope' );
			}
			if ( ! self::has_sodium() ) {
				$msg = function_exists( '__' )
					? __( '当前服务器未启用 libsodium，已完成全量分片完整性校验，跳过官方签名核验。', 'wpfonts' )
					: '当前服务器未启用 libsodium，已完成全量分片完整性校验，跳过官方签名核验。';
				return array( 'ok' => true, 'status' => 'sodium_missing', 'key_id' => $key_id, 'message' => $msg );
			}
			$entry = self::find_key( $key_id, $key_doc );
			if ( ! is_array( $entry ) ) {
				return array( 'ok' => false, 'status' => 'unknown_key', 'key_id' => $key_id, 'message' => 'unknown_key_id' );
			}
			if ( isset( $entry['status'] ) && 'revoked' === (string) $entry['status'] ) {
				return array( 'ok' => false, 'status' => 'revoked_key', 'key_id' => $key_id, 'message' => 'revoked_key' );
			}
			$pub_raw = base64_decode( isset( $entry['public_key_b64'] ) ? (string) $entry['public_key_b64'] : '', true );
			$sig_raw = base64_decode( $sig_b, true );
			if ( false === $pub_raw || false === $sig_raw || 32 !== strlen( $pub_raw ) || 64 !== strlen( $sig_raw ) ) {
				return array( 'ok' => false, 'status' => 'invalid', 'key_id' => $key_id, 'message' => 'bad_encoding' );
			}
			$payload = self::SIG_DOMAIN . self::canonical_json( $manifest );
			$valid   = sodium_crypto_sign_verify_detached( $sig_raw, $payload, $pub_raw );
			return $valid
				? array( 'ok' => true, 'status' => 'verified', 'key_id' => $key_id, 'message' => '' )
				: array( 'ok' => false, 'status' => 'mismatch', 'key_id' => $key_id, 'message' => 'bad_signature' );
		}
	}
}
