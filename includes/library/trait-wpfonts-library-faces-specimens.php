<?php
/**
 * WPFonts Library CSS face parser, SVG specimen renderer, and collection helpers.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Library_Faces_Specimens_Trait {

	/**
	 * @font-face rules whose src is an absolute woff2 URL, before folding.
	 *
	 * The fontFamily on each face is the package family, so an install uses the
	 * same name local.css already serves. `normal` and `bold` become 400 and
	 * 700 so they share a Font Library row with the numeric weight.
	 *
	 * @param string $css    CSS text.
	 * @param string $family Canonical family name, unquoted.
	 * @return array<int,array<string,string>>
	 */
	private static function parse_faces( $css, $family ) {
		$family = self::plain_family( $family );
		$faces  = array();
		if ( '' === $family || ! is_string( $css ) ) {
			return $faces;
		}
		if ( ! preg_match_all( '/@font-face\s*\{([^}]*)\}/i', $css, $blocks ) ) {
			return $faces;
		}
		foreach ( $blocks[1] as $body ) {
			$weight = '400';
			$style  = 'normal';
			if ( preg_match( '/font-weight\s*:\s*([^;}]+)/i', $body, $weight_match ) ) {
				$candidate = strtolower( trim( $weight_match[1] ) );
				if ( preg_match( '/^(?:normal|bold|[1-9]00)(?:\s+(?:normal|bold|[1-9]00))?$/', $candidate ) ) {
					$weight = $candidate;
				}
			}
			if ( 'normal' === $weight ) {
				$weight = '400';
			} elseif ( 'bold' === $weight ) {
				$weight = '700';
			}
			if ( preg_match( '/font-style\s*:\s*([^;}]+)/i', $body, $style_match ) ) {
				$candidate = strtolower( trim( $style_match[1] ) );
				if ( in_array( $candidate, array( 'normal', 'italic', 'oblique' ), true ) ) {
					$style = $candidate;
				}
			}
			$display = '';
			if ( preg_match( '/font-display\s*:\s*([^;}]+)/i', $body, $display_match ) ) {
				$candidate = strtolower( trim( $display_match[1] ) );
				if ( in_array( $candidate, array( 'auto', 'block', 'fallback', 'swap', 'optional' ), true ) ) {
					$display = $candidate;
				}
			}
			$range = '';
			if ( preg_match( '/unicode-range\s*:\s*([^;}]+)/i', $body, $range_match ) ) {
				$candidate = trim( $range_match[1] );
				$range_ok  = '/^U\+(?:[0-9A-Fa-f?]{1,6})(?:-[0-9A-Fa-f?]{1,6})?(?:,\s*U\+[0-9A-Fa-f?]{1,6}(?:-[0-9A-Fa-f?]{1,6})?)*$/';
				if ( preg_match( $range_ok, $candidate ) ) {
					$range = $candidate;
				}
			}
			if ( ! preg_match_all( '/url\(\s*([\'"]?)(https?:\/\/[^\'")\s]+)\1\s*\)/i', $body, $urls ) ) {
				continue;
			}
			foreach ( $urls[2] as $url ) {
				if ( ! preg_match( '/\.woff2(?:$|\?)/i', $url ) ) {
					continue;
				}
				$face = array(
					'fontFamily' => $family,
					'fontStyle'  => $style,
					'fontWeight' => $weight,
					'src'        => $url,
				);
				if ( '' !== $display ) {
					$face['fontDisplay'] = $display;
				}
				if ( '' !== $range ) {
					$face['unicodeRange'] = $range;
				}
				$faces[] = $face;
			}
		}
		return $faces;
	}

	/**
	 * Keep one face for each weight and style.
	 *
	 * @param array<int,array<string,string>> $faces Parsed faces.
	 * @return array<int,array<string,string>>
	 */
	private static function fold_faces( array $faces ) {
		$groups = array();
		$order  = array();
		foreach ( $faces as $face ) {
			if ( ! is_array( $face ) ) {
				continue;
			}
			$weight = isset( $face['fontWeight'] ) ? (string) $face['fontWeight'] : '400';
			$style  = isset( $face['fontStyle'] ) ? (string) $face['fontStyle'] : 'normal';
			$key    = $weight . '|' . $style;
			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array();
				$order[]        = $key;
			}
			$groups[ $key ][] = $face;
		}
		$out = array();
		foreach ( $order as $key ) {
			$best      = null;
			$best_span = -1;
			foreach ( $groups[ $key ] as $face ) {
				$span = self::range_span( isset( $face['unicodeRange'] ) ? (string) $face['unicodeRange'] : '' );
				if ( $span > $best_span ) {
					$best      = $face;
					$best_span = $span;
				}
			}
			if ( is_array( $best ) ) {
				$out[] = $best;
			}
		}
		return $out;
	}

	/**
	 * How many code points a unicode-range covers. Empty means the whole font.
	 *
	 * @param string $range unicode-range value, or empty.
	 * @return int
	 */
	private static function range_span( $range ) {
		$range = trim( (string) $range );
		if ( '' === $range ) {
			return 0x110000;
		}
		$span = 0;
		if ( ! preg_match_all( '/U\+([0-9A-Fa-f?]{1,6})(?:-([0-9A-Fa-f?]{1,6}))?/', $range, $parts, PREG_SET_ORDER ) ) {
			return 1;
		}
		foreach ( $parts as $part ) {
			$start_token = $part[1];
			$end_token   = ( isset( $part[2] ) && '' !== $part[2] ) ? $part[2] : $start_token;
			if ( false !== strpos( $start_token, '?' ) || false !== strpos( $end_token, '?' ) ) {
				$span += 128;
				continue;
			}
			$start = hexdec( $start_token );
			$end   = hexdec( $end_token );
			if ( $end < $start ) {
				$end = $start;
			}
			$span += ( $end - $start + 1 );
		}
		return $span > 0 ? $span : 1;
	}

	/**
	 * Family preview image.
	 *
	 * A pack https URL wins. Keys are preview, previewUrl, preview_url, and
	 * assets.previewUrl, in meta.json, metadata.json, or font.json. A
	 * wenfeng-* family with no pack image uses the CDN specimen
	 * /fonts-packages/{cdn norm}/preview/preview.webp on the same host as
	 * public CSS. A historical short uses the CDN folder alias. The package
	 * id and CSS family stay wenfeng-*. That image is the font, so the
	 * library does not download woff2
	 * just to paint a sample. Anything else is a same-site SVG of the
	 * display name. WordPress sanitizes preview with sanitize_url, which
	 * drops data URIs.
	 *
	 * @param array $package Package row.
	 * @return string
	 */
	private static function family_preview_url( array $package ) {
		$id = '';
		if ( class_exists( 'WPFonts_Packages', false ) && isset( $package['id'] ) ) {
			$id = WPFonts_Packages::clean_id( $package['id'] );
		}
		if ( '' !== $id ) {
			$packed = WPFonts_Packages::installed_preview_url( $id );
			if ( '' !== $packed ) {
				return $packed;
			}
		}
		if ( isset( $package['preview'] ) && class_exists( 'WPFonts_Packages', false ) ) {
			$given = WPFonts_Packages::clean_preview_url( $package['preview'] );
			if ( '' !== $given ) {
				return $given;
			}
		}
		if ( '' !== $id && class_exists( 'WPFonts_Link', false ) ) {
			$region = 'cn';
			if ( class_exists( 'WPFonts_Settings', false ) ) {
				$saved = WPFonts_Settings::get();
				if ( isset( $saved['region'] ) && '' !== (string) $saved['region'] ) {
					$region = $saved['region'];
				}
			}
			$cdn = WPFonts_Link::package_preview_url( $id, 'preview', 'webp', $region );
			if ( '' !== $cdn ) {
				return $cdn;
			}
		}
		return self::specimen_preview_url( $id );
	}

	/**
	 * Stable URL of the generated family specimen.
	 *
	 * @param string $id Package id.
	 * @return string
	 */
	public static function specimen_preview_url( $id ) {
		if ( ! class_exists( 'WPFonts_Packages', false ) ) {
			return '';
		}
		$id = WPFonts_Packages::clean_id( $id );
		if ( '' === $id ) {
			return '';
		}
		if ( function_exists( 'home_url' ) && function_exists( 'add_query_arg' ) ) {
			return add_query_arg( 'wpfonts_specimen', $id, home_url( '/' ) );
		}
		return 'https://example.test/?wpfonts_specimen=' . rawurlencode( $id );
	}

	/**
	 * Print an SVG specimen and stop. Missing packages use a generic label.
	 *
	 * The query value is only a package id. The painted text is the stored
	 * display name, not the raw query.
	 *
	 * @return void
	 */
	public static function maybe_render_specimen() {
		if ( ! isset( $_GET['wpfonts_specimen'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public specimen image. The id is cleaned and the text comes from the package list.
			return;
		}
		$raw = $_GET['wpfonts_specimen']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean_id() keeps letters, digits, and hyphens.
		if ( is_array( $raw ) ) {
			$raw = '';
		}
		if ( function_exists( 'wp_unslash' ) ) {
			$raw = wp_unslash( $raw );
		}
		$id    = class_exists( 'WPFonts_Packages', false ) ? WPFonts_Packages::clean_id( $raw ) : '';
		$label = '文风字体';
		if ( '' !== $id && class_exists( 'WPFonts_Packages', false ) ) {
			$package = WPFonts_Packages::find( $id );
			if ( is_array( $package ) && isset( $package['name'] ) ) {
				$name = trim( (string) $package['name'] );
				if ( '' !== $name ) {
					$label = $name;
				}
			}
		}
		if ( ! headers_sent() ) {
			if ( function_exists( 'status_header' ) ) {
				status_header( 200 );
			}
			header( 'Content-Type: image/svg+xml; charset=UTF-8' );
			header( 'X-Content-Type-Options: nosniff' );
			header( 'Cache-Control: public, max-age=300' );
		}
		echo self::specimen_svg( $label ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- specimen_svg() escapes the label.
		exit;
	}

	/**
	 * SVG of a display name. The browser paints it with a CJK system stack.
	 *
	 * This is the fallback when a pack does not ship a preview image. It is
	 * not the font file, and it does not load woff2.
	 *
	 * @param string $label Display name.
	 * @return string
	 */
	public static function specimen_svg( $label ) {
		$label = trim( (string) $label );
		$label = preg_replace( '/[\x00-\x1F\x7F]/', '', $label );
		if ( ! is_string( $label ) || '' === $label ) {
			$label = '文风字体';
		}
		if ( function_exists( 'mb_substr' ) ) {
			$label = mb_substr( $label, 0, 40 );
		} elseif ( strlen( $label ) > 120 ) {
			$label = substr( $label, 0, 120 );
		}
		$count = function_exists( 'mb_strlen' ) ? mb_strlen( $label ) : strlen( $label );
		if ( $count < 1 ) {
			$count = 1;
		}
		$width = $count * 36 + 8;
		if ( $width < 160 ) {
			$width = 160;
		}
		if ( $width > 720 ) {
			$width = 720;
		}
		$text = htmlspecialchars( $label, ENT_QUOTES | ENT_XML1, 'UTF-8' );
		return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $width . '" height="48" viewBox="0 0 ' . $width . ' 48" role="img">'
			. '<title>' . $text . '</title>'
			. '<text x="0" y="34" fill="#1d2327" font-size="32" font-family="\'PingFang SC\', \'Hiragino Sans GB\', \'Noto Sans CJK SC\', \'Noto Sans SC\', \'Microsoft YaHei\', \'Source Han Sans SC\', sans-serif">'
			. $text
			. '</text></svg>';
	}

	/**
	 * CSS font-family stack with a generic fallback.
	 *
	 * @param string $family Family name.
	 * @return string
	 */
	public static function css_stack( $family ) {
		$plain = self::plain_family( $family );
		if ( '' === $plain ) {
			return '';
		}
		return '"' . $plain . '", sans-serif';
	}

	/**
	 * Family name safe to quote inside a font stack.
	 *
	 * @param mixed $family Raw family.
	 * @return string
	 */
	public static function plain_family( $family ) {
		$family = trim( (string) $family );
		$family = preg_replace( '/[\x00-\x1F\x7F]/', '', $family );
		if ( ! is_string( $family ) ) {
			return '';
		}
		$family = trim( $family );
		if ( '' === $family || preg_match( '/[{}<>;\\\\]/', $family ) ) {
			return '';
		}
		$family = str_replace( array( '\\', '"', "'" ), '', $family );
		$family = trim( $family );
		if ( '' === $family ) {
			return '';
		}
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $family, 0, 80 );
		}
		if ( strlen( $family ) > 80 ) {
			return substr( $family, 0, 80 );
		}
		return $family;
	}

	/**
	 * Register one collection, or drop it when it has no families.
	 *
	 * @param string $slug Collection slug.
	 * @param array  $args Collection arguments.
	 * @return void
	 */
	private static function sync_collection( $slug, array $args ) {
		$families = ( isset( $args['font_families'] ) && is_array( $args['font_families'] ) ) ? $args['font_families'] : array();
		if ( array() === $families ) {
			self::drop_collection( $slug );
			return;
		}
		self::drop_collection( $slug );
		$result = wp_register_font_collection( $slug, $args );
		if ( function_exists( 'is_wp_error' ) && is_wp_error( $result ) && function_exists( 'do_action' ) ) {
			do_action( 'wpfonts_collection_registration_error', $result, $slug );
		}
	}

	/**
	 * Unregister a collection that is already registered. A miss is ignored.
	 *
	 * @param string $slug Collection slug.
	 * @return void
	 */
	private static function drop_collection( $slug ) {
		if ( ! function_exists( 'wp_unregister_font_collection' ) || ! class_exists( 'WP_Font_Library', false ) ) {
			return;
		}
		$library = WP_Font_Library::get_instance();
		if ( ! is_object( $library ) || ! method_exists( $library, 'get_font_collection' ) ) {
			return;
		}
		if ( ! $library->get_font_collection( $slug ) ) {
			return;
		}
		wp_unregister_font_collection( $slug );
	}

	/**
	 * local.css text for each package id. Missing files are omitted.
	 *
	 * @param array $packages Package rows.
	 * @return array<string,string>
	 */
	private static function css_map( array $packages ) {
		$map = array();
		foreach ( $packages as $package ) {
			if ( ! is_array( $package ) || empty( $package['enabled'] ) ) {
				continue;
			}
			$id = isset( $package['id'] ) ? WPFonts_Packages::clean_id( $package['id'] ) : '';
			if ( '' === $id ) {
				continue;
			}
			$css = self::read_package_css( $id );
			if ( '' !== $css ) {
				$map[ $id ] = $css;
			}
		}
		return $map;
	}

	/**
	 * Read one package stylesheet from uploads. Paths outside the package are refused.
	 *
	 * @param string $id Package id.
	 * @return string
	 */
	private static function read_package_css( $id ) {
		if ( ! function_exists( 'wp_upload_dir' ) ) {
			return '';
		}
		$uploads = wp_upload_dir();
		if ( ! is_array( $uploads ) || ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
			return '';
		}
		$root = rtrim( (string) $uploads['basedir'], '/\\' ) . '/wpfonts/packages';
		$path = $root . '/' . $id . '/local.css';
		if ( function_exists( 'wp_normalize_path' ) ) {
			$root = wp_normalize_path( $root );
			$path = wp_normalize_path( $path );
		}
		if ( 0 !== strpos( $path, $root . '/' ) || ! is_readable( $path ) ) {
			return '';
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local package CSS. WP_Filesystem may prompt for FTP.
		$raw = file_get_contents( $path );
		return is_string( $raw ) ? $raw : '';
	}

	/**
	 * Whether a search string appears in the package name or family.
	 *
	 * @param array  $package Package row.
	 * @param string $search  Search text.
	 * @return bool
	 */
	private static function package_matches( array $package, $search ) {
		$name   = isset( $package['name'] ) ? (string) $package['name'] : '';
		$family = isset( $package['family'] ) ? (string) $package['family'] : '';
		$hay    = $name . ' ' . $family;
		if ( function_exists( 'mb_stripos' ) ) {
			return false !== mb_stripos( $hay, $search );
		}
		return false !== stripos( $hay, $search );
	}
}
