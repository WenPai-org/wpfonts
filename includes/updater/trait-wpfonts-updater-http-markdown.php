<?php
/**
 * WPFonts Updater PluginCore client factory, API URL filter bridge,
 * `WP_HTTP_BLOCK_EXTERNAL` guard, transient helpers, and `wp_kses_post` sanitization.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Updater_Http_Markdown_Trait {

	/**
	 * Ensure WenPai Plugin Core updater classes are loaded.
	 *
	 * @return bool True when `UpdaterClient` is available.
	 */
	private function ensure_core_loaded() {
		if ( class_exists( 'WenPai\\PluginCore\\Updater\\UpdaterClient', false ) ) {
			return true;
		}
		if ( ! function_exists( 'wenpai_plugin_core_boot' ) ) {
			$core_loader = dirname( dirname( __DIR__ ) ) . '/lib/wenpai-admin-ui/core/load.php';
			if ( is_readable( $core_loader ) ) {
				require_once $core_loader;
			}
		}
		if ( function_exists( 'wenpai_plugin_core_boot' ) ) {
			wenpai_plugin_core_boot();
		}
		return class_exists( 'WenPai\\PluginCore\\Updater\\UpdaterClient', false );
	}

	/**
	 * Instantiate the delegated WenPai Plugin Core `UpdaterClient`.
	 *
	 * @param array<string, mixed> $options Optional overrides (e.g. transport, public_keys, plugins_root).
	 * @return \WenPai\PluginCore\Updater\UpdaterClient|null
	 */
	private function create_core_client( array $options = array() ) {
		if ( ! $this->ensure_core_loaded() ) {
			return null;
		}

		$plugins_root = '';
		if ( isset( $options['plugins_root'] ) && is_string( $options['plugins_root'] ) ) {
			$plugins_root = $options['plugins_root'];
		} else {
			$wp_dir = defined( 'WP_PLUGIN_DIR' ) ? rtrim( (string) WP_PLUGIN_DIR, '/\\' ) : '';
			if ( '' === $wp_dir || ! is_readable( $wp_dir . '/' . $this->plugin_file ) ) {
				$parent = dirname( dirname( dirname( __DIR__ ) ) );
				if ( is_readable( $parent . '/' . $this->plugin_file ) ) {
					$plugins_root = $parent;
				}
			}
		}

		$core_options = array_merge(
			array(
				'slug'               => $this->slug,
				'home_url'           => self::PLUGIN_HOME_URL,
				'api_url'            => self::API_URL,
				'override_filter'    => 'wpfonts_updater_override',
				'timeout'            => self::HTTP_TIMEOUT,
				'negative_cache_ttl' => self::FAILURE_CACHE_TTL,
				'plugins_root'       => $plugins_root,
			),
			$options
		);

		if (
			! isset( $core_options['http_client'] )
			&& ! isset( $core_options['transport'] )
			&& ! function_exists( 'wp_remote_request' )
			&& ( function_exists( 'wp_remote_post' ) || function_exists( 'wp_remote_get' ) )
		) {
			$this->uses_stub_transport = true;
			$core_options['transport'] = array( $this, 'dispatch_stub_transport' );
			if ( function_exists( 'add_filter' ) ) {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- PluginCore offline DNS test hook (used only when wp_remote_request is absent).
				add_filter( 'wenpai_core_pre_resolve_host', array( $this, 'resolve_stub_test_host' ), 10, 2 );
			}
		}

		return new \WenPai\PluginCore\Updater\UpdaterClient(
			$this->plugin_file,
			$this->version,
			$core_options
		);
	}

	/**
	 * Minimal CLI stub transport adapter used only when `wp_remote_request` is absent.
	 *
	 * @param string               $url  Request URL.
	 * @param array<string, mixed> $args Request args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function dispatch_stub_transport( $url, array $args ) {
		$method = isset( $args['method'] ) ? strtoupper( (string) $args['method'] ) : 'GET';
		if ( 'POST' === $method && function_exists( 'wp_remote_post' ) ) {
			return wp_remote_post( $url, $args );
		}
		if ( function_exists( 'wp_remote_get' ) ) {
			return wp_remote_get( $url, $args );
		}
		return new \WP_Error( 'wpfonts_updater_no_http', 'WordPress HTTP API is unavailable.' );
	}

	/**
	 * Offline DNS resolution fallback used only when `$this->uses_stub_transport` is active.
	 *
	 * @param array<int, string>|null $pre  Pre-resolved IPs.
	 * @param string                  $host Target hostname.
	 * @return array<int, string>|null
	 */
	public function resolve_stub_test_host( $pre, $host = '' ) {
		unset( $host );
		if ( null !== $pre || ! $this->uses_stub_transport ) {
			return $pre;
		}
		return array( '93.184.216.34' );
	}

	/**
	 * Bridge legacy `wpfonts_updater_api_url` onto Plugin Core's `wenpai_updater_api_url`.
	 *
	 * @param string $url  Candidate API base URL.
	 * @param string $slug Target plugin slug.
	 * @return string
	 */
	public function bridge_api_url_filter( $url, $slug = '' ) {
		if ( (string) $slug !== $this->slug || ! function_exists( 'apply_filters' ) ) {
			return (string) $url;
		}
		$filtered = apply_filters( 'wpfonts_updater_api_url', (string) $url, $this->slug );
		return ( is_string( $filtered ) && '' !== trim( $filtered ) ) ? rtrim( trim( $filtered ), '/' ) : (string) $url;
	}

	/**
	 * Resolve the effective API base URL honoring both `wpfonts_updater_api_url` and `wenpai_updater_api_url`.
	 *
	 * @return string
	 */
	private function get_api_url() {
		$url = self::API_URL;
		if ( function_exists( 'apply_filters' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared PluginCore updater API URL filter.
			$filtered = apply_filters( 'wenpai_updater_api_url', $url, $this->slug );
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
	 * Build a sanitized local fallback plugin info object when remote info is unavailable.
	 *
	 * @param false|object|array $default Value to return if local metadata cannot be read.
	 * @return false|object|array
	 */
	private function local_fallback_plugin_info( $default ) {
		if ( class_exists( 'WenPai\\PluginCore\\Updater\\UpdaterInfoFormatter', false ) ) {
			$plugins_root = '';
			$plugin_file  = $this->plugin_file;
			$wp_dir       = defined( 'WP_PLUGIN_DIR' ) ? rtrim( (string) WP_PLUGIN_DIR, '/\\' ) : '';
			if ( '' === $wp_dir || ! is_readable( $wp_dir . '/' . $plugin_file ) ) {
				$repo_dir = dirname( dirname( __DIR__ ) );
				$parent   = dirname( $repo_dir );
				if ( is_readable( $parent . '/' . $plugin_file ) ) {
					$plugins_root = $parent;
				} elseif ( is_readable( $repo_dir . '/' . basename( $plugin_file ) ) ) {
					$plugins_root = $parent;
					$plugin_file  = basename( $repo_dir ) . '/' . basename( $plugin_file );
				}
			}
			$built = \WenPai\PluginCore\Updater\UpdaterInfoFormatter::build_plugin_info(
				array(),
				$plugin_file,
				$this->slug,
				$this->version,
				self::PLUGIN_HOME_URL,
				null,
				$plugins_root
			);
			if ( is_object( $built ) ) {
				return $this->sanitize_plugin_info_object( $built );
			}
		}

		return $default;
	}

	/**
	 * Normalize media URLs and sanitize all `plugin_info` HTML sections with `wp_kses_post()`.
	 *
	 * @param object $info Plugin info object.
	 * @return object
	 */
	private function sanitize_plugin_info_object( $info ) {
		$media          = self::normalize_update_assets(
			isset( $info->icons ) && is_array( $info->icons ) ? $info->icons : array(),
			isset( $info->banners ) && is_array( $info->banners ) ? $info->banners : array(),
			isset( $info->homepage ) ? (string) $info->homepage : ''
		);
		$info->icons    = $media['icons'];
		$info->banners  = $media['banners'];
		$info->homepage = $media['url'];

		if ( isset( $info->sections ) && is_array( $info->sections ) ) {
			$clean_sections = array();
			foreach ( $info->sections as $key => $value ) {
				if ( is_string( $value ) ) {
					$clean_sections[ (string) $key ] = self::sanitize_section_html( $value );
				}
			}
			$info->sections = $clean_sections;
		}

		return $info;
	}

	/**
	 * Sanitize plugin modal section HTML with `wp_kses_post()` (or safe CLI fallback).
	 *
	 * @param string $html Section HTML string.
	 * @return string
	 */
	private static function sanitize_section_html( $html ) {
		$html = (string) $html;
		if ( '' === $html ) {
			return '';
		}
		if ( function_exists( 'wp_kses_post' ) ) {
			return (string) wp_kses_post( $html );
		}
		$clean = (string) preg_replace( '#<(script|style|iframe|object|embed)\b[^>]*>.*?</\1>#is', '', $html );
		$clean = (string) preg_replace( '/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $clean );
		return strip_tags( $clean, '<h2><h3><h4><p><ul><ol><li><strong><em><code><pre><a><br><blockquote>' );
	}

	/**
	 * Negative cache transient key used by `UpdaterClient`.
	 *
	 * @return string
	 */
	private function core_neg_cache_key() {
		return 'wenpai_upd_neg_' . md5( ltrim( trim( $this->plugin_file ), '/\\' ) );
	}

	/**
	 * Whether `UpdaterClient` recorded a failure negative cache entry.
	 *
	 * @return bool
	 */
	private function has_core_negative_cache() {
		return ! empty( $this->get_cache( $this->core_neg_cache_key() ) );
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
}
