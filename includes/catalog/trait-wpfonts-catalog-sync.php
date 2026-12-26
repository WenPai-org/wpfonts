<?php
/**
 * WPFonts Catalog remote fetching (slim catalog + ETag 304 + paginated fallback).
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Catalog_Sync_Trait {

	/**
	 * Whether an interval is about thirty days.
	 *
	 * @param int $interval Seconds.
	 * @return bool
	 */
	private static function interval_is_monthly( $interval ) {
		$interval = (int) $interval;
		$min      = 28 * 86400;
		$max      = 32 * 86400;
		return $interval >= $min && $interval <= $max;
	}

	/**
	 * Fetch the single-file slim catalog first, falling back to paginated /v1/fonts only on miss.
	 *
	 * @param array{updated_at:int,fonts:array<int,array{name:string,fontFamily:string}>}|null $existing Existing local snapshot, if any.
	 * @return array{ok:bool,fonts:array<int,array{name:string,fontFamily:string}>,page:int,pageTotal:int,total:int,code:int,cached:bool,cooling:bool,stale:bool,updated_at:int,etag?:string,source?:string,not_modified?:bool}
	 */
	private static function fetch_all( $existing = null ) {
		$slim_url = self::slim_url();
		if ( '' !== $slim_url ) {
			$slim = self::fetch_slim( $slim_url, is_array( $existing ) ? $existing : null );
			if ( ! empty( $slim['ok'] ) ) {
				return $slim;
			}
		}
		return self::fetch_paginated();
	}

	/**
	 * Fetch the single-file slim JSON catalog with gzip and optional If-None-Match ETag.
	 *
	 * @param string                                                                           $url      HTTPS slim catalog URL.
	 * @param array{updated_at:int,fonts:array<int,array{name:string,fontFamily:string}>}|null $existing Existing local snapshot.
	 * @return array{ok:bool,fonts:array<int,array{name:string,fontFamily:string}>,page:int,pageTotal:int,total:int,code:int,cached:bool,cooling:bool,stale:bool,updated_at:int,etag?:string,source?:string,not_modified?:bool}
	 */
	private static function fetch_slim( $url, ?array $existing = null ) {
		if ( ! function_exists( 'wp_remote_get' ) ) {
			return self::failed( 1, 0 );
		}
		if ( class_exists( 'WPFonts_Ecosystem', false ) && ! WPFonts_Ecosystem::is_service_enabled( 'windfonts_cloud' ) ) {
			return self::failed( 1, 0 );
		}

		$headers = array(
			'Accept'          => 'application/json',
			'Accept-Encoding' => 'gzip',
		);

		$etag = self::stored_etag();
		if ( '' !== $etag && null !== $existing && ! empty( $existing['fonts'] ) ) {
			$headers['If-None-Match'] = $etag;
		}

		// wenpai-lint-disable-next-line no-sync-http-on-render -- triggered only via AJAX refresh or WP-Cron, never on GET render.
		$response = wp_remote_get(
			$url,
			array(
				'timeout'             => self::TIMEOUT,
				'redirection'         => 0,
				'decompress'          => true,
				'limit_response_size' => self::SLIM_MAX_BYTES,
				'headers'             => $headers,
			)
		);

		if ( is_wp_error( $response ) ) {
			return self::failed( 1, 0 );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 304 === $code && null !== $existing && ! empty( $existing['fonts'] ) ) {
			return array(
				'ok'           => true,
				'not_modified' => true,
				'fonts'        => $existing['fonts'],
				'page'         => 1,
				'pageTotal'    => 1,
				'total'        => count( $existing['fonts'] ),
				'code'         => 304,
				'cached'       => true,
				'cooling'      => false,
				'stale'        => false,
				'updated_at'   => $existing['updated_at'],
				'etag'         => $etag,
				'source'       => 'slim',
			);
		}

		if ( $code < 200 || $code >= 300 ) {
			return self::failed( 1, $code );
		}

		$raw    = self::decode_http_body( (string) wp_remote_retrieve_body( $response ) );
		$parsed = self::parse_slim_body( $raw );
		if ( empty( $parsed['ok'] ) || array() === $parsed['fonts'] ) {
			$failed         = self::failed( 1, $code );
			$failed['code'] = $code;
			return $failed;
		}

		$parsed['etag']   = self::clean_etag( self::response_header( $response, 'etag' ) );
		$parsed['source'] = 'slim';
		return $parsed;
	}

	/**
	 * Pull every page from the paginated API fallback. One failed page discards the partial list.
	 *
	 * @return array{ok:bool,fonts:array<int,array{name:string,fontFamily:string}>,page:int,pageTotal:int,total:int,code:int,cached:bool,cooling:bool,stale:bool,updated_at:int,source?:string}
	 */
	private static function fetch_paginated() {
		$page       = 1;
		$page_total = 1;
		$fonts      = array();
		$seen       = array();
		$key        = '';

		do {
			$result = self::fetch_page( $page, $key );
			if ( ! empty( $result['authed'] ) ) {
				$key = self::api_key();
			}
			if ( empty( $result['ok'] ) ) {
				$result['fonts'] = array();
				return $result;
			}
			foreach ( $result['fonts'] as $row ) {
				if ( isset( $seen[ $row['fontFamily'] ] ) ) {
					continue;
				}
				$seen[ $row['fontFamily'] ] = true;
				$fonts[]                    = $row;
			}
			$page_total = isset( $result['pageTotal'] ) ? (int) $result['pageTotal'] : 0;
			if ( $page_total < 1 ) {
				break;
			}
			if ( $page >= self::MAX_PAGES && $page < $page_total ) {
				return self::failed( $page, 0 );
			}
			++$page;
		} while ( $page <= $page_total );

		if ( array() === $fonts ) {
			return self::failed( 1, 200 );
		}

		return array(
			'ok'         => true,
			'fonts'      => $fonts,
			'page'       => 1,
			'pageTotal'  => 1,
			'total'      => count( $fonts ),
			'code'       => 200,
			'cached'     => false,
			'cooling'    => false,
			'stale'      => false,
			'updated_at' => 0,
			'source'     => 'paginated',
		);
	}

	/**
	 * One page. An empty key tries anonymous first, then the saved key on 401.
	 *
	 * @param int    $page Page number.
	 * @param string $key  API key, or empty to try anonymous first.
	 * @return array{ok:bool,fonts:array<int,array{name:string,fontFamily:string}>,page:int,pageTotal:int,total:int,code:int,cached:bool,cooling:bool,stale:bool,updated_at:int,authed?:bool}
	 */
	private static function fetch_page( $page, $key ) {
		if ( '' !== $key ) {
			$result           = self::remote( $page, $key );
			$result['authed'] = true;
			return $result;
		}
		$first           = self::remote( $page, '' );
		$first['authed'] = false;
		if ( ! empty( $first['ok'] ) || 401 !== (int) $first['code'] ) {
			return $first;
		}
		$saved = self::api_key();
		if ( '' === $saved ) {
			return $first;
		}
		$second           = self::remote( $page, $saved );
		$second['authed'] = ! empty( $second['ok'] );
		return $second;
	}

	/**
	 * One HTTP GET to the paginated API. Requests published fonts with gzip compression.
	 *
	 * @param int    $page Page number.
	 * @param string $key  API key, or empty for an anonymous read.
	 * @return array{ok:bool,fonts:array<int,array{name:string,fontFamily:string}>,page:int,pageTotal:int,total:int,code:int,cached:bool,cooling:bool,stale:bool,updated_at:int}
	 */
	private static function remote( $page, $key ) {
		if ( ! function_exists( 'wp_remote_get' ) ) {
			return self::failed( $page, 0 );
		}
		if ( class_exists( 'WPFonts_Ecosystem', false ) && ! WPFonts_Ecosystem::is_service_enabled( 'windfonts_cloud' ) ) {
			return self::failed( $page, 0 );
		}
		$url     = add_query_arg(
			array(
				'page'   => $page,
				'status' => self::FONTS_STATUS,
			),
			self::FONTS_URL
		);
		$headers = array(
			'Accept'          => 'application/json',
			'Accept-Encoding' => 'gzip',
		);
		if ( '' !== $key ) {
			$headers['X-API-Key'] = $key;
		}
		// wenpai-lint-disable-next-line no-sync-http-on-render -- triggered only via AJAX refresh or WP-Cron, never on GET render.
		$response = wp_remote_get(
			$url,
			array(
				'timeout'             => self::TIMEOUT,
				'redirection'         => 0,
				'decompress'          => true,
				'limit_response_size' => 2097152,
				'headers'             => $headers,
			)
		);
		if ( is_wp_error( $response ) ) {
			return self::failed( $page, 0 );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			return self::failed( $page, $code );
		}
		$body   = self::decode_http_body( (string) wp_remote_retrieve_body( $response ) );
		$parsed = self::parse_body( $body );
		if ( empty( $parsed['ok'] ) ) {
			$parsed['page'] = self::page_number( $page );
			$parsed['code'] = $code;
		}
		return $parsed;
	}

	/**
	 * Ensure gzip-encoded HTTP payloads are decoded even if a custom transport skipped decompression.
	 *
	 * @param string $body Raw body from wp_remote_retrieve_body().
	 * @return string
	 */
	private static function decode_http_body( $body ) {
		if ( ! is_string( $body ) || strlen( $body ) < 2 ) {
			return '';
		}
		if ( "\x1f\x8b" === substr( $body, 0, 2 ) && function_exists( 'gzdecode' ) ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Guard corrupted gzip streams cleanly.
			$decoded = @gzdecode( $body );
			return is_string( $decoded ) ? $decoded : '';
		}
		return $body;
	}

	/**
	 * Read a single HTTP response header case-insensitively.
	 *
	 * @param mixed  $response Response from wp_remote_get().
	 * @param string $name     Lowercase header name.
	 * @return string
	 */
	private static function response_header( $response, $name ) {
		if ( function_exists( 'wp_remote_retrieve_header' ) ) {
			$val = wp_remote_retrieve_header( $response, $name );
			if ( is_string( $val ) && '' !== $val ) {
				return $val;
			}
		}
		if ( is_array( $response ) && isset( $response['headers'] ) ) {
			$headers = $response['headers'];
			if ( is_object( $headers ) && method_exists( $headers, 'getAll' ) ) {
				$headers = $headers->getAll();
			}
			if ( is_array( $headers ) ) {
				foreach ( $headers as $key => $val ) {
					if ( strtolower( (string) $key ) === strtolower( $name ) && is_scalar( $val ) ) {
						return (string) $val;
					}
				}
			}
		}
		return '';
	}

	/**
	 * Saved API key, or empty. Not written into the snapshot or the URL.
	 *
	 * @return string
	 */
	private static function api_key() {
		if ( ! class_exists( 'WPFonts_Settings', false ) ) {
			return '';
		}
		$key = WPFonts_Settings::api_key();
		return is_string( $key ) ? $key : '';
	}

	/**
	 * Keep the previous snapshot after a failed pull.
	 *
	 * @param array      $failed   Failed pull.
	 * @param array|null $existing Preloaded snapshot when already read.
	 * @return array{ok:bool,fonts:array<int,array{name:string,fontFamily:string}>,page:int,pageTotal:int,total:int,code:int,cached:bool,cooling:bool,stale:bool,updated_at:int}
	 */
	private static function keep_or_fail( array $failed, ?array $existing = null ) {
		if ( null === $existing ) {
			$existing = self::load_snapshot();
		}
		if ( null === $existing ) {
			$failed['fonts'] = array();
			return self::normalize( $failed );
		}
		return self::payload_from_snapshot(
			$existing,
			array(
				'cached' => true,
				'stale'  => true,
				'code'   => isset( $failed['code'] ) ? (int) $failed['code'] : 0,
			)
		);
	}

	/**
	 * Cooldown or coalesced in-flight response. No directory request.
	 *
	 * @return array{ok:bool,fonts:array<int,array{name:string,fontFamily:string}>,page:int,pageTotal:int,total:int,code:int,cached:bool,cooling:bool,stale:bool,updated_at:int}
	 */
	private static function cooled() {
		$existing = self::load_snapshot();
		if ( null === $existing ) {
			$failed            = self::failed();
			$failed['cooling'] = true;
			return $failed;
		}
		return self::payload_from_snapshot(
			$existing,
			array(
				'cached'  => true,
				'cooling' => true,
			)
		);
	}
}
