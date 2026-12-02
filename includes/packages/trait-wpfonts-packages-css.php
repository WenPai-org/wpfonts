<?php
/**
 * WPFonts Packages metadata scanning, CSS rewriting, and preview URL resolution.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Packages_CSS_Trait {

	/**
	 * Metadata token and display name from an extracted package.
	 *
	 * Looks at meta.json, metadata.json, and font.json. The shallowest file
	 * wins. A file without a catalog family does not hide a later one.
	 *
	 * @param string   $root Extracted directory.
	 * @param string[] $rels Relative file paths.
	 * @return array{token:string,name:string}
	 */
	public static function metadata_from_directory( $root, array $rels ) {
		$root   = rtrim( (string) $root, '/\\' );
		$ranked = array(
			'meta.json'     => 0,
			'metadata.json' => 1,
			'font.json'     => 2,
		);
		$found  = array();
		foreach ( $rels as $rel ) {
			$rel = str_replace( '\\', '/', (string) $rel );
			if ( ! self::is_safe_rel( $rel ) ) {
				continue;
			}
			$base = strtolower( basename( $rel ) );
			if ( ! isset( $ranked[ $base ] ) ) {
				continue;
			}
			$found[] = array(
				'rel'   => $rel,
				'rank'  => $ranked[ $base ],
				'depth' => substr_count( $rel, '/' ),
			);
		}
		usort(
			$found,
			static function ( $left, $right ) {
				if ( $left['depth'] !== $right['depth'] ) {
					return $left['depth'] - $right['depth'];
				}
				return $left['rank'] - $right['rank'];
			}
		);
		$token = '';
		$name  = '';
		$reads = 0;
		foreach ( $found as $item ) {
			if ( 8 <= $reads || ( '' !== $token && '' !== $name ) ) {
				break;
			}
			++$reads;
			$path = $root . '/' . $item['rel'];
			$raw  = self::read_metadata_file( $root, $path );
			if ( '' === $raw ) {
				continue;
			}
			if ( '' === $token ) {
				$token = self::metadata_catalog_family( $raw );
			}
			if ( '' === $name ) {
				$name = self::display_name_from_metadata( $raw );
			}
		}
		return array(
			'token' => $token,
			'name'  => $name,
		);
	}

	/**
	 * Next free slug.
	 *
	 * @param string   $base     Preferred slug.
	 * @param string[] $existing Existing ids.
	 * @return string
	 */
	public static function unique_slug( $base, array $existing ) {
		$base = self::clean_id( $base );
		if ( '' === $base ) {
			$base = 'package';
		}
		if ( ! in_array( $base, $existing, true ) ) {
			return $base;
		}
		$n = 2;
		while ( $n < 1000 ) {
			$try = $base . '-' . $n;
			if ( ! in_array( $try, $existing, true ) ) {
				return $try;
			}
			++$n;
		}
		return $base . '-' . $n;
	}

	/**
	 * Keep a package id.
	 *
	 * @param mixed $value Raw id.
	 * @return string
	 */
	public static function clean_id( $value ) {
		$value = strtolower( (string) $value );
		$value = preg_replace( '/[^a-z0-9-]/', '', $value );
		if ( ! is_string( $value ) ) {
			return '';
		}
		return trim( $value, '-' );
	}

	/**
	 * Whether a zip entry path stays inside the package.
	 *
	 * @param string $rel Relative path.
	 * @return bool
	 */
	public static function is_safe_rel( $rel ) {
		$rel = str_replace( '\\', '/', (string) $rel );
		if ( '' === $rel || false !== strpos( $rel, "\0" ) ) {
			return false;
		}
		if ( '/' === $rel[0] || preg_match( '/^[a-z]:/i', $rel ) ) {
			return false;
		}
		if ( substr_count( $rel, '/' ) > self::MAX_DEPTH ) {
			return false;
		}
		foreach ( explode( '/', $rel ) as $part ) {
			if ( '' === $part || '.' === $part || '..' === $part ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Pick the stylesheet to publish.
	 *
	 * Prefer result.css. Otherwise the only .css in the root or one directory down.
	 *
	 * @param string[] $rels Relative file paths.
	 * @return string
	 */
	public static function locate_stylesheet( array $rels ) {
		$css = array();
		foreach ( $rels as $rel ) {
			$rel = str_replace( '\\', '/', (string) $rel );
			if ( preg_match( '/\.css$/i', $rel ) ) {
				$css[] = $rel;
			}
		}
		$results = array();
		foreach ( $css as $rel ) {
			if ( 'result.css' === strtolower( basename( $rel ) ) ) {
				$results[] = $rel;
			}
		}
		if ( array() !== $results ) {
			usort(
				$results,
				static function ( $a, $b ) {
					return substr_count( $a, '/' ) - substr_count( $b, '/' );
				}
			);
			return $results[0];
		}
		$shallow = array();
		foreach ( $css as $rel ) {
			if ( substr_count( $rel, '/' ) <= 1 ) {
				$shallow[] = $rel;
			}
		}
		if ( 1 === count( $shallow ) ) {
			return $shallow[0];
		}
		return '';
	}

	/**
	 * Whether the tree contains a woff2 file.
	 *
	 * @param string[] $rels Relative file paths.
	 * @return bool
	 */
	public static function has_woff2( array $rels ) {
		foreach ( $rels as $rel ) {
			if ( preg_match( '/\.woff2$/i', (string) $rel ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Resolve a CSS url() against the stylesheet directory.
	 *
	 * @param string $css_dir Directory of the CSS file inside the package.
	 * @param string $url     Raw url() value.
	 * @return string Relative path, or empty when it leaves the package.
	 */
	public static function resolve_rel( $css_dir, $url ) {
		$url = (string) $url;
		$url = preg_replace( '/[?#].*$/', '', $url );
		if ( ! is_string( $url ) || '' === $url ) {
			return '';
		}
		if ( preg_match( '#^(?:[a-z]+:)?//#i', $url ) || 'data:' === substr( $url, 0, 5 ) ) {
			return '';
		}
		$url = str_replace( '\\', '/', $url );
		if ( '/' === $url[0] ) {
			return '';
		}
		$parts = array();
		if ( '' !== $css_dir ) {
			$parts = explode( '/', $css_dir );
		}
		foreach ( explode( '/', $url ) as $part ) {
			if ( '' === $part || '.' === $part ) {
				continue;
			}
			if ( '..' === $part ) {
				if ( array() === $parts ) {
					return '';
				}
				array_pop( $parts );
				continue;
			}
			$parts[] = $part;
		}
		$rel = implode( '/', $parts );
		return self::is_safe_rel( $rel ) ? $rel : '';
	}

	/**
	 * Rewrite relative url() values to absolute URLs under the package.
	 *
	 * @param string $css       CSS text.
	 * @param string $css_rel   Stylesheet path inside the package.
	 * @param string $base_url  Public URL of the package directory, no trailing slash.
	 * @return string
	 */
	public static function rewrite_css( $css, $css_rel, $base_url ) {
		$css_rel = str_replace( '\\', '/', (string) $css_rel );
		$css_dir = '';
		if ( false !== strrpos( $css_rel, '/' ) ) {
			$css_dir = substr( $css_rel, 0, strrpos( $css_rel, '/' ) );
		}
		$base_url  = rtrim( (string) $base_url, '/' );
		$rewritten = preg_replace_callback(
			'/url\(\s*([\'"]?)([^\'")]+)\1\s*\)/i',
			static function ( $matches ) use ( $css_dir, $base_url ) {
				$raw = trim( $matches[2] );
				$rel = WPFonts_Packages::resolve_rel( $css_dir, $raw );
				if ( '' === $rel ) {
					return $matches[0];
				}
				return 'url("' . $base_url . '/' . $rel . '")';
			},
			(string) $css
		);
		return is_string( $rewritten ) ? $rewritten : (string) $css;
	}

	/**
	 * Point @font-face font-family at the catalog family.
	 *
	 * woff2 file names inside url() are left alone. The call is a no-op unless
	 * $family is already a wenfeng-* slug, including a collision suffix.
	 *
	 * @param string $css    CSS text.
	 * @param string $family Package slug, such as wenfeng-fzss.
	 * @return string
	 */
	public static function rewrite_family_css( $css, $family ) {
		$family = self::clean_id( $family );
		if ( 0 !== strpos( $family, 'wenfeng-' ) || 'wenfeng-' === $family || ! is_string( $css ) || '' === $css ) {
			return is_string( $css ) ? $css : '';
		}
		$rewritten = preg_replace_callback(
			'/(@font-face\s*\{[^}]*?font-family\s*:\s*)([^;}]+)/is',
			static function ( $matches ) use ( $family ) {
				$parts = explode( ',', $matches[2], 2 );
				$next  = '"' . $family . '"';
				if ( isset( $parts[1] ) ) {
					$next .= ',' . $parts[1];
				}
				return $matches[1] . $next;
			},
			$css
		);
		return is_string( $rewritten ) ? $rewritten : $css;
	}

	/**
	 * First font-family inside an @font-face rule, without quotes.
	 *
	 * @param string $css CSS text.
	 * @return string
	 */
	public static function family_from_css( $css ) {
		if ( ! is_string( $css ) || ! preg_match( '/@font-face\s*\{[^}]*font-family\s*:\s*([^;}]+)/is', $css, $matches ) ) {
			return '';
		}
		$value = trim( $matches[1] );
		$parts = explode( ',', $value );
		$value = trim( $parts[0] );
		$value = trim( $value, " \t\n\r\0\x0B\"'" );
		$value = preg_replace( '/[\x00-\x1F\x7F<>{};\\\\]/', '', $value );
		return is_string( $value ) ? trim( $value ) : '';
	}

	/**
	 * font-family declared in an installed local.css, or empty.
	 *
	 * @param string $id Package id.
	 * @return string
	 */
	public static function installed_css_family( $id ) {
		return self::family_from_css( self::read_local_css( $id ) );
	}

	/**
	 * https preview image from package metadata, or empty.
	 *
	 * Keys, in order: preview, previewUrl, preview_url, then
	 * assets.previewUrl and assets.cardPreviewUrl. A stylesheet or
	 * script URL is refused. The Font Library uses this instead of the
	 * CDN specimen when the pack provides one.
	 *
	 * @param array|string|null $metadata Decoded metadata or a JSON string.
	 * @return string
	 */
	public static function preview_url_from_metadata( $metadata ) {
		$data = self::metadata_array( $metadata );
		if ( null === $data ) {
			return '';
		}
		foreach ( array( 'preview', 'previewUrl', 'preview_url' ) as $key ) {
			if ( ! isset( $data[ $key ] ) || ! is_string( $data[ $key ] ) ) {
				continue;
			}
			$url = self::clean_preview_url( $data[ $key ] );
			if ( '' !== $url ) {
				return $url;
			}
		}
		if ( isset( $data['assets'] ) && is_array( $data['assets'] ) ) {
			foreach ( array( 'previewUrl', 'cardPreviewUrl' ) as $key ) {
				if ( ! isset( $data['assets'][ $key ] ) || ! is_string( $data['assets'][ $key ] ) ) {
					continue;
				}
				$url = self::clean_preview_url( $data['assets'][ $key ] );
				if ( '' !== $url ) {
					return $url;
				}
			}
		}
		return '';
	}

	/**
	 * Keep an https preview image URL, or return empty.
	 *
	 * @param mixed $url Raw URL.
	 * @return string
	 */
	public static function clean_preview_url( $url ) {
		$url = trim( (string) $url );
		if ( strlen( $url ) < 12 || strlen( $url ) > 300 ) {
			return '';
		}
		if ( preg_match( '/[\s<>"\']/', $url ) ) {
			return '';
		}
		if ( preg_match( '/\.(?:css|js|mjs|php|html?)(?:$|\?|#)/i', $url ) ) {
			return '';
		}
		$parts = parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- CLI tests load this file without WordPress.
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}
		if ( 'https' !== strtolower( (string) $parts['scheme'] ) ) {
			return '';
		}
		if ( ! empty( $parts['user'] ) || ! empty( $parts['pass'] ) ) {
			return '';
		}
		return $url;
	}

	/**
	 * Preview image URL stored in an installed package, or empty.
	 *
	 * Reads meta.json, metadata.json, and font.json. The shallowest file
	 * that has a preview URL wins, same order as the install metadata scan.
	 *
	 * @param string $id Package id.
	 * @return string
	 */
	public static function installed_preview_url( $id ) {
		$id = self::clean_id( $id );
		if ( '' === $id || ! function_exists( 'wp_upload_dir' ) ) {
			return '';
		}
		$uploads = wp_upload_dir();
		if ( ! is_array( $uploads ) || ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) || ! is_string( $uploads['basedir'] ) ) {
			return '';
		}
		$root = rtrim( $uploads['basedir'], '/\\' ) . '/wpfonts/packages/' . $id;
		if ( function_exists( 'wp_normalize_path' ) ) {
			$root = wp_normalize_path( $root );
		}
		if ( ! is_dir( $root ) ) {
			return '';
		}
		$rels = self::list_rels( $root );
		$meta = self::metadata_preview_from_directory( $root, $rels );
		return $meta;
	}
}
