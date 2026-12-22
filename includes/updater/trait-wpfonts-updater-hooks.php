<?php
/**
 * WPFonts Updater WordPress update-check, plugin_info, cache purge, and asset normalization.
 *
 * Delegates core update protocol & integrity tracking to `WenPai\PluginCore\Updater\UpdaterClient`.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Updater_Hooks_Trait {

	/**
	 * Check `updates.wenpai.net` for a newer plugin release via `UpdaterClient`.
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
		if ( $plugin_file !== $this->plugin_file ) {
			return $update;
		}

		if ( class_exists( 'WPFonts_Ecosystem', false ) && ! WPFonts_Ecosystem::is_service_enabled( 'wpbridge_updates' ) ) {
			return $update;
		}

		$api_url = $this->get_api_url();
		if ( '' === $api_url || $this->is_external_http_blocked( $api_url . '/update-check' ) ) {
			return $update;
		}

		$cached = $this->get_cache( self::UPDATE_CACHE_KEY );
		$hit    = is_array( $cached )
			&& isset( $cached['status'], $cached['version'], $cached['api_url'] )
			&& $cached['version'] === $this->version
			&& $cached['api_url'] === $api_url;

		if ( $hit ) {
			if ( 'ok' !== $cached['status'] ) {
				return $update;
			}
			return ( isset( $cached['data'] ) && is_object( $cached['data'] ) ) ? $cached['data'] : $update;
		}

		if ( null === $this->core_client ) {
			return $update;
		}

		$this->delete_cache( $this->core_neg_cache_key() );

		$normalized_data = is_array( $plugin_data ) ? $plugin_data : array();
		if ( empty( $normalized_data['Version'] ) ) {
			$normalized_data['Version'] = $this->version;
		}
		$normalized_locales = is_array( $locales ) ? $locales : array();

		$result = $this->core_client->check_update( $update, $normalized_data, (string) $plugin_file, $normalized_locales );

		if ( $this->has_core_negative_cache() ) {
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

		if ( is_object( $result ) ) {
			$media           = self::normalize_update_assets(
				isset( $result->icons ) && is_array( $result->icons ) ? $result->icons : array(),
				isset( $result->banners ) && is_array( $result->banners ) ? $result->banners : array(),
				isset( $result->url ) ? (string) $result->url : ''
			);
			$result->icons   = $media['icons'];
			$result->banners = $media['banners'];
			$result->url     = $media['url'];

			$this->set_cache(
				self::UPDATE_CACHE_KEY,
				array(
					'status'  => 'ok',
					'version' => $this->version,
					'api_url' => $api_url,
					'data'    => $result,
				),
				self::CACHE_TTL
			);
			return $result;
		}

		$this->set_cache(
			self::UPDATE_CACHE_KEY,
			array(
				'status'  => 'ok',
				'version' => $this->version,
				'api_url' => $api_url,
				'data'    => null,
			),
			self::CACHE_TTL
		);
		return $update;
	}

	/**
	 * Provide plugin details modal data for WordPress `plugins_api` via `UpdaterClient`.
	 *
	 * Always sanitizes every section in `$info->sections` with `wp_kses_post()`.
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
			if ( 'ok' === $cached['status'] && isset( $cached['data'] ) && is_object( $cached['data'] ) ) {
				return $this->sanitize_plugin_info_object( $cached['data'] );
			}
			return $this->local_fallback_plugin_info( $result );
		}

		if ( '' === $api_url || $this->is_external_http_blocked( $api_url . '/plugins/' . rawurlencode( $this->slug ) . '/info' ) ) {
			return $this->local_fallback_plugin_info( $result );
		}

		if ( null === $this->core_client ) {
			return $this->local_fallback_plugin_info( $result );
		}

		$this->delete_cache( $this->core_neg_cache_key() );

		$info   = $this->core_client->plugin_info( $result, (string) $action, $args );
		$failed = $this->has_core_negative_cache();

		if ( is_object( $info ) ) {
			$info = $this->sanitize_plugin_info_object( $info );
			if ( $failed ) {
				$this->set_cache(
					self::INFO_CACHE_KEY,
					array(
						'status'  => 'error',
						'api_url' => $api_url,
					),
					self::FAILURE_CACHE_TTL
				);
			} else {
				$this->set_cache(
					self::INFO_CACHE_KEY,
					array(
						'status'  => 'ok',
						'api_url' => $api_url,
						'data'    => $info,
					),
					self::CACHE_TTL
				);
			}
			return $info;
		}

		$this->set_cache(
			self::INFO_CACHE_KEY,
			array(
				'status'  => 'error',
				'api_url' => $api_url,
			),
			self::FAILURE_CACHE_TTL
		);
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
	 * Delete both WPFonts updater transients and flush `UpdaterClient` caches.
	 *
	 * @return void
	 */
	public function clear_cache() {
		$this->delete_cache( self::UPDATE_CACHE_KEY );
		$this->delete_cache( self::INFO_CACHE_KEY );
		if ( null !== $this->core_client ) {
			$this->core_client->flush_cache();
		}
	}

	/**
	 * Normalize remote icons, banners, and plugin homepage URL.
	 *
	 * Drops `svg` icon keys and discards non-HTTP(S) URLs.
	 *
	 * @param array  $icons   Icon map from API.
	 * @param array  $banners Banner map from API.
	 * @param string $url     Plugin URL from API.
	 * @return array{icons: array<string, string>, banners: array<string, string>, url: string}
	 */
	public static function normalize_update_assets( array $icons, array $banners = array(), $url = '' ) {
		if ( class_exists( 'WenPai\\PluginCore\\Updater\\UpdaterClient', false ) ) {
			$normalized  = \WenPai\PluginCore\Updater\UpdaterClient::normalize_update_assets(
				$icons,
				(string) $url,
				self::PLUGIN_HOME_URL
			);
			$clean_icons = $normalized['icons'];
			$clean_url   = self::sanitize_http_url( $normalized['url'] );
		} else {
			unset( $icons['svg'] );
			$clean_icons = array();
			foreach ( $icons as $key => $value ) {
				$sanitized = self::sanitize_http_url( $value );
				if ( '' !== $sanitized ) {
					$clean_icons[ (string) $key ] = $sanitized;
				}
			}
			$clean_url = self::sanitize_http_url( $url );
		}

		if ( '' === $clean_url ) {
			$clean_url = self::PLUGIN_HOME_URL;
		}

		$clean_banners = array();
		foreach ( $banners as $key => $value ) {
			$sanitized = self::sanitize_http_url( $value );
			if ( '' !== $sanitized ) {
				$clean_banners[ (string) $key ] = $sanitized;
			}
		}

		return array(
			'icons'   => $clean_icons,
			'banners' => $clean_banners,
			'url'     => $clean_url,
		);
	}
}
