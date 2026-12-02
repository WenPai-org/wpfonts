<?php
/**
 * WPFonts Updater HTTP client, transient cache helpers, and markdown renderer.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Updater_Http_Markdown_Trait {

	/**
	 * Resolve the API base URL, allowing override via `wpfonts_updater_api_url`.
	 *
	 * @return string
	 */
	private function get_api_url() {
		$url = self::API_URL;
		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'wpfonts_updater_api_url', $url, $this->slug );
			if ( is_string( $filtered ) && '' !== trim( $filtered ) ) {
				$url = trim( $filtered );
			}
		}

		return rtrim( $url, '/' );
	}

	/**
	 * Check whether external HTTP requests to the target URL are blocked.
	 *
	 * Mirrors WordPress `WP_HTTP_BLOCK_EXTERNAL` / `WP_ACCESSIBLE_HOSTS` rules.
	 *
	 * @param string $url Request URL.
	 * @return bool True when blocked.
	 */
	private function is_external_http_blocked( $url ) {
		if ( ! defined( 'WP_HTTP_BLOCK_EXTERNAL' ) || ! WP_HTTP_BLOCK_EXTERNAL ) {
			return false;
		}

		$host = function_exists( 'wp_parse_url' )
			? wp_parse_url( $url, PHP_URL_HOST )
			: parse_url( $url, PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Fallback when wp_parse_url is unavailable.

		if ( ! is_string( $host ) || '' === $host ) {
			return true;
		}

		$host = strtolower( $host );

		if ( ! defined( 'WP_ACCESSIBLE_HOSTS' ) || ! is_string( WP_ACCESSIBLE_HOSTS ) || '' === trim( WP_ACCESSIBLE_HOSTS ) ) {
			return true;
		}

		$accessible_hosts = explode( ',', WP_ACCESSIBLE_HOSTS );
		foreach ( $accessible_hosts as $pattern ) {
			$pattern = strtolower( trim( $pattern ) );
			if ( '' === $pattern ) {
				continue;
			}
			if ( $pattern === $host ) {
				return false;
			}
			if ( 0 === strpos( $pattern, '*.' ) ) {
				$suffix = substr( $pattern, 1 );
				if ( strlen( $host ) > strlen( $suffix ) && substr( $host, -strlen( $suffix ) ) === $suffix ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * Send a JSON request to the WenPai Bridge API.
	 *
	 * @param string     $endpoint Relative endpoint path without `/api/v1/` prefix.
	 * @param array|null $body     Optional POST JSON payload; null uses GET.
	 * @return array|WP_Error Decoded JSON array or WP_Error.
	 */
	private function api_request( $endpoint, $body = null ) {
		$url = $this->get_api_url() . '/' . ltrim( (string) $endpoint, '/' );

		if ( $this->is_external_http_blocked( $url ) ) {
			return new WP_Error(
				'wpfonts_updater_blocked',
				'External HTTP requests are blocked by WP_HTTP_BLOCK_EXTERNAL.'
			);
		}

		$args = array(
			'timeout' => self::HTTP_TIMEOUT,
			'headers' => array(
				'Accept' => 'application/json',
			),
		);

		if ( null !== $body ) {
			if ( ! function_exists( 'wp_remote_post' ) ) {
				return new WP_Error( 'wpfonts_updater_no_http', 'WordPress HTTP API is unavailable.' );
			}
			$encoded                         = function_exists( 'wp_json_encode' ) ? wp_json_encode( $body ) : json_encode( $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Fallback when wp_json_encode is unavailable.
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = $encoded;
			$response                        = wp_remote_post( $url, $args );
		} else {
			if ( ! function_exists( 'wp_remote_get' ) ) {
				return new WP_Error( 'wpfonts_updater_no_http', 'WordPress HTTP API is unavailable.' );
			}
			$response = wp_remote_get( $url, $args );
		}

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			return new WP_Error(
				'wpfonts_bridge_http_error',
				sprintf( 'WenPai Bridge API returned HTTP %d.', $code )
			);
		}

		$raw_body = (string) wp_remote_retrieve_body( $response );
		$data     = json_decode( $raw_body, true );
		if ( ! is_array( $data ) ) {
			return new WP_Error(
				'wpfonts_bridge_parse_error',
				'Invalid JSON response from WenPai Bridge.'
			);
		}

		return $data;
	}

	/**
	 * Read a cached value from site transients (with transient fallback).
	 *
	 * @param string $key Transient key.
	 * @return mixed
	 */
	private function get_cache( $key ) {
		if ( function_exists( 'get_site_transient' ) ) {
			return get_site_transient( $key );
		}
		if ( function_exists( 'get_transient' ) ) {
			return get_transient( $key );
		}
		return false;
	}

	/**
	 * Store a cached value in site transients (with transient fallback).
	 *
	 * @param string $key   Transient key.
	 * @param mixed  $value Value to store.
	 * @param int    $ttl   Expiration in seconds.
	 * @return void
	 */
	private function set_cache( $key, $value, $ttl ) {
		if ( function_exists( 'set_site_transient' ) ) {
			set_site_transient( $key, $value, (int) $ttl );
			return;
		}
		if ( function_exists( 'set_transient' ) ) {
			set_transient( $key, $value, (int) $ttl );
		}
	}

	/**
	 * Delete a cached value from site transients (with transient fallback).
	 *
	 * @param string $key Transient key.
	 * @return void
	 */
	private function delete_cache( $key ) {
		if ( function_exists( 'delete_site_transient' ) ) {
			delete_site_transient( $key );
			return;
		}
		if ( function_exists( 'delete_transient' ) ) {
			delete_transient( $key );
		}
	}

	/**
	 * Sanitize an HTTP(S) URL string or return empty string.
	 *
	 * @param mixed $raw Candidate URL.
	 * @return string
	 */
	private static function sanitize_http_url( $raw ) {
		if ( ! is_string( $raw ) ) {
			return '';
		}
		$url = trim( $raw );
		if ( '' === $url || ! preg_match( '#^https?://#i', $url ) ) {
			return '';
		}
		if ( function_exists( 'esc_url_raw' ) ) {
			$url = esc_url_raw( $url, array( 'http', 'https' ) );
		}
		return is_string( $url ) ? $url : '';
	}

	/**
	 * Convert simple Markdown sections from the bridge API into safe HTML.
	 *
	 * Supports headings (h2-h4), unordered lists, bold, italic, inline code,
	 * and HTTP(S) links. Existing HTML is sanitized with `wp_kses_post` when available.
	 *
	 * @param string $text Raw section text.
	 * @return string
	 */
	private function markdown_to_html( $text ) {
		$text = (string) $text;
		if ( '' === trim( $text ) ) {
			return '';
		}

		if ( 0 === strpos( ltrim( $text ), '<' ) ) {
			return function_exists( 'wp_kses_post' ) ? wp_kses_post( $text ) : $text;
		}

		$text = (string) preg_replace( '/---\s*\n\s*<!--\s*feicode-ai.*$/s', '', $text );
		$text = (string) preg_replace( '/^###?\s+Checksums\s*\n+(\|.*\n)+/mi', '', $text );
		$text = (string) preg_replace( '/^##\s+\S+\s+v[\d.]+[^\n]*\n+/m', '', $text );
		$text = (string) preg_replace( '/^###?\s+What\'s Changed\s*\n+/mi', '', $text );

		$lines = explode( "\n", str_replace( array( "\r\n", "\r" ), "\n", $text ) );
		$html  = '';
		$in_ul = false;

		foreach ( $lines as $line ) {
			$trimmed = trim( $line );

			if ( '' === $trimmed ) {
				if ( $in_ul ) {
					$html .= "</ul>\n";
					$in_ul = false;
				}
				continue;
			}

			if ( preg_match( '/^(#{2,4})\s+(.+)$/', $trimmed, $m ) ) {
				if ( $in_ul ) {
					$html .= "</ul>\n";
					$in_ul = false;
				}
				$level = strlen( $m[1] );
				$html .= sprintf( "<h%d>%s</h%d>\n", $level, $this->escape_html( $m[2] ), $level );
				continue;
			}

			if ( preg_match( '/^[-*]\s+(.+)$/', $trimmed, $m ) ) {
				if ( ! $in_ul ) {
					$html .= "<ul>\n";
					$in_ul = true;
				}
				$html .= '<li>' . $this->inline_markdown( $m[1] ) . "</li>\n";
				continue;
			}

			if ( $in_ul ) {
				$html .= "</ul>\n";
				$in_ul = false;
			}
			$html .= '<p>' . $this->inline_markdown( $trimmed ) . "</p>\n";
		}

		if ( $in_ul ) {
			$html .= "</ul>\n";
		}

		return $html;
	}

	/**
	 * Format inline Markdown spans safely.
	 *
	 * @param string $text Single line of Markdown.
	 * @return string
	 */
	private function inline_markdown( $text ) {
		$escaped = $this->escape_html( $text );
		$escaped = (string) preg_replace( '/\*\*(.+?)\*\*/', '<strong>$1</strong>', $escaped );
		$escaped = (string) preg_replace( '/\*(.+?)\*/', '<em>$1</em>', $escaped );
		$escaped = (string) preg_replace( '/`(.+?)`/', '<code>$1</code>', $escaped );
		$escaped = (string) preg_replace_callback(
			'/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/',
			array( $this, 'format_markdown_link' ),
			$escaped
		);

		return $escaped;
	}

	/**
	 * Format a matched HTTP(S) Markdown link.
	 *
	 * @param array $matches Regex match array.
	 * @return string
	 */
	private function format_markdown_link( $matches ) {
		$href = self::sanitize_http_url( html_entity_decode( $matches[2], ENT_QUOTES, 'UTF-8' ) );
		if ( '' === $href ) {
			return $matches[1];
		}
		return '<a href="' . $this->escape_html( $href ) . '">' . $matches[1] . '</a>';
	}

	/**
	 * Escape HTML text without requiring WordPress to be bootstrapped.
	 *
	 * @param string $text Raw text.
	 * @return string
	 */
	private function escape_html( $text ) {
		if ( function_exists( 'esc_html' ) ) {
			return esc_html( $text );
		}
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}
