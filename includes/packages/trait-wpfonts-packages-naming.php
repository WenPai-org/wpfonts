<?php
/**
 * WPFonts Packages listing, slugging, and display name resolution.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Packages_Naming_Trait {

	/**
	 * Saved packages. Paths inside the option are not trusted.
	 *
	 * A stored name that is empty, equal to the id, or itself a catalog token
	 * is replaced from local.css and the catalog. The id and the CSS family
	 * stay as stored. The list is written back only when a name changes, and
	 * only from wp-admin, WP-Cron, or WP-CLI. A front-end view still returns
	 * the healed name.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			return array();
		}
		$out   = array();
		$dirty = false;
		foreach ( $saved as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$id = self::clean_id( isset( $row['id'] ) ? $row['id'] : '' );
			if ( '' === $id ) {
				continue;
			}
			$stored = self::plain_name( isset( $row['name'] ) ? $row['name'] : '' );
			if ( '' === $stored ) {
				$stored = $id;
			}
			$brand_line = isset( $row['brand_line'] ) ? (string) $row['brand_line'] : '';
			$name       = $stored;
			if ( self::display_name_needs_heal( $stored, $id, $brand_line ) ) {
				$name = self::healed_display_name( $id, $stored, self::read_local_css( $id ), $brand_line );
				if ( $name !== $stored ) {
					$dirty = true;
				}
			}
			$family = self::plain_name( isset( $row['family'] ) ? $row['family'] : '' );
			if ( '' === $family ) {
				$family = $stored;
			}
			$item = array(
				'id'           => $id,
				'name'         => $name,
				'family'       => $family,
				'enabled'      => empty( $row['enabled'] ) ? 0 : 1,
				'installed_at' => isset( $row['installed_at'] ) ? (int) $row['installed_at'] : 0,
			);
			foreach ( array( 'format', 'spec_revision', 'version', 'pack_sha256', 'merkle_root', 'issuer_domain', 'brand_line', 'brand_line_label', 'upstream_lineage', 'is_variable', 'axes', 'pinned_axes', 'metric_override', 'windtype_ready', 'sig_status', 'signer_key_id' ) as $extra_key ) {
				if ( array_key_exists( $extra_key, $row ) ) {
					$item[ $extra_key ] = $row[ $extra_key ];
				}
			}
			$out[] = $item;
		}
		if ( $dirty && ! self::$persisting && self::can_store_display_names() && function_exists( 'update_option' ) ) {
			self::$persisting = true;
			update_option( self::OPTION, $out, true );
			self::$persisting = false;
		}
		return $out;
	}

	/**
	 * Whether this request may save healed package names.
	 *
	 * Front-end visitors still receive the healed name from all(). They do
	 * not write the option. A request without is_admin() may write.
	 *
	 * @return bool
	 */
	private static function can_store_display_names() {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return true;
		}
		if ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) {
			return true;
		}
		if ( ! function_exists( 'is_admin' ) ) {
			return true;
		}
		return (bool) is_admin();
	}

	/**
	 * none, active, or inactive.
	 *
	 * @return string
	 */
	public static function presence() {
		$packages = self::all();
		if ( array() === $packages ) {
			return 'none';
		}
		foreach ( $packages as $package ) {
			if ( ! empty( $package['enabled'] ) ) {
				return 'active';
			}
		}
		return 'inactive';
	}

	/**
	 * Slug from a zip file name.
	 *
	 * @param string $filename Original file name.
	 * @return string
	 */
	public static function slug_from_filename( $filename ) {
		$base = pathinfo( (string) $filename, PATHINFO_FILENAME );
		$base = strtolower( $base );
		$base = preg_replace( '/[^a-z0-9]+/', '-', $base );
		if ( ! is_string( $base ) ) {
			return 'package';
		}
		$base = trim( $base, '-' );
		if ( '' === $base ) {
			return 'package';
		}
		if ( strlen( $base ) > 48 ) {
			$base = rtrim( substr( $base, 0, 48 ), '-' );
		}
		return '' === $base ? 'package' : $base;
	}

	/**
	 * Catalog family for a CSS or metadata token.
	 *
	 * WF-Xxx and windfonts-Xxx become wenfeng-{short}. A token that is already
	 * wenfeng-* stays, lowercased. The short is the same family the catalog
	 * stores. Any other name is empty, so the zip file name can still be used.
	 *
	 * @param string $token Raw family token.
	 * @return string
	 */
	public static function catalog_family( $token ) {
		$token = trim( (string) $token );
		$token = trim( $token, " \t\n\r\0\x0B\"'" );
		if ( '' === $token || ! preg_match( '/^(?:wenfeng|windfonts|WF)-(.+)$/i', $token, $matches ) ) {
			return '';
		}
		$short = self::fit_slug( $matches[1] );
		if ( '' === $short ) {
			return '';
		}
		$family = 'wenfeng-' . $short;
		if ( strlen( $family ) > 48 ) {
			$family = rtrim( substr( $family, 0, 48 ), '-' );
		}
		if ( '' === $family || 0 !== strpos( $family, 'wenfeng-' ) || 'wenfeng-' === $family ) {
			return '';
		}
		return $family;
	}

	/**
	 * Package id to try before a collision suffix.
	 *
	 * A metadata fontFamily wins when it is a catalog family. Otherwise the
	 * first @font-face font-family in the extracted stylesheet. Otherwise the
	 * zip file name, unchanged.
	 *
	 * @param string            $filename Zip file name.
	 * @param string            $css      Stylesheet text, usually result.css.
	 * @param array|string|null $metadata Decoded metadata, a JSON string, or a catalog token.
	 * @return string
	 */
	public static function package_slug_base( $filename, $css, $metadata = null ) {
		$from_meta = self::metadata_catalog_family( $metadata );
		if ( '' !== $from_meta ) {
			return $from_meta;
		}
		$from_css = self::catalog_family( self::family_from_css( (string) $css ) );
		if ( '' !== $from_css ) {
			return $from_css;
		}
		return self::slug_from_filename( $filename );
	}

	/**
	 * Catalog family stored on package metadata, or empty.
	 *
	 * Reads fontFamily, then font_family. Those are the catalog fields. A
	 * display name in family or name is not a slug.
	 *
	 * @param array|string|null $metadata Decoded metadata, a JSON string, or a catalog token.
	 * @return string
	 */
	public static function metadata_catalog_family( $metadata ) {
		if ( is_string( $metadata ) ) {
			$metadata = trim( $metadata );
			if ( '' === $metadata ) {
				return '';
			}
			$decoded = self::metadata_array( $metadata );
			if ( null === $decoded ) {
				return self::catalog_family( $metadata );
			}
			$metadata = $decoded;
		}
		$data = self::metadata_array( $metadata );
		if ( null === $data ) {
			return '';
		}
		foreach ( array( 'fontFamily', 'font_family' ) as $key ) {
			if ( ! isset( $data[ $key ] ) || ! is_string( $data[ $key ] ) ) {
				continue;
			}
			$family = self::catalog_family( $data[ $key ] );
			if ( '' !== $family ) {
				return $family;
			}
		}
		return '';
	}

	/**
	 * Human package name from metadata, or empty.
	 *
	 * family, name, and the Chinese name fields are display text. A catalog
	 * token in one of those fields is skipped. The 文风· prefix is applied later.
	 *
	 * @param array|string|null $metadata Decoded metadata or a JSON string.
	 * @return string
	 */
	public static function display_name_from_metadata( $metadata ) {
		$data = self::metadata_array( $metadata );
		if ( null === $data ) {
			return '';
		}
		foreach ( array( 'family', 'name', 'chineseName', 'chinese_name', 'chinese' ) as $key ) {
			if ( ! isset( $data[ $key ] ) || ! is_string( $data[ $key ] ) ) {
				continue;
			}
			$name = self::plain_name( $data[ $key ] );
			if ( strlen( $name ) > 80 ) {
				$name = trim( substr( $name, 0, 80 ) );
			}
			if ( '' === $name || '' !== self::catalog_family( $name ) ) {
				continue;
			}
			return $name;
		}
		return '';
	}

	/**
	 * Whether a stored name should be replaced.
	 *
	 * Empty, identical to the package id, or itself a wenfeng-*, WF-*, or
	 * windfonts-* token. A human title is left alone.
	 *
	 * @param string $name Stored name.
	 * @param string $id   Package id.
	 * @return bool
	 */
	public static function display_name_needs_heal( $name, $id, $brand_line = '' ) {
		$name = self::plain_name( $name );
		$id   = self::clean_id( $id );
		if ( '' === $name || $name === $id ) {
			return true;
		}
		if ( 0 === strpos( $name, self::DISPLAY_PREFIX ) ) {
			$stripped = trim( substr( $name, strlen( self::DISPLAY_PREFIX ) ) );
			if ( '' !== $stripped && self::is_own_brand_display_name( $stripped, $brand_line ) ) {
				return true;
			}
		}
		return '' !== self::catalog_family( $name );
	}

	/**
	 * Visible package title.
	 *
	 * Metadata text wins, then the catalog name for this family, then the
	 * title before " - " in the first CSS comment. A catalog token is never
	 * used as a title. Own-brand fonts (文风原创 / 文风云系列 or names already
	 * starting with 文风 / Wenfeng) keep their native title without 文风·;
	 * third-party fonts receive the 文风· prefix.
	 *
	 * @param string $metadata_name Human metadata name, or empty.
	 * @param string $family        Catalog family, usually the package id.
	 * @param string $css           Stylesheet text.
	 * @param string $fallback      Package id when no human title exists.
	 * @param string $brand_line    Optional manifest brand_line.
	 * @return string
	 */
	public static function resolve_display_name( $metadata_name, $family, $css, $fallback, $brand_line = '' ) {
		$meta = self::plain_name( $metadata_name );
		if ( '' !== $meta && '' === self::catalog_family( $meta ) ) {
			$named = self::prefix_display_name( $meta, $brand_line );
			if ( '' !== $named ) {
				return $named;
			}
		}
		$catalog = self::catalog_display_name( $family );
		if ( '' !== $catalog ) {
			$named = self::prefix_display_name( $catalog, $brand_line );
			if ( '' !== $named ) {
				return $named;
			}
		}
		$from_css = self::title_from_css( $css );
		if ( '' !== $from_css ) {
			$named = self::prefix_display_name( $from_css, $brand_line );
			if ( '' !== $named ) {
				return $named;
			}
		}
		$fallback = self::plain_name( $fallback );
		if ( '' === $fallback ) {
			return '';
		}
		return self::clip_label( $fallback );
	}

	/**
	 * Display name for one saved row.
	 *
	 * A human name is kept, except redundant `文风·` prefixes on own-brand fonts
	 * are stripped. An empty name, a name equal to the id, or a catalog token
	 * is replaced with resolve_display_name().
	 *
	 * @param string $id         Package id.
	 * @param string $name       Stored name.
	 * @param string $css        local.css text.
	 * @param string $brand_line Optional manifest brand_line.
	 * @return string
	 */
	public static function healed_display_name( $id, $name, $css, $brand_line = '' ) {
		$id   = self::clean_id( $id );
		$name = self::plain_name( $name );
		if ( '' === $name ) {
			$name = $id;
		}
		if ( 0 === strpos( $name, self::DISPLAY_PREFIX ) ) {
			$stripped = trim( substr( $name, strlen( self::DISPLAY_PREFIX ) ) );
			if ( '' !== $stripped && self::is_own_brand_display_name( $stripped, $brand_line ) ) {
				return self::clip_label( $stripped );
			}
		}
		if ( ! self::display_name_needs_heal( $name, $id, $brand_line ) ) {
			return $name;
		}
		$next = self::resolve_display_name( '', $id, $css, $id, $brand_line );
		if ( '' === $next ) {
			return $id;
		}
		return $next;
	}

	/**
	 * Catalog name for one wenfeng-* family, or empty.
	 *
	 * The match is exact. A nearby short code is not used. A catalog row
	 * whose name is itself a token is skipped.
	 *
	 * @param string $family Catalog family.
	 * @return string
	 */
	public static function catalog_display_name( $family ) {
		$family = self::catalog_family( $family );
		if ( '' === $family || ! class_exists( 'WPFonts_Catalog', false ) ) {
			return '';
		}
		$fonts = WPFonts_Catalog::stored_fonts();
		if ( ! is_array( $fonts ) ) {
			return '';
		}
		foreach ( $fonts as $font ) {
			if ( ! is_array( $font ) ) {
				continue;
			}
			$token = isset( $font['fontFamily'] ) ? (string) $font['fontFamily'] : '';
			if ( $token !== $family ) {
				continue;
			}
			$name = self::plain_name( isset( $font['name'] ) ? $font['name'] : '' );
			if ( '' === $name || '' !== self::catalog_family( $name ) ) {
				return '';
			}
			return self::clip_label( $name );
		}
		return '';
	}

	/**
	 * Title from the first CSS comment, before " - ".
	 *
	 * Slice packages start with a line such as "玄宗体 - Regular (full)"
	 * or "思源黑体 Regular - Regular (zh-common)". A comment without that
	 * separator is ignored, as is a title that is only a catalog token.
	 * A trailing weight or style word is removed when a family name remains.
	 *
	 * @param string $css CSS text.
	 * @return string
	 */
	public static function title_from_css( $css ) {
		if ( ! is_string( $css ) || '' === $css ) {
			return '';
		}
		if ( 0 === strncmp( $css, "\xEF\xBB\xBF", 3 ) ) {
			$css = substr( $css, 3 );
		}
		if ( ! preg_match( '/\A\s*\/\*(.*?)\*\//s', $css, $matches ) ) {
			return '';
		}
		$parts = preg_split( '/\R/u', $matches[1], 2 );
		if ( ! is_array( $parts ) ) {
			$parts = preg_split( "/\r\n|\r|\n/", $matches[1], 2 );
		}
		if ( ! is_array( $parts ) || ! isset( $parts[0] ) ) {
			return '';
		}
		$line = trim( (string) $parts[0], " \t*" );
		$at   = strpos( $line, ' - ' );
		if ( false === $at ) {
			return '';
		}
		$title = self::plain_name( trim( substr( $line, 0, $at ) ) );
		$title = self::strip_style_suffix( $title );
		if ( '' === $title || '' !== self::catalog_family( $title ) ) {
			return '';
		}
		return self::clip_label( $title );
	}

	/**
	 * Drop a trailing weight or style word from a CSS comment title.
	 *
	 * Only a separate trailing token is removed: Regular, Bold, Light,
	 * Medium, Heavy, Black, Thin, Italic, Oblique, 常规, 粗体, or 细体.
	 * The word is kept when it is the whole title, or when it sits inside
	 * another word. Catalog names do not come through here.
	 *
	 * @param string $title Text before " - ".
	 * @return string
	 */
	private static function strip_style_suffix( $title ) {
		$title = trim( (string) $title );
		if ( '' === $title ) {
			return '';
		}
		$styles = 'Regular|Bold|Light|Medium|Heavy|Black|Thin|Italic|Oblique|常规|粗体|细体';
		for ( $i = 0; $i < 4; $i++ ) {
			$next = preg_replace( '/(?<=\S)\s+(?:' . $styles . ')$/iu', '', $title );
			if ( ! is_string( $next ) || $next === $title ) {
				break;
			}
			$next = trim( $next );
			if ( '' === $next ) {
				break;
			}
			$title = $next;
		}
		return $title;
	}
}
