<?php
/**
 * WPFonts Updater WordPress update-check, plugin_info, cache purge, and fallback.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Updater_Hooks_Trait {

	/**
	 * Check `updates.wenpai.net` for a newer plugin release.
	 *
	 * Triggered by WordPress 5.8+ when the plugin header sets
	 * `Update URI: https://updates.wenpai.net`.
	 *
	 * @param array|false $update      Existing update payload.
	 * @param array       $plugin_data Plugin header data.
	 * @param string      $plugin_file Plugin basename being checked.
	 * @param string[]    $locales     Installed locales.
	 * @return object|array|false Update object when newer version exists, otherwise `$update`.
	 */
	public function check_update( $update, $plugin_data, $plugin_file, $locales ) {
		unset( $plugin_data, $locales );

		if ( $plugin_file !== $this->plugin_file ) {
			return $update;
		}

		$api_url = $this->get_api_url();
		$cached  = $this->get_cache( self::UPDATE_CACHE_KEY );
		$hit     = is_array( $cached )
			&& isset( $cached['status'], $cached['version'], $cached['api_url'] )
			&& $cached['version'] === $this->version
			&& $cached['api_url'] === $api_url;

		if ( $hit ) {
			if ( 'ok' !== $cached['status'] || ! isset( $cached['data'] ) || ! is_array( $cached['data'] ) ) {
				return $update;
			}
			$response = $cached['data'];
		} else {
			$response = $this->api_request(
				'update-check',
				array(
					'plugins' => array(
						$this->plugin_file => array(
							'Version' => $this->version,
						),
					),
				)
			);

			if ( is_wp_error( $response ) ) {
				$this->set_cache(
					self::UPDATE_CACHE_KEY,
					array(
						'status'  => 'error',
						'version' => $this->version,
						'api_url' => $api_url,
					),
					self::FAILURE_CACHE_TTL
				);
				return $update;
			}

			$this->set_cache(
				self::UPDATE_CACHE_KEY,
				array(
					'status'  => 'ok',
					'version' => $this->version,
					'api_url' => $api_url,
					'data'    => $response,
				),
				self::CACHE_TTL
			);
		}

		if ( empty( $response['plugins'][ $this->plugin_file ] ) || ! is_array( $response['plugins'][ $this->plugin_file ] ) ) {
			return $update;
		}

		$data           = $response['plugins'][ $this->plugin_file ];
		$remote_version = isset( $data['version'] ) ? trim( (string) $data['version'] ) : '';
		if ( '' === $remote_version || ! version_compare( $remote_version, $this->version, '>' ) ) {
			return $update;
		}

		$media = self::normalize_update_assets(
			isset( $data['icons'] ) && is_array( $data['icons'] ) ? $data['icons'] : array(),
			isset( $data['banners'] ) && is_array( $data['banners'] ) ? $data['banners'] : array(),
			isset( $data['url'] ) ? (string) $data['url'] : ''
		);

		return (object) array(
			'id'           => isset( $data['id'] ) && '' !== (string) $data['id'] ? (string) $data['id'] : 'wenpai:plugin:' . $this->slug,
			'slug'         => isset( $data['slug'] ) && '' !== (string) $data['slug'] ? (string) $data['slug'] : $this->slug,
			'plugin'       => $this->plugin_file,
			'version'      => $remote_version,
			'new_version'  => $remote_version,
			'url'          => $media['url'],
			'package'      => isset( $data['package'] ) ? (string) $data['package'] : '',
			'icons'        => $media['icons'],
			'banners'      => $media['banners'],
			'requires'     => isset( $data['requires'] ) ? (string) $data['requires'] : '',
			'tested'       => isset( $data['tested'] ) ? (string) $data['tested'] : '',
			'requires_php' => isset( $data['requires_php'] ) ? (string) $data['requires_php'] : '',
		);
	}

	/**
	 * Provide plugin details modal data for WordPress `plugins_api`.
	 *
	 * @param false|object|array $result Current filter value.
	 * @param string             $action API action name.
	 * @param object             $args   API request arguments.
	 * @return false|object|array Formatted plugin info object or `$result`.
	 */
	public function plugin_info( $result, $action, $args ) {
		if ( 'plugin_information' !== $action ) {
			return $result;
		}

		if ( ! is_object( $args ) || ! isset( $args->slug ) || $args->slug !== $this->slug ) {
			return $result;
		}

		$api_url = $this->get_api_url();
		$cached  = $this->get_cache( self::INFO_CACHE_KEY );
		$hit     = is_array( $cached )
			&& isset( $cached['status'], $cached['api_url'] )
			&& $cached['api_url'] === $api_url;

		if ( $hit ) {
			$response = ( 'ok' === $cached['status'] && isset( $cached['data'] ) && is_array( $cached['data'] ) )
				? $cached['data']
				: new WP_Error( 'wpfonts_updater_cached_failure', 'Cached WenPai Bridge info failure.' );
		} else {
			$response = $this->api_request( 'plugins/' . $this->slug . '/info' );

			if ( is_wp_error( $response ) || ! empty( $response['error'] ) || empty( $response['name'] ) ) {
				$this->set_cache(
					self::INFO_CACHE_KEY,
					array(
						'status'  => 'error',
						'api_url' => $api_url,
					),
					self::FAILURE_CACHE_TTL
				);
				$response = new WP_Error( 'wpfonts_updater_info_unavailable', 'Plugin info unavailable.' );
			} else {
				$this->set_cache(
					self::INFO_CACHE_KEY,
					array(
						'status'  => 'ok',
						'api_url' => $api_url,
						'data'    => $response,
					),
					self::CACHE_TTL
				);
			}
		}

		if ( ! is_wp_error( $response ) ) {
			$media = self::normalize_update_assets(
				isset( $response['icons'] ) && is_array( $response['icons'] ) ? $response['icons'] : array(),
				isset( $response['banners'] ) && is_array( $response['banners'] ) ? $response['banners'] : array(),
				isset( $response['homepage'] ) ? (string) $response['homepage'] : ''
			);

			$raw_sections = isset( $response['sections'] ) && is_array( $response['sections'] ) ? $response['sections'] : array();
			$sections     = array();
			foreach ( $raw_sections as $section_key => $section_value ) {
				if ( is_string( $section_value ) ) {
					$sections[ (string) $section_key ] = $this->markdown_to_html( $section_value );
				}
			}

			$info                = new stdClass();
			$info->name          = (string) $response['name'];
			$info->slug          = isset( $response['slug'] ) && '' !== (string) $response['slug'] ? (string) $response['slug'] : $this->slug;
			$info->version       = isset( $response['version'] ) ? (string) $response['version'] : $this->version;
			$info->author        = isset( $response['author'] ) ? (string) $response['author'] : '';
			$info->homepage      = $media['url'];
			$info->download_link = isset( $response['download_link'] ) ? (string) $response['download_link'] : '';
			$info->requires      = isset( $response['requires'] ) ? (string) $response['requires'] : '';
			$info->tested        = isset( $response['tested'] ) ? (string) $response['tested'] : '';
			$info->requires_php  = isset( $response['requires_php'] ) ? (string) $response['requires_php'] : '';
			$info->last_updated  = isset( $response['last_updated'] ) ? (string) $response['last_updated'] : '';
			$info->icons         = $media['icons'];
			$info->banners       = $media['banners'];
			$info->sections      = $sections;
			$info->external      = true;

			return $info;
		}

		return $this->local_fallback_plugin_info( $result );
	}

	/**
	 * Purge cached update metadata after WordPress finishes upgrading plugins.
	 *
	 * @param object $upgrader WP_Upgrader instance.
	 * @param array  $options  Upgrader action options.
	 * @return void
	 */
	public function purge_cache( $upgrader, $options ) {
		unset( $upgrader );

		if ( ! is_array( $options ) ) {
			return;
		}

		$action = isset( $options['action'] ) ? (string) $options['action'] : '';
		$type   = isset( $options['type'] ) ? (string) $options['type'] : '';
		if ( 'plugin' !== $type || ! in_array( $action, array( 'update', 'install' ), true ) ) {
			return;
		}

		$matches = false;
		if ( ! empty( $options['plugins'] ) && is_array( $options['plugins'] ) ) {
			$matches = in_array( $this->plugin_file, $options['plugins'], true );
		} elseif ( ! empty( $options['plugin'] ) && is_string( $options['plugin'] ) ) {
			$matches = ( $this->plugin_file === $options['plugin'] );
		} else {
			$matches = true;
		}

		if ( $matches ) {
			$this->clear_cache();
		}
	}

	/**
	 * Delete both updater transients.
	 *
	 * @return void
	 */
	public function clear_cache() {
		$this->delete_cache( self::UPDATE_CACHE_KEY );
		$this->delete_cache( self::INFO_CACHE_KEY );
	}

	/**
	 * Normalize remote icons, banners, and plugin homepage URL.
	 *
	 * Drops `svg` icon keys (which WordPress prefers even when broken on the
	 * bridge) and discards non-HTTP(S) URLs.
	 *
	 * @param array  $icons   Icon map from API.
	 * @param array  $banners Banner map from API.
	 * @param string $url     Plugin URL from API.
	 * @return array{icons: array<string, string>, banners: array<string, string>, url: string}
	 */
	public static function normalize_update_assets( array $icons, array $banners = array(), $url = '' ) {
		unset( $icons['svg'] );

		$clean_icons = array();
		foreach ( $icons as $key => $value ) {
			$sanitized = self::sanitize_http_url( $value );
			if ( '' !== $sanitized ) {
				$clean_icons[ (string) $key ] = $sanitized;
			}
		}

		$clean_banners = array();
		foreach ( $banners as $key => $value ) {
			$sanitized = self::sanitize_http_url( $value );
			if ( '' !== $sanitized ) {
				$clean_banners[ (string) $key ] = $sanitized;
			}
		}

		$clean_url = self::sanitize_http_url( $url );
		if ( '' === $clean_url ) {
			$clean_url = self::PLUGIN_HOME_URL;
		}

		return array(
			'icons'   => $clean_icons,
			'banners' => $clean_banners,
			'url'     => $clean_url,
		);
	}

	/**
	 * Build a local fallback plugin info object when the remote API is unreachable.
	 *
	 * @param false|object|array $default Value to return if local metadata cannot be read.
	 * @return false|object|array
	 */
	private function local_fallback_plugin_info( $default ) {
		$plugin_path = defined( 'WP_PLUGIN_DIR' )
			? rtrim( (string) WP_PLUGIN_DIR, '/\\' ) . '/' . $this->plugin_file
			: '';
		if ( '' === $plugin_path || ! is_readable( $plugin_path ) ) {
			$local = dirname( dirname( __DIR__ ) ) . '/wpfonts.php';
			if ( is_readable( $local ) ) {
				$plugin_path = $local;
			}
		}
		if ( '' === $plugin_path || ! is_readable( $plugin_path ) ) {
			return $default;
		}

		if ( ! function_exists( 'get_plugin_data' ) ) {
			$plugin_inc = rtrim( (string) ABSPATH, '/\\' ) . '/wp-admin/includes/plugin.php';
			if ( is_readable( $plugin_inc ) ) {
				require_once $plugin_inc;
			}
		}

		if ( ! function_exists( 'get_plugin_data' ) ) {
			return $default;
		}

		$plugin_data = get_plugin_data( $plugin_path, false, false );
		if ( ! is_array( $plugin_data ) || empty( $plugin_data['Name'] ) ) {
			return $default;
		}

		$info               = new stdClass();
		$info->name         = (string) $plugin_data['Name'];
		$info->slug         = $this->slug;
		$info->version      = $this->version;
		$info->author       = isset( $plugin_data['AuthorName'] ) ? (string) $plugin_data['AuthorName'] : '';
		$info->homepage     = ! empty( $plugin_data['PluginURI'] ) ? (string) $plugin_data['PluginURI'] : self::PLUGIN_HOME_URL;
		$info->icons        = array();
		$info->banners      = array();
		$info->requires     = isset( $plugin_data['RequiresWP'] ) ? (string) $plugin_data['RequiresWP'] : '';
		$info->requires_php = isset( $plugin_data['RequiresPHP'] ) ? (string) $plugin_data['RequiresPHP'] : '';
		$info->sections     = array(
			'description' => isset( $plugin_data['Description'] ) ? (string) $plugin_data['Description'] : '',
		);
		$info->external     = true;

		return $info;
	}
}
