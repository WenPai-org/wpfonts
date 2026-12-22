<?php
/**
 * Ecosystem service governance bridge for WPFonts (WenPai Plugin Core).
 *
 * Declares strictly the canonical service IDs used by WPFonts from
 * `WenPai\PluginCore\Registry\EcosystemCatalog::ids()` (`wpbridge_updates`,
 * `windfonts_cloud`) and exposes zero-HTTP runtime gating and status helpers.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( class_exists( 'WPFonts_Ecosystem', false ) ) {
	return;
}

/**
 * Runtime wrapper around `WenPai\PluginCore\Ecosystem\EcoServiceGuard`.
 */
class WPFonts_Ecosystem {

	/**
	 * Canonical ecosystem service IDs used by WPFonts.
	 *
	 * @var string[]
	 */
	const SERVICES = array(
		'wpbridge_updates',
		'windfonts_cloud',
	);

	/**
	 * Single-product constant/environment prefix for offline switches.
	 *
	 * @var string
	 */
	const ENV_PREFIX = 'WPFONTS';

	/**
	 * Cached default guard instance.
	 *
	 * @var \WenPai\PluginCore\Ecosystem\EcoServiceGuard|null
	 */
	private static $guard = null;

	/**
	 * Ensure WenPai Plugin Core classes are loaded when available.
	 *
	 * Called lazily after `plugins_loaded` arbitration so highest-SemVer
	 * core selection across sibling plugins is preserved.
	 *
	 * @return bool True when EcoServiceGuard is loaded.
	 */
	public static function ensure_core_loaded() {
		if ( class_exists( 'WenPai\\PluginCore\\Ecosystem\\EcoServiceGuard', false ) ) {
			return true;
		}
		if ( ! function_exists( 'wenpai_plugin_core_boot' ) ) {
			$core_loader = dirname( __DIR__ ) . '/lib/wenpai-admin-ui/core/load.php';
			if ( is_readable( $core_loader ) ) {
				require_once $core_loader;
			}
		}
		if ( function_exists( 'wenpai_plugin_core_boot' ) ) {
			wenpai_plugin_core_boot();
		}
		return class_exists( 'WenPai\\PluginCore\\Ecosystem\\EcoServiceGuard', false );
	}

	/**
	 * Return canonical declared service IDs validated against EcosystemCatalog::ids().
	 *
	 * @return string[]
	 */
	public static function declared_services() {
		if ( self::ensure_core_loaded() && class_exists( 'WenPai\\PluginCore\\Registry\\EcosystemCatalog', false ) ) {
			$canonical = \WenPai\PluginCore\Registry\EcosystemCatalog::ids();
			return array_values( array_intersect( self::SERVICES, $canonical ) );
		}
		return self::SERVICES;
	}

	/**
	 * Return the EcoServiceGuard instance for WPFonts.
	 *
	 * @param array<string, mixed> $options Optional guard options (non-empty returns a fresh instance).
	 * @return \WenPai\PluginCore\Ecosystem\EcoServiceGuard|null
	 */
	public static function guard( array $options = array() ) {
		if ( ! self::ensure_core_loaded() ) {
			return null;
		}
		if ( array() !== $options ) {
			$merged = array_merge(
				array(
					'env_prefix' => self::ENV_PREFIX,
				),
				$options
			);
			return new \WenPai\PluginCore\Ecosystem\EcoServiceGuard(
				'wpfonts',
				self::declared_services(),
				$merged
			);
		}
		if ( null === self::$guard ) {
			self::$guard = new \WenPai\PluginCore\Ecosystem\EcoServiceGuard(
				'wpfonts',
				self::declared_services(),
				array(
					'env_prefix' => self::ENV_PREFIX,
				)
			);
		}
		return self::$guard;
	}

	/**
	 * Reset the cached guard instance (used in unit tests).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$guard = null;
	}

	/**
	 * Query whether a declared ecosystem service is enabled.
	 *
	 * @param string $service_id Canonical service ID.
	 * @return bool
	 */
	public static function is_service_enabled( $service_id ) {
		$service_id = (string) $service_id;
		$guard      = self::guard();
		if ( null !== $guard ) {
			return $guard->is_service_enabled( $service_id );
		}
		return in_array( $service_id, self::SERVICES, true );
	}

	/**
	 * Assert a declared ecosystem service is enabled before outbound HTTP.
	 *
	 * @param string $service_id Canonical service ID.
	 * @return true|\WP_Error
	 */
	public static function assert_service_enabled( $service_id ) {
		$service_id = (string) $service_id;
		$guard      = self::guard();
		if ( null !== $guard ) {
			return $guard->assert_service_enabled( $service_id );
		}
		return true;
	}

	/**
	 * Build sanitized, zero-HTTP ecosystem service status for diagnostics and Abilities API.
	 *
	 * @return array{offline_mode: bool, declared_services: string[], services: array<string, array<string, mixed>>}
	 */
	public static function status() {
		$guard    = self::guard();
		$offline  = ( null !== $guard )
			? \WenPai\PluginCore\Ecosystem\EcoServiceGuard::is_offline_mode( self::ENV_PREFIX )
			: false;
		$services = array();

		if ( null !== $guard ) {
			foreach ( $guard->get_manifest_view() as $row ) {
				if ( ! is_array( $row ) || empty( $row['id'] ) ) {
					continue;
				}
				$id              = (string) $row['id'];
				$services[ $id ] = array(
					'enabled'     => ! empty( $row['enabled'] ),
					'tier'        => isset( $row['tier'] ) ? (int) $row['tier'] : 0,
					'mode'        => isset( $row['mode'] ) ? (string) $row['mode'] : '',
					'locked'      => ! empty( $row['locked'] ),
					'lock_reason' => isset( $row['lock_reason'] ) ? (string) $row['lock_reason'] : '',
				);
			}
		}

		return array(
			'offline_mode'      => $offline,
			'declared_services' => self::declared_services(),
			'services'          => $services,
		);
	}
}
