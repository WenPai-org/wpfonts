<?php
/**
 * WPFonts Library Font Collection registration and family builders.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Library_Collections_Trait {

	/**
	 * Register the collections that currently have families.
	 *
	 * @return void
	 */
	public static function register() {
		if ( ! function_exists( 'wp_register_font_collection' ) ) {
			return;
		}
		$packages = class_exists( 'WPFonts_Packages', false ) ? WPFonts_Packages::all() : array();
		$css_map  = self::css_map( $packages );
		self::sync_collection(
			self::PACKAGES_SLUG,
			self::describe_packages( self::package_families( $packages, $css_map ), self::css_map_is_sliced( $css_map ) )
		);
		$settings = class_exists( 'WPFonts_Settings', false ) ? WPFonts_Settings::get() : array();
		$label    = self::catalog_label( $settings );
		self::sync_collection( self::CLOUD_SLUG, self::cloud_collection_args( self::confirmed_cloud_families( $settings, $label ) ) );
	}

	/**
	 * Display name for the saved catalog token, or empty.
	 *
	 * @param array $settings Public settings.
	 * @return string
	 */
	public static function catalog_label( array $settings ) {
		if ( ! class_exists( 'WPFonts_Catalog', false ) || ! class_exists( 'WPFonts_Link', false ) ) {
			return '';
		}
		$token = WPFonts_Link::family( $settings );
		if ( '' === $token ) {
			return '';
		}
		foreach ( WPFonts_Catalog::stored_fonts() as $font ) {
			if ( isset( $font['fontFamily'] ) && $font['fontFamily'] === $token && isset( $font['name'] ) ) {
				return trim( (string) $font['name'] );
			}
		}
		return '';
	}

	/**
	 * Enabled packages for the block editor, optionally filtered by search.
	 *
	 * @param string $search Search text. Empty returns every enabled package.
	 * @return array<int,array{name:string,family:string,stack:string}>
	 */
	public static function editor_packages( $search = '' ) {
		$search = trim( (string) $search );
		$out    = array();
		if ( ! class_exists( 'WPFonts_Packages', false ) ) {
			return $out;
		}
		foreach ( WPFonts_Packages::all() as $package ) {
			if ( empty( $package['enabled'] ) ) {
				continue;
			}
			if ( '' !== $search && ! self::package_matches( $package, $search ) ) {
				continue;
			}
			$plain = self::plain_family( isset( $package['family'] ) ? $package['family'] : '' );
			$stack = self::css_stack( $plain );
			if ( '' === $stack ) {
				continue;
			}
			$name = isset( $package['name'] ) ? trim( (string) $package['name'] ) : '';
			if ( '' === $name ) {
				$name = $plain;
			}
			$out[] = array(
				'name'   => $name,
				'family' => $plain,
				'stack'  => $stack,
			);
		}
		return $out;
	}

	/**
	 * Collection arguments for enabled packages.
	 *
	 * @param array $families Family definitions.
	 * @return array{name:string,description:string,font_families:array}
	 */
	public static function packages_collection_args( array $families ) {
		return array(
			'name'          => __( 'Windfonts', 'wpfonts' ),
			'description'   => __( '本站已启用的文风字体包。关闭或删除后，全站样式里也不再出现。', 'wpfonts' ),
			'font_families' => $families,
		);
	}

	/**
	 * Package collection arguments, plus the slice note when a package collapsed.
	 *
	 * The note is only for unicode-range packages. A single file per weight
	 * keeps the original description.
	 *
	 * @param array $families Family definitions.
	 * @param bool  $sliced   Whether any stylesheet collapsed to fewer faces.
	 * @return array{name:string,description:string,font_families:array}
	 */
	public static function describe_packages( array $families, $sliced ) {
		$args = self::packages_collection_args( $families );
		if ( $sliced ) {
			$args['description'] .= __( '本包按字符切片托管，前台会自动按需加载；字体库里每个字重只显示一条即可。', 'wpfonts' );
		}
		return $args;
	}

	/**
	 * Collection arguments for catalog families. Names only; no font files.
	 *
	 * @param array $families Family definitions.
	 * @return array{name:string,description:string,font_families:array}
	 */
	public static function cloud_collection_args( array $families ) {
		return array(
			'name'          => __( '文风云', 'wpfonts' ),
			'description'   => __( '已确认能打开的文风字体。会出现在全站样式里。', 'wpfonts' ),
			'font_families' => $families,
		);
	}

	/**
	 * One Font Library family for each confirmed wenfeng-* face.
	 *
	 * An rc.6 row with no `faces` list still contributes its single confirmed
	 * face. The catalog token stays the slug. The CSS font-family is the face
	 * the stylesheet declares, which is not the same string.
	 *
	 * @param array  $settings Public settings.
	 * @param string $label    Optional display name.
	 * @return array<int,array{font_family_settings:array}>
	 */
	public static function confirmed_cloud_families( array $settings, $label = '' ) {
		if ( ! class_exists( 'WPFonts_Settings', false ) || ! class_exists( 'WPFonts_Link', false ) ) {
			return array();
		}
		$out   = array();
		$seen  = array();
		$label = trim( (string) $label );
		foreach ( WPFonts_Settings::confirmed_faces( $settings ) as $face ) {
			$token = isset( $face['family'] ) ? (string) $face['family'] : '';
			if ( '' === $token || isset( $seen[ $token ] ) || 0 !== strpos( $token, 'wenfeng-' ) ) {
				continue;
			}
			$seen[ $token ] = true;
			$css            = self::plain_family( isset( $face['css_face'] ) ? $face['css_face'] : '' );
			$stack          = self::css_stack( $css );
			if ( '' === $stack ) {
				continue;
			}
			$name    = isset( $face['name'] ) ? trim( (string) $face['name'] ) : '';
			$primary = WPFonts_Link::family( $settings );
			if ( ( '' === $name || $token === $name || $css === $name ) && '' !== $label && $token === $primary ) {
				$name = $label;
			}
			if ( '' === $name ) {
				$name = $css;
			}
			$row = array(
				'name'       => $name,
				'slug'       => $token,
				'fontFamily' => $stack,
			);
			if ( class_exists( 'WPFonts_Link', false ) ) {
				$region  = isset( $settings['region'] ) ? $settings['region'] : 'cn';
				$preview = WPFonts_Link::package_preview_url( $token, 'preview', 'webp', $region );
				if ( '' !== $preview ) {
					$row['preview'] = $preview;
				}
			}
			$out[] = array(
				'font_family_settings' => $row,
			);
		}
		return $out;
	}

	/**
	 * One Font Library family per enabled package.
	 *
	 * `$css_by_id` is local.css text keyed by package id. Faces prefer the
	 * woff2 URLs already rewritten at install. A package with no readable CSS
	 * is still listed by name so the family can be installed.
	 *
	 * @param array $packages   Package rows.
	 * @param array $css_by_id  Package id => CSS text.
	 * @return array<int,array{font_family_settings:array}>
	 */
	public static function package_families( array $packages, array $css_by_id ) {
		$out  = array();
		$seen = array();
		foreach ( $packages as $package ) {
			if ( ! is_array( $package ) ) {
				continue;
			}
			$id     = isset( $package['id'] ) ? WPFonts_Packages::clean_id( $package['id'] ) : '';
			$css    = ( '' !== $id && isset( $css_by_id[ $id ] ) ) ? (string) $css_by_id[ $id ] : '';
			$family = self::family_definition( $package, $css );
			if ( null === $family ) {
				continue;
			}
			$slug = $family['font_family_settings']['slug'];
			if ( isset( $seen[ $slug ] ) ) {
				continue;
			}
			$seen[ $slug ] = true;
			$out[]         = $family;
		}
		return $out;
	}

	/**
	 * One collection family, or null when the package is disabled or unnamed.
	 *
	 * @param array  $package Package row.
	 * @param string $css     local.css text, or empty.
	 * @return array{font_family_settings:array}|null
	 */
	public static function family_definition( array $package, $css ) {
		if ( empty( $package['enabled'] ) ) {
			return null;
		}
		$id = isset( $package['id'] ) ? WPFonts_Packages::clean_id( $package['id'] ) : '';
		if ( '' === $id ) {
			return null;
		}
		$plain = self::plain_family( isset( $package['family'] ) ? $package['family'] : '' );
		if ( '' === $plain && is_string( $css ) && '' !== $css ) {
			$plain = self::plain_family( WPFonts_Packages::family_from_css( $css ) );
		}
		$stack = self::css_stack( $plain );
		if ( '' === $stack ) {
			return null;
		}
		$name = isset( $package['name'] ) ? trim( (string) $package['name'] ) : '';
		if ( '' === $name ) {
			$name = $plain;
		}
		$settings = array(
			'name'       => $name,
			'slug'       => self::package_family_slug( $id ),
			'fontFamily' => $stack,
		);
		$preview  = self::family_preview_url( $package );
		if ( '' !== $preview ) {
			$settings['preview'] = $preview;
		}
		$faces = self::faces_from_css( is_string( $css ) ? $css : '', $plain );
		if ( array() !== $faces ) {
			if ( '' !== $preview ) {
				foreach ( $faces as $index => $face ) {
					if ( empty( $face['preview'] ) ) {
						$faces[ $index ]['preview'] = $preview;
					}
				}
			}
			$settings['fontFace'] = $faces;
		}
		return array(
			'font_family_settings' => $settings,
		);
	}

	/**
	 * Font Library and Global Styles slug for one package.
	 *
	 * A package installed as wenfeng-{short} keeps that id, so the slug matches
	 * the catalog family. Packages that only have a zip-file name keep the
	 * wpfonts-pkg- prefix.
	 *
	 * @param string $id Package id.
	 * @return string
	 */
	public static function package_family_slug( $id ) {
		if ( ! class_exists( 'WPFonts_Packages', false ) ) {
			return '';
		}
		$id = WPFonts_Packages::clean_id( $id );
		if ( '' === $id ) {
			return '';
		}
		if ( 0 === strpos( $id, 'wenfeng-' ) ) {
			return $id;
		}
		return 'wpfonts-pkg-' . $id;
	}

	/**
	 * One Font Library face per font-weight and font-style.
	 *
	 * Unicode-range slices of the same weight stay in local.css. That file is
	 * what the front and the package screen load. The Font Library list is for
	 * choosing a weight, so it keeps a single representative file and does not
	 * copy every slice into the collection. A face without unicode-range wins.
	 * Otherwise the widest range wins, and a tie keeps the first file.
	 *
	 * @param string $css    CSS text.
	 * @param string $family Canonical family name, unquoted.
	 * @return array<int,array<string,string>>
	 */
	public static function faces_from_css( $css, $family ) {
		return self::fold_faces( self::parse_faces( $css, $family ) );
	}

	/**
	 * Whether this stylesheet has more than one file for the same weight and style.
	 *
	 * @param string $css    CSS text.
	 * @param string $family Family used when the stylesheet does not matter.
	 * @return bool
	 */
	public static function css_is_sliced( $css, $family = 'wpfonts' ) {
		$raw = self::parse_faces( $css, $family );
		return count( $raw ) > count( self::fold_faces( $raw ) );
	}

	/**
	 * Whether any package stylesheet in the map collapses.
	 *
	 * @param array<string,string> $css_by_id Package id => CSS text.
	 * @return bool
	 */
	public static function css_map_is_sliced( array $css_by_id ) {
		foreach ( $css_by_id as $css ) {
			if ( self::css_is_sliced( (string) $css ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether this installed package's local.css collapses in the Font Library.
	 *
	 * @param string $id Package id.
	 * @return bool
	 */
	public static function package_is_sliced( $id ) {
		$css = self::read_package_css( class_exists( 'WPFonts_Packages', false ) ? WPFonts_Packages::clean_id( $id ) : '' );
		if ( '' === $css ) {
			return false;
		}
		$family = 'wpfonts';
		if ( class_exists( 'WPFonts_Packages', false ) ) {
			$declared = WPFonts_Packages::family_from_css( $css );
			if ( '' !== self::plain_family( $declared ) ) {
				$family = $declared;
			}
		}
		return self::css_is_sliced( $css, $family );
	}
}
