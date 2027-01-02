<?php
/**
 * WPFonts Packages deletion, filesystem validation, and low-level helpers.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Packages_FS_Trait {

	/**
	 * Remove one package directory and its registry row.
	 *
	 * wpfonts_package_deleted runs first, while the directory is still on
	 * disk and the package list still includes this id. The directory and
	 * the registry row are removed after that action returns. When the
	 * local directory is already gone, the hook still includes uploads_rel
	 * and the filesystem is still asked to delete that prefix, so an
	 * object-storage wrapper can drop the same key.
	 *
	 * @param string $id Package id.
	 * @return bool
	 */
	public static function delete( $id ) {
		$id = self::clean_id( $id );
		if ( '' === $id || ! function_exists( 'wp_upload_dir' ) ) {
			return false;
		}
		$found = false;
		foreach ( self::all() as $package ) {
			if ( $package['id'] === $id ) {
				$found = true;
				break;
			}
		}
		if ( ! $found ) {
			return false;
		}

		$dir     = '';
		$files   = array();
		$prefix  = '';
		$uploads = wp_upload_dir();
		if ( is_array( $uploads ) && empty( $uploads['error'] ) && ! empty( $uploads['basedir'] ) ) {
			$root = trailingslashit( $uploads['basedir'] ) . 'wpfonts/packages';
			$try  = $root . '/' . $id;
			if ( function_exists( 'wp_normalize_path' ) ) {
				$root = wp_normalize_path( $root );
				$try  = wp_normalize_path( $try );
			}
			$root = rtrim( str_replace( '\\', '/', $root ), '/' );
			$try  = rtrim( str_replace( '\\', '/', $try ), '/' );
			if ( 0 === strpos( $try, $root . '/' ) ) {
				$prefix = $try;
				if ( is_dir( $try ) ) {
					$dir   = $try;
					$files = self::list_rels( $dir );
				}
			}
		}

		$payload = self::package_location( 'delete', $id, $dir, $files );
		/**
		 * Fires before a font package directory and its registry row are removed.
		 *
		 * When the directory exists, `dir` is still that absolute path and the
		 * package list still includes this id. Cleanup runs after this action.
		 * `files` may be an empty list. `uploads_rel` is still the prefix when
		 * the local directory is already empty, so a listener can clear that
		 * object-storage prefix without a file list. Listeners can read `dir`.
		 *
		 * @param array $package Package location. Keys: action, slug, package_id, dir, uploads_rel, local_css, files.
		 */
		do_action( 'wpfonts_package_deleted', $payload );

		if ( '' !== $prefix ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
			global $wp_filesystem;
			if ( $wp_filesystem ) {
				$wp_filesystem->delete( $prefix, true );
			}
		}

		$next = array();
		foreach ( self::all() as $package ) {
			if ( $package['id'] === $id ) {
				continue;
			}
			$next[] = $package;
		}
		update_option( self::OPTION, $next, true );
		return true;
	}

	/**
	 * Location of one package for the install and delete actions.
	 *
	 * `files` lists relative paths when the directory can be read. It is an
	 * empty list otherwise. Listeners can scan `dir` and must not require `files`.
	 *
	 * @param string   $action install, reinstall, or delete.
	 * @param string   $id     Package id.
	 * @param string   $dir    Absolute directory, or empty when it is already gone.
	 * @param string[] $files  Relative paths. May be empty.
	 * @return array{action:string,slug:string,package_id:string,dir:string,uploads_rel:string,local_css:string,files:array}
	 */
	private static function package_location( $action, $id, $dir, array $files ) {
		$dir = rtrim( str_replace( '\\', '/', (string) $dir ), '/' );
		if ( '' !== $dir && function_exists( 'wp_normalize_path' ) ) {
			$dir = rtrim( str_replace( '\\', '/', wp_normalize_path( $dir ) ), '/' );
		}
		$local_css = '';
		if ( '' !== $dir && is_file( $dir . '/local.css' ) ) {
			$local_css = $dir . '/local.css';
		}
		$clean = array();
		foreach ( $files as $rel ) {
			$rel = str_replace( '\\', '/', (string) $rel );
			if ( self::is_safe_rel( $rel ) ) {
				$clean[] = $rel;
			}
		}
		$clean = array_values( array_unique( $clean ) );
		sort( $clean, SORT_STRING );
		$split = self::partition_package_files( $clean );
		return array(
			'action'            => (string) $action,
			'slug'              => (string) $id,
			'package_id'        => (string) $id,
			'dir'               => $dir,
			'uploads_rel'       => 'wpfonts/packages/' . $id,
			'local_css'         => $local_css,
			'files'             => $clean,
			'public_files'      => $split['public'],
			'attestation_files' => $split['attestation'],
		);
	}

	/**
	 * Remove a temporary extract directory.
	 *
	 * @param string $dir Absolute directory.
	 * @return void
	 */
	private static function discard_incoming( $dir ) {
		global $wp_filesystem;
		if ( is_object( $wp_filesystem ) && '' !== (string) $dir ) {
			$wp_filesystem->delete( $dir, true );
		}
	}

	/**
	 * Chinese reason for a package that cannot load.
	 *
	 * @param string $code    missing_css or no_woff2.
	 * @param bool   $enabled Whether the package is switched on.
	 * @return array{code:string,reason:string}
	 */
	private static function health_result( $code, $enabled ) {
		if ( 'missing_css' === $code ) {
			$reason = $enabled
				? __( '已启用，但不会加载：找不到 local.css。', 'wpfonts' )
				: __( '找不到 local.css，启用后也不会加载。', 'wpfonts' );
		} else {
			$reason = $enabled
				? __( '已启用，但不会加载：样式里没有可用的 woff2。', 'wpfonts' )
				: __( '样式里没有可用的 woff2，启用后也不会加载。', 'wpfonts' );
		}
		return array(
			'code'   => $code,
			'reason' => $reason,
		);
	}

	/**
	 * Whether local.css names at least one woff2 the browser can request.
	 *
	 * An absolute woff2 outside this package counts, so a rewritten remote
	 * URL is not called missing. A URL inside this package counts only when
	 * the file is on disk.
	 *
	 * @param string $css     local.css text.
	 * @param string $dir     Package directory.
	 * @param array  $uploads wp_upload_dir() result.
	 * @param string $id      Package id.
	 * @return bool
	 */
	private static function css_has_usable_woff2( $css, $dir, array $uploads, $id ) {
		if ( ! preg_match_all( '/@font-face\s*\{([^}]*)\}/i', (string) $css, $blocks ) ) {
			return false;
		}
		$baseurl = '';
		if ( ! empty( $uploads['baseurl'] ) ) {
			$baseurl = rtrim( (string) $uploads['baseurl'], '/' ) . '/wpfonts/packages/' . $id;
		}
		foreach ( $blocks[1] as $body ) {
			if ( ! preg_match_all( '/url\(\s*([\'"]?)([^\'")]+)\1\s*\)/i', $body, $urls ) ) {
				continue;
			}
			foreach ( $urls[2] as $url ) {
				$url = trim( (string) $url );
				if ( ! preg_match( '/\.woff2(?:$|[?#])/i', $url ) ) {
					continue;
				}
				if ( preg_match( '#^https?://#i', $url ) ) {
					if ( '' !== $baseurl && 0 === strpos( $url, $baseurl . '/' ) ) {
						$rel = substr( $url, strlen( $baseurl ) + 1 );
						$rel = preg_replace( '/[?#].*$/', '', (string) $rel );
						if ( self::is_safe_rel( (string) $rel ) && is_file( $dir . '/' . $rel ) ) {
							return true;
						}
						continue;
					}
					return true;
				}
				$rel = self::resolve_rel( '', $url );
				if ( '' !== $rel && is_file( $dir . '/' . $rel ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Leading bytes of local.css, or empty when the file cannot be read.
	 *
	 * Only the opening comment is needed for a display name. The read stays
	 * inside this package directory.
	 *
	 * @param string $id Package id.
	 * @return string
	 */
	private static function read_local_css( $id ) {
		$id = self::clean_id( $id );
		if ( '' === $id || ! function_exists( 'wp_upload_dir' ) ) {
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
		$raw = file_get_contents( $path, false, null, 0, 16384 );
		return is_string( $raw ) ? $raw : '';
	}

	/**
	 * Whether a human font title belongs to Windfonts' own families (文风原创 / 文风云系列).
	 *
	 * Own-brand fonts never take the third-party `文风·` catalog prefix.
	 *
	 * @param string $name       Human title (without `文风·` prefix).
	 * @param string $brand_line Optional manifest brand_line (`windfonts_original` / `wenfengyun_series` / `third_party_open`).
	 * @return bool
	 */
	public static function is_own_brand_display_name( $name, $brand_line = '' ) {
		$brand_line = strtolower( trim( (string) $brand_line ) );
		if ( 'windfonts_original' === $brand_line || 'wenfengyun_series' === $brand_line ) {
			return true;
		}
		$clean = trim( (string) $name );
		if ( '' === $clean ) {
			return false;
		}
		if ( 0 === strpos( $clean, '文风' ) && 0 !== strpos( $clean, self::DISPLAY_PREFIX ) ) {
			return true;
		}
		return 1 === preg_match( '/^(?:wenfeng|windfonts)(?:\b|[\s\-·])/iu', $clean );
	}

	/**
	 * Format a human title: own-brand fonts keep their native name without `文风·`,
	 * while third-party open-source fonts carry the `文风·` catalog prefix.
	 *
	 * @param string $name       Human title.
	 * @param string $brand_line Optional manifest brand_line.
	 * @return string
	 */
	private static function prefix_display_name( $name, $brand_line = '' ) {
		$name = self::clip_label( $name );
		if ( '' === $name || self::DISPLAY_PREFIX === $name || '' !== self::catalog_family( $name ) ) {
			return '';
		}
		if ( 0 === strpos( $name, self::DISPLAY_PREFIX ) ) {
			$stripped = trim( substr( $name, strlen( self::DISPLAY_PREFIX ) ) );
			if ( '' !== $stripped && self::is_own_brand_display_name( $stripped, $brand_line ) ) {
				return self::clip_label( $stripped );
			}
			return $name;
		}
		if ( self::is_own_brand_display_name( $name, $brand_line ) ) {
			return $name;
		}
		return self::clip_label( self::DISPLAY_PREFIX . $name );
	}

	/**
	 * Cap a visible label at 80 characters.
	 *
	 * @param string $name Raw label.
	 * @return string
	 */
	private static function clip_label( $name ) {
		$name = self::plain_name( $name );
		if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) && mb_strlen( $name ) > 80 ) {
			return trim( mb_substr( $name, 0, 80 ) );
		}
		if ( strlen( $name ) > 80 ) {
			return trim( substr( $name, 0, 80 ) );
		}
		return $name;
	}

	/**
	 * Visible package name with tags and control characters removed.
	 *
	 * @param mixed $name Raw name.
	 * @return string
	 */
	private static function plain_name( $name ) {
		$name = preg_replace( '/<[^>]*>/', '', (string) $name );
		if ( ! is_string( $name ) ) {
			return '';
		}
		$name = preg_replace( '/[\x00-\x1F\x7F]/', '', $name );
		return trim( is_string( $name ) ? $name : '' );
	}

	/**
	 * Short name capped so wenfeng-{short} fits the 48 character package id.
	 *
	 * @param string $slug Candidate short.
	 * @return string
	 */
	private static function fit_slug( $slug ) {
		$slug = self::clean_id( $slug );
		if ( '' === $slug ) {
			return '';
		}
		if ( strlen( $slug ) > 40 ) {
			$slug = rtrim( substr( $slug, 0, 40 ), '-' );
		}
		return $slug;
	}

	/**
	 * Decoded metadata object, or null.
	 *
	 * @param array|string|null $metadata Raw metadata.
	 * @return array|null
	 */
	private static function metadata_array( $metadata ) {
		if ( is_array( $metadata ) ) {
			return $metadata;
		}
		if ( ! is_string( $metadata ) ) {
			return null;
		}
		if ( 0 === strncmp( $metadata, "\xEF\xBB\xBF", 3 ) ) {
			$metadata = substr( $metadata, 3 );
		}
		$decoded = json_decode( $metadata, true );
		return is_array( $decoded ) ? $decoded : null;
	}

	/**
	 * Metadata JSON that stays inside the extracted package.
	 *
	 * @param string $root Extracted directory.
	 * @param string $path Absolute file path.
	 * @return string
	 */
	private static function read_metadata_file( $root, $path ) {
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			return '';
		}
		$size = filesize( $path );
		if ( false === $size || $size < 1 || $size > 262144 ) {
			return '';
		}
		$real_root = realpath( $root );
		$real_file = realpath( $path );
		if ( false === $real_root || false === $real_file ) {
			return '';
		}
		$prefix = rtrim( str_replace( '\\', '/', $real_root ), '/' ) . '/';
		$file   = str_replace( '\\', '/', $real_file );
		if ( 0 !== strpos( $file, $prefix ) ) {
			return '';
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local package metadata. WP_Filesystem may prompt for FTP.
		$raw = file_get_contents( $path );
		return is_string( $raw ) ? $raw : '';
	}

	/**
	 * Relative files under a directory.
	 *
	 * @param string $root Absolute directory.
	 * @return string[]
	 */
	private static function list_rels( $root ) {
		$root = rtrim( (string) $root, '/\\' );
		$out  = array();
		if ( ! is_dir( $root ) ) {
			return $out;
		}
		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS )
		);
		foreach ( $iterator as $file ) {
			if ( ! $file->isFile() ) {
				continue;
			}
			$rel   = substr( $file->getPathname(), strlen( $root ) + 1 );
			$out[] = str_replace( '\\', '/', $rel );
		}
		return $out;
	}

	/**
	 * Whether every relative path passes strict path and extension allowlist checks.
	 *
	 * @param string[] $rels Relative paths.
	 * @return bool
	 */
	private static function rels_are_safe( array $rels ) {
		foreach ( $rels as $rel ) {
			if ( ! WPFonts_Zip_Guard::is_allowed_rel( $rel ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Pre-validate every ZIP entry before extraction (traversal, symlinks, whitelist ext, Zip Bomb).
	 *
	 * @param string $path Absolute path to candidate ZIP archive.
	 * @return true|WP_Error
	 */
	private static function validate_zip_before_extract( $path ) {
		return WPFonts_Zip_Guard::validate_archive( $path, self::MAX_FILES, self::MAX_BYTES );
	}
}
