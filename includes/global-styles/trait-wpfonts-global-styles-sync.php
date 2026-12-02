<?php
/**
 * WPFonts Global Styles reconciliation, preset building, and merge helpers.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Global_Styles_Sync_Trait {

	/**
	 * Reconcile when an editor, cron, or WP-CLI can persist the post.
	 *
	 * Front-end visitors do not write. Package and settings saves call sync()
	 * directly, so a missed init still catches up on the next admin request.
	 *
	 * @return void
	 */
	public static function reconcile() {
		if ( ! self::can_write() ) {
			return;
		}
		self::sync();
	}

	/**
	 * Sync after a package list change. Extra hook arguments are ignored.
	 *
	 * @param mixed $old     Previous value, or the option name.
	 * @param mixed $updated New value.
	 * @param mixed $option  Option name.
	 * @return void
	 */
	public static function on_store_change( $old = null, $updated = null, $option = null ) {
		unset( $old, $updated, $option );
		self::sync();
	}

	/**
	 * Sync when the confirmed cloud face may have changed.
	 *
	 * @param mixed $old     Previous settings.
	 * @param mixed $updated New settings.
	 * @param mixed $option  Option name.
	 * @return void
	 */
	public static function on_settings( $old, $updated, $option = null ) {
		unset( $option );
		if ( ! self::settings_need_sync( $old, $updated ) ) {
			return;
		}
		self::sync();
	}

	/**
	 * Whether a settings save can add or clear the cloud family.
	 *
	 * @param mixed $old     Previous settings.
	 * @param mixed $updated New settings.
	 * @return bool
	 */
	public static function settings_need_sync( $old, $updated ) {
		if ( ! is_array( $old ) ) {
			$old = array();
		}
		if ( ! is_array( $updated ) ) {
			$updated = array();
		}
		$keys = array( 'css_status', 'css_face', 'family', 'cdn_enabled', 'project_slug' );
		foreach ( $keys as $key ) {
			$before = isset( $old[ $key ] ) ? (string) $old[ $key ] : '';
			$after  = isset( $updated[ $key ] ) ? (string) $updated[ $key ] : '';
			if ( $before !== $after ) {
				return true;
			}
		}
		if ( class_exists( 'WPFonts_Settings', false ) && WPFonts_Settings::faces_signature( $old ) !== WPFonts_Settings::faces_signature( $updated ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Write the current families into user Global Styles when they differ.
	 *
	 * @return void
	 */
	public static function sync() {
		if ( self::$busy ) {
			return;
		}
		self::$busy = true;
		self::persist();
		self::$busy = false;
	}

	/**
	 * One font-family preset from a library definition, or null.
	 *
	 * The CSS stack and slug are the ones WPFonts_Library already computed.
	 * fontFace is not copied: package CSS and the cloud stylesheet already
	 * define the faces.
	 *
	 * @param array $definition font_family_settings, or a wrapped library row.
	 * @return array{slug:string,name:string,fontFamily:string}|null
	 */
	public static function preset_from_definition( array $definition ) {
		$settings = $definition;
		if ( isset( $definition['font_family_settings'] ) && is_array( $definition['font_family_settings'] ) ) {
			$settings = $definition['font_family_settings'];
		}
		$slug  = isset( $settings['slug'] ) ? self::clean_slug( $settings['slug'] ) : '';
		$stack = isset( $settings['fontFamily'] ) ? trim( (string) $settings['fontFamily'] ) : '';
		$name  = isset( $settings['name'] ) ? trim( (string) $settings['name'] ) : '';
		if ( '' === $slug || '' === $stack ) {
			return null;
		}
		if ( '' === $name ) {
			$name = $slug;
		}
		return array(
			'slug'       => $slug,
			'name'       => $name,
			'fontFamily' => $stack,
		);
	}

	/**
	 * Merge desired presets into a custom font-family list.
	 *
	 * Entries we own drop out when they are no longer desired. Every other
	 * entry stays, including a wenfeng-* family this plugin did not write.
	 *
	 * @param array $custom  Existing custom families.
	 * @param array $desired Desired presets, or wrapped library rows.
	 * @param array $owned   Slugs recorded by the previous sync.
	 * @return array{custom:array,owned:array}
	 */
	public static function merge_custom_families( array $custom, array $desired, array $owned ) {
		$by_slug = array();
		$order   = array();
		foreach ( $desired as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$preset = self::preset_from_definition( $row );
			if ( null === $preset ) {
				continue;
			}
			$by_slug[ $preset['slug'] ] = $preset;
			$order[]                    = $preset['slug'];
		}
		$order = array_values( array_unique( $order ) );

		$owned_lookup = array();
		foreach ( $owned as $slug ) {
			$slug = self::clean_slug( $slug );
			if ( '' !== $slug ) {
				$owned_lookup[ $slug ] = true;
			}
		}

		$next = array();
		$seen = array();
		foreach ( $custom as $item ) {
			if ( ! is_array( $item ) ) {
				$next[] = $item;
				continue;
			}
			$slug = isset( $item['slug'] ) ? self::clean_slug( $item['slug'] ) : '';
			if ( '' !== $slug && isset( $by_slug[ $slug ] ) ) {
				$item['slug']       = $slug;
				$item['name']       = $by_slug[ $slug ]['name'];
				$item['fontFamily'] = $by_slug[ $slug ]['fontFamily'];
				$next[]             = $item;
				$seen[ $slug ]      = true;
				continue;
			}
			if ( '' !== $slug && self::slug_is_owned( $slug, $owned_lookup ) ) {
				continue;
			}
			$next[] = $item;
		}
		foreach ( $order as $slug ) {
			if ( isset( $seen[ $slug ] ) ) {
				continue;
			}
			$next[] = array(
				'fontFamily' => $by_slug[ $slug ]['fontFamily'],
				'name'       => $by_slug[ $slug ]['name'],
				'slug'       => $slug,
			);
		}
		return array(
			'custom' => $next,
			'owned'  => $order,
		);
	}

	/**
	 * Read the custom font-family list, or null when the shape is not one we can edit safely.
	 *
	 * A numeric list is the whole set. An origin map contributes only its custom key.
	 *
	 * @param array $data Decoded user theme JSON.
	 * @return array|null
	 */
	public static function read_custom_families( array $data ) {
		if ( ! isset( $data['settings']['typography']['fontFamilies'] ) ) {
			return array();
		}
		$families = $data['settings']['typography']['fontFamilies'];
		if ( ! is_array( $families ) ) {
			return null;
		}
		if ( self::is_list( $families ) ) {
			return $families;
		}
		if ( ! array_key_exists( 'custom', $families ) ) {
			return array();
		}
		if ( ! is_array( $families['custom'] ) || ! self::is_list( $families['custom'] ) ) {
			return null;
		}
		return $families['custom'];
	}

	/**
	 * Put a custom list back without touching theme families, styles, or other settings.
	 *
	 * @param array $data   Decoded user theme JSON.
	 * @param array $custom Replacement custom families.
	 * @return array{data:array,changed:bool}
	 */
	public static function place_custom_families( array $data, array $custom ) {
		$current = self::read_custom_families( $data );
		if ( null === $current ) {
			return array(
				'data'    => $data,
				'changed' => false,
			);
		}
		if ( self::same_json( $current, $custom ) ) {
			return array(
				'data'    => $data,
				'changed' => false,
			);
		}
		if ( array() === $custom && ! self::has_family_slot( $data ) ) {
			return array(
				'data'    => $data,
				'changed' => false,
			);
		}
		return array(
			'data'    => self::write_custom_families( $data, $custom ),
			'changed' => true,
		);
	}

	/**
	 * Read, merge, and update the user global styles post when the list changed.
	 *
	 * @return void
	 */
	private static function persist() {
		if ( function_exists( 'wp_installing' ) && wp_installing() ) {
			return;
		}
		if ( ! function_exists( 'get_option' ) || ! function_exists( 'wp_json_encode' ) || ! function_exists( 'get_stylesheet' ) ) {
			return;
		}
		$stylesheet = (string) get_stylesheet();
		if ( '' === $stylesheet ) {
			return;
		}

		$post_id = self::user_post_id();
		$raw     = '';
		$data    = array();
		if ( $post_id ) {
			$decoded = self::decode_post( $post_id, $raw );
			if ( null === $decoded ) {
				return;
			}
			$data = $decoded;
		}

		$current = self::read_custom_families( $data );
		if ( null === $current ) {
			return;
		}
		$merged = self::merge_custom_families( $current, self::desired_presets(), self::recorded_slugs() );
		$placed = self::place_custom_families( $data, $merged['custom'] );
		if ( $placed['changed'] ) {
			if ( ! $post_id && array() === $merged['custom'] ) {
				self::record_slugs( $merged['owned'] );
				return;
			}
			$json = self::encode_updated( $raw, $merged['custom'], ! $post_id );
			if ( '' === $json ) {
				return;
			}
			$saved = $post_id ? self::write_post( $post_id, $json ) : self::create_post( $stylesheet, $json );
			if ( ! $saved ) {
				return;
			}
		}
		self::record_slugs( $merged['owned'] );
	}

	/**
	 * Families to show now: enabled packages, then every confirmed cloud face.
	 *
	 * @return array<int,array{slug:string,name:string,fontFamily:string}>
	 */
	private static function desired_presets() {
		$out = array();
		if ( ! class_exists( 'WPFonts_Library', false ) ) {
			return $out;
		}
		$packages = class_exists( 'WPFonts_Packages', false ) ? WPFonts_Packages::all() : array();
		foreach ( WPFonts_Library::package_families( $packages, array() ) as $definition ) {
			$preset = self::preset_from_definition( $definition );
			if ( null !== $preset ) {
				$out[] = $preset;
			}
		}
		$settings = class_exists( 'WPFonts_Settings', false ) ? WPFonts_Settings::get() : array();
		$label    = WPFonts_Library::catalog_label( $settings );
		foreach ( WPFonts_Library::confirmed_cloud_families( $settings, $label ) as $definition ) {
			$preset = self::preset_from_definition( $definition );
			if ( null !== $preset ) {
				$out[] = $preset;
			}
		}
		return $out;
	}

	/**
	 * Decode a stored post. Null means the JSON is corrupt and must be left alone.
	 *
	 * @param int    $post_id Post id.
	 * @param string $raw     Raw post_content, filled for the caller.
	 * @return array|null
	 */
	private static function decode_post( $post_id, &$raw ) {
		$raw  = '';
		$post = get_post( $post_id );
		if ( ! $post || ! isset( $post->post_content ) ) {
			return array();
		}
		$raw = (string) $post->post_content;
		if ( '' === trim( $raw ) ) {
			return array();
		}
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			return null;
		}
		return $data;
	}
}
