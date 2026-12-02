<?php
/**
 * WPFonts Global Styles JSON encoding, post persistence, and slug bookkeeping.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Global_Styles_Storage_Trait {

	/**
	 * JSON for the updated document. Objects in the original post stay objects.
	 *
	 * @param string $raw    Original post_content.
	 * @param array  $custom New custom families.
	 * @param bool   $create True when there is no document yet.
	 * @return string
	 */
	private static function encode_updated( $raw, array $custom, $create ) {
		if ( $create || '' === trim( (string) $raw ) ) {
			$data = self::fresh_document( $custom );
		} else {
			$data = json_decode( (string) $raw );
			if ( ! is_object( $data ) ) {
				return '';
			}
			self::assign_custom_object( $data, $custom );
		}
		$json = wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		return is_string( $json ) ? $json : '';
	}

	/**
	 * Assign a theme JSON field. WordPress fixes the name, so it is not snake_case.
	 *
	 * @param object $target Object being built.
	 * @param string $name   Field name.
	 * @param mixed  $value  Field value.
	 * @return void
	 */
	private static function put_field( $target, $name, $value ) {
		// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Theme JSON field.
		$target->$name = $value;
	}

	/**
	 * Minimal user theme JSON containing only the custom families.
	 *
	 * @param array $custom Custom families.
	 * @return stdClass
	 */
	private static function fresh_document( array $custom ) {
		$families         = new stdClass();
		$families->custom = self::custom_json_list( $custom );
		$typography       = new stdClass();
		self::put_field( $typography, 'fontFamilies', $families );
		$settings             = new stdClass();
		$settings->typography = $typography;
		$data                 = new stdClass();
		$data->version        = self::schema_version();
		$data->settings       = $settings;
		$data->styles         = new stdClass();
		self::put_field( $data, 'isGlobalStylesUserThemeJSON', true );
		return $data;
	}

	/**
	 * Replace only fontFamilies.custom on an existing document.
	 *
	 * @param stdClass $data   Decoded post, as objects.
	 * @param array    $custom New custom families.
	 * @return void
	 */
	private static function assign_custom_object( $data, array $custom ) {
		if ( ! isset( $data->settings ) || ! is_object( $data->settings ) ) {
			$data->settings = new stdClass();
		}
		if ( ! isset( $data->settings->typography ) || ! is_object( $data->settings->typography ) ) {
			$data->settings->typography = new stdClass();
		}
		$families = isset( $data->settings->typography->fontFamilies ) ? $data->settings->typography->fontFamilies : null;
		$list     = self::custom_json_list( $custom );
		if ( is_array( $families ) ) {
			$data->settings->typography->fontFamilies = $list;
			return;
		}
		if ( ! is_object( $families ) ) {
			$families = new stdClass();
		}
		$families->custom                         = $list;
		$data->settings->typography->fontFamilies = $families;
	}

	/**
	 * Turn family arrays into JSON objects while keeping lists as lists.
	 *
	 * @param array $custom Custom families.
	 * @return array
	 */
	private static function custom_json_list( array $custom ) {
		$list = array();
		foreach ( $custom as $item ) {
			$list[] = is_array( $item ) ? self::value_for_json( $item ) : $item;
		}
		return $list;
	}

	/**
	 * @param array $value List or map.
	 * @return array|stdClass
	 */
	private static function value_for_json( array $value ) {
		if ( self::is_list( $value ) ) {
			$list = array();
			foreach ( $value as $item ) {
				$list[] = is_array( $item ) ? self::value_for_json( $item ) : $item;
			}
			return $list;
		}
		$object = new stdClass();
		foreach ( $value as $key => $item ) {
			$key          = (string) $key;
			$object->$key = is_array( $item ) ? self::value_for_json( $item ) : $item;
		}
		return $object;
	}

	/**
	 * Write the custom list into the associative user JSON used by tests and previews.
	 *
	 * A non-empty numeric list stays a list. An origin map keeps its other keys.
	 *
	 * @param array $data   User theme JSON.
	 * @param array $custom Replacement custom families.
	 * @return array
	 */
	private static function write_custom_families( array $data, array $custom ) {
		if ( ! isset( $data['settings'] ) || ! is_array( $data['settings'] ) ) {
			$data['settings'] = array();
		}
		if ( ! isset( $data['settings']['typography'] ) || ! is_array( $data['settings']['typography'] ) ) {
			$data['settings']['typography'] = array();
		}
		$families = array();
		if ( isset( $data['settings']['typography']['fontFamilies'] ) && is_array( $data['settings']['typography']['fontFamilies'] ) ) {
			$families = $data['settings']['typography']['fontFamilies'];
		}
		if ( self::is_list( $families ) && array() !== $families ) {
			$data['settings']['typography']['fontFamilies'] = $custom;
			return $data;
		}
		if ( self::is_list( $families ) ) {
			$families = array();
		}
		$families['custom']                             = $custom;
		$data['settings']['typography']['fontFamilies'] = $families;
		return $data;
	}

	/**
	 * Whether fontFamilies is already present.
	 *
	 * @param array $data User theme JSON.
	 * @return bool
	 */
	private static function has_family_slot( array $data ) {
		return isset( $data['settings']['typography']['fontFamilies'] ) && is_array( $data['settings']['typography']['fontFamilies'] );
	}

	/**
	 * User global styles post id, or 0 when WordPress has not created one.
	 *
	 * @return int
	 */
	private static function user_post_id() {
		if ( ! class_exists( 'WP_Theme_JSON_Resolver', false ) || ! method_exists( 'WP_Theme_JSON_Resolver', 'get_user_global_styles_post_id' ) ) {
			return 0;
		}
		$id = WP_Theme_JSON_Resolver::get_user_global_styles_post_id();
		return $id ? (int) $id : 0;
	}

	/**
	 * Insert the user styles post and attach it to the active theme.
	 *
	 * @param string $stylesheet Theme stylesheet slug.
	 * @param string $json       Post content.
	 * @return bool
	 */
	private static function create_post( $stylesheet, $json ) {
		if ( ! function_exists( 'wp_insert_post' ) || ! function_exists( 'wp_set_object_terms' ) || ! function_exists( 'wp_slash' ) ) {
			return false;
		}
		$inserted = wp_insert_post(
			array(
				'post_content' => wp_slash( $json ),
				'post_status'  => 'publish',
				'post_title'   => 'Custom Styles',
				'post_type'    => 'wp_global_styles',
				'post_name'    => 'wp-global-styles-' . $stylesheet,
			),
			true
		);
		if ( is_wp_error( $inserted ) || ! $inserted ) {
			return false;
		}
		$post_id = (int) $inserted;
		$terms   = wp_set_object_terms( $post_id, $stylesheet, 'wp_theme' );
		if ( is_wp_error( $terms ) ) {
			if ( function_exists( 'wp_delete_post' ) ) {
				wp_delete_post( $post_id, true );
			}
			return false;
		}
		self::flush_resolver();
		return true;
	}

	/**
	 * Replace post_content. kses is lifted so the JSON is stored intact.
	 *
	 * @param int    $post_id Post id.
	 * @param string $json    Post content.
	 * @return bool
	 */
	private static function write_post( $post_id, $json ) {
		if ( ! function_exists( 'wp_update_post' ) || ! function_exists( 'wp_slash' ) ) {
			return false;
		}
		$removed = false;
		if ( function_exists( 'has_filter' ) && has_filter( 'content_save_pre', 'wp_filter_post_kses' ) ) {
			remove_filter( 'content_save_pre', 'wp_filter_post_kses' );
			$removed = true;
		}
		$result = wp_update_post(
			array(
				'ID'           => (int) $post_id,
				'post_content' => wp_slash( $json ),
			),
			true
		);
		if ( $removed ) {
			add_filter( 'content_save_pre', 'wp_filter_post_kses' );
		}
		if ( is_wp_error( $result ) || ! $result ) {
			return false;
		}
		self::flush_resolver();
		return true;
	}

	/**
	 * Drop the resolver cache so this request sees the post we just wrote.
	 *
	 * @return void
	 */
	private static function flush_resolver() {
		if ( class_exists( 'WP_Theme_JSON_Resolver', false ) && method_exists( 'WP_Theme_JSON_Resolver', 'clean_cached_data' ) ) {
			WP_Theme_JSON_Resolver::clean_cached_data();
		}
	}

	/**
	 * Theme JSON schema version for a post we create.
	 *
	 * @return int
	 */
	private static function schema_version() {
		if ( class_exists( 'WP_Theme_JSON', false ) ) {
			return (int) WP_Theme_JSON::LATEST_SCHEMA;
		}
		return 3;
	}

	/**
	 * Slugs remembered from the previous sync.
	 *
	 * @return string[]
	 */
	private static function recorded_slugs() {
		$saved = get_option( self::OWNED_OPTION, array() );
		if ( ! is_array( $saved ) ) {
			return array();
		}
		$out = array();
		foreach ( $saved as $slug ) {
			$slug = self::clean_slug( $slug );
			if ( '' !== $slug ) {
				$out[] = $slug;
			}
		}
		return $out;
	}

	/**
	 * Remember the slugs this sync owns. The option is not autoloaded.
	 *
	 * @param string[] $slugs Owned slugs.
	 * @return void
	 */
	private static function record_slugs( array $slugs ) {
		$current = self::recorded_slugs();
		if ( $current === $slugs ) {
			return;
		}
		update_option( self::OWNED_OPTION, $slugs, false );
	}

	/**
	 * Whether this request may create or update the user styles post.
	 *
	 * @return bool
	 */
	private static function can_write() {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return true;
		}
		if ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) {
			return true;
		}
		return function_exists( 'current_user_can' ) && current_user_can( 'edit_theme_options' );
	}

	/**
	 * A slug this plugin may remove.
	 *
	 * Older package ids use the wpfonts-pkg- prefix and stay ours even if the
	 * option was lost, as does the cloud fallback. A wenfeng-* slug, including
	 * a local package installed under the catalog family, is ours only after
	 * we recorded it.
	 *
	 * @param string $slug         Family slug.
	 * @param array  $owned_lookup Recorded slugs as keys.
	 * @return bool
	 */
	private static function slug_is_owned( $slug, array $owned_lookup ) {
		if ( isset( $owned_lookup[ $slug ] ) ) {
			return true;
		}
		if ( 'wpfonts-cloud' === $slug ) {
			return true;
		}
		return 0 === strpos( $slug, 'wpfonts-pkg-' );
	}

	/**
	 * Slug safe to store. Empty when it is not ours or the user's to compare.
	 *
	 * @param mixed $value Raw slug.
	 * @return string
	 */
	private static function clean_slug( $value ) {
		$value = strtolower( trim( (string) $value ) );
		if ( ! preg_match( '/^[a-z0-9-]{1,120}$/', $value ) ) {
			return '';
		}
		return $value;
	}

	/**
	 * Numeric array, including an empty one. PHP 7.4 has no array_is_list().
	 *
	 * @param array $value Value.
	 * @return bool
	 */
	private static function is_list( array $value ) {
		$index = 0;
		foreach ( $value as $key => $unused ) {
			unset( $unused );
			if ( $key !== $index ) {
				return false;
			}
			++$index;
		}
		return true;
	}

	/**
	 * JSON equality that ignores nothing: key order is part of the value.
	 *
	 * @param mixed $left  Left.
	 * @param mixed $right Right.
	 * @return bool
	 */
	private static function same_json( $left, $right ) {
		return wp_json_encode( $left ) === wp_json_encode( $right );
	}
}
