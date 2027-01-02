<?php
/**
 * WPFonts Packages enqueueing, health checks, installation, and lookup.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Packages_Install_Trait {

	/**
	 * Preview URL from the same metadata files install already trusts.
	 *
	 * @param string   $root Extracted or installed directory.
	 * @param string[] $rels Relative file paths.
	 * @return string
	 */
	private static function metadata_preview_from_directory( $root, array $rels ) {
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
		$reads = 0;
		foreach ( $found as $item ) {
			if ( 8 <= $reads ) {
				break;
			}
			++$reads;
			$raw = self::read_metadata_file( $root, $root . '/' . $item['rel'] );
			if ( '' === $raw ) {
				continue;
			}
			$url = self::preview_url_from_metadata( $raw );
			if ( '' !== $url ) {
				return $url;
			}
		}
		return '';
	}

	/**
	 * Enqueue enabled local stylesheets. Independent of the CDN switch.
	 *
	 * This is the whole local.css, including every unicode-range slice.
	 * The Font Library list is folded down to one face per weight. Glyphs
	 * still come from this file.
	 *
	 * @return void
	 */
	public static function enqueue_styles() {
		if ( ! function_exists( 'wp_upload_dir' ) || ! function_exists( 'wp_enqueue_style' ) ) {
			return;
		}
		$uploads = wp_upload_dir();
		if ( ! empty( $uploads['error'] ) ) {
			return;
		}
		$base = trailingslashit( $uploads['baseurl'] ) . 'wpfonts/packages/';
		foreach ( self::all() as $package ) {
			if ( empty( $package['enabled'] ) ) {
				continue;
			}
			$health = self::health( $package );
			if ( 'missing_css' === $health['code'] || 'no_woff2' === $health['code'] ) {
				continue;
			}
			$url = $base . $package['id'] . '/local.css';
			wp_enqueue_style( 'wpfonts-local-' . $package['id'], $url, array(), (string) $package['installed_at'] );
		}
	}

	/**
	 * Why a package would not load, in one Chinese sentence.
	 *
	 * unknown means the uploads directory could not be read. That is not
	 * reported as a broken package. A healthy package returns an empty reason.
	 *
	 * @param array $package Package row.
	 * @return array{code:string,reason:string}
	 */
	public static function health( array $package ) {
		$enabled = ! empty( $package['enabled'] );
		$id      = isset( $package['id'] ) ? self::clean_id( $package['id'] ) : '';
		$unknown = array(
			'code'   => 'unknown',
			'reason' => '',
		);
		if ( '' === $id || ! function_exists( 'wp_upload_dir' ) ) {
			return $unknown;
		}
		$uploads = wp_upload_dir();
		if ( ! is_array( $uploads ) || ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
			return $unknown;
		}
		$root = rtrim( (string) $uploads['basedir'], '/\\' ) . '/wpfonts/packages';
		$dir  = $root . '/' . $id;
		$path = $dir . '/local.css';
		if ( function_exists( 'wp_normalize_path' ) ) {
			$root = wp_normalize_path( $root );
			$dir  = wp_normalize_path( $dir );
			$path = wp_normalize_path( $path );
		}
		if ( 0 !== strpos( $path, $root . '/' ) ) {
			return $unknown;
		}
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			return self::health_result( 'missing_css', $enabled );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local package CSS. WP_Filesystem may prompt for FTP.
		$raw = file_get_contents( $path );
		if ( ! is_string( $raw ) || '' === $raw ) {
			return self::health_result( 'missing_css', $enabled );
		}
		if ( ! self::css_has_usable_woff2( $raw, $dir, $uploads, $id ) ) {
			return self::health_result( 'no_woff2', $enabled );
		}
		return array(
			'code'   => 'ok',
			'reason' => '',
		);
	}

	/**
	 * Enqueue every package stylesheet on the packages screen, including disabled ones.
	 *
	 * The specimen uses the package font-family. The stylesheet is the full
	 * local.css, so a sliced package still has every glyph the sample needs.
	 *
	 * @return void
	 */
	public static function enqueue_admin_previews() {
		if ( ! function_exists( 'wp_upload_dir' ) || ! function_exists( 'wp_enqueue_style' ) ) {
			return;
		}
		$uploads = wp_upload_dir();
		if ( ! empty( $uploads['error'] ) ) {
			return;
		}
		$base = trailingslashit( $uploads['baseurl'] ) . 'wpfonts/packages/';
		foreach ( self::all() as $package ) {
			$health = self::health( $package );
			if ( 'missing_css' === $health['code'] || 'no_woff2' === $health['code'] ) {
				continue;
			}
			$url = $base . $package['id'] . '/local.css';
			wp_enqueue_style( 'wpfonts-preview-' . $package['id'], $url, array(), (string) $package['installed_at'] );
		}
	}

	/**
	 * Install an uploaded zip from the packages screen.
	 *
	 * Caller must verify the nonce and manage_options first. The admin screen
	 * shows one sentence for every failure. Browser uploads stay here and still
	 * require a real HTTP upload. Disk installs use install_local_zip().
	 *
	 * @param array $file A $_FILES item. Keys: name, tmp_name, size, error.
	 * @return array|WP_Error Location passed to wpfonts_package_installed, or an error.
	 */
	public static function install_uploaded_file( array $file ) {
		$name = isset( $file['name'] ) ? sanitize_file_name( (string) $file['name'] ) : '';
		$tmp  = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
		$size = isset( $file['size'] ) ? (int) $file['size'] : 0;
		$err  = isset( $file['error'] ) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
		if ( UPLOAD_ERR_OK !== $err || '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			return new WP_Error( 'wpfonts_package', 'upload' );
		}
		if ( $size < 1 || $size > self::MAX_BYTES ) {
			return new WP_Error( 'wpfonts_package', 'size' );
		}
		if ( ! preg_match( '/\.(?:wfpack|zip)$/i', $name ) ) {
			return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::BAD_ARCHIVE );
		}
		return self::install_local_zip( $tmp, $name );
	}

	/**
	 * Install a zip that is already on disk.
	 *
	 * Same unpack, checks, and family normalize as a browser upload.
	 * is_uploaded_file() is not used. When that package id is already
	 * installed, the directory is replaced and the action is reinstall.
	 * The enabled flag is kept. wpfonts_package_installed runs once, after
	 * the directory and the package list both include the package.
	 *
	 * @param string $path Path to the zip. It does not have to be an HTTP upload.
	 * @param string $name File name used when the zip does not name a catalog family.
	 * @return array|WP_Error Location passed to wpfonts_package_installed, or an error.
	 */
	public static function install_local_zip( $path, $name ) {
		$path = (string) $path;
		$name = (string) $name;
		if ( '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
			return new WP_Error( 'wpfonts_package', 'missing' );
		}
		$size = filesize( $path );
		if ( false === $size || $size < 1 || $size > self::MAX_BYTES ) {
			return new WP_Error( 'wpfonts_package', 'size' );
		}
		if ( ! preg_match( '/\.(?:wfpack|zip)$/i', $name ) ) {
			return new WP_Error( 'wpfonts_package', 'type' );
		}
		if ( ! function_exists( 'wp_upload_dir' ) ) {
			return new WP_Error( 'wpfonts_package', 'uploads' );
		}
		$uploads = wp_upload_dir();
		if ( ! is_array( $uploads ) || ! empty( $uploads['error'] ) ) {
			return new WP_Error( 'wpfonts_package', 'uploads' );
		}
		if ( preg_match( '/\.wfpack$/i', $name ) || WPFonts_Wfpack_Verifier::archive_has_wfpack_manifest( $path ) ) {
			return self::install_wfpack_archive( $path, $name, $uploads );
		}

		$precheck = self::validate_zip_before_extract( $path );
		if ( is_wp_error( $precheck ) ) {
			return $precheck;
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		WP_Filesystem();
		global $wp_filesystem;
		if ( ! $wp_filesystem ) {
			return new WP_Error( 'wpfonts_package', 'filesystem' );
		}

		$root = trailingslashit( $uploads['basedir'] ) . 'wpfonts/packages';
		if ( ! wp_mkdir_p( $root ) ) {
			return new WP_Error( 'wpfonts_package', 'mkdir' );
		}
		$incoming = $root . '/.incoming-' . wp_generate_password( 12, false, false );
		if ( ! wp_mkdir_p( $incoming ) ) {
			return new WP_Error( 'wpfonts_package', 'mkdir' );
		}

		$unzipped = unzip_file( $path, $incoming );
		if ( is_wp_error( $unzipped ) ) {
			self::discard_incoming( $incoming );
			return new WP_Error( 'wpfonts_package', 'unzip' );
		}

		$rels = self::list_rels( $incoming );
		if ( count( $rels ) > self::MAX_FILES || ! self::rels_are_safe( $rels ) || ! self::has_woff2( $rels ) ) {
			self::discard_incoming( $incoming );
			return new WP_Error( 'wpfonts_package', 'contents' );
		}
		$css_rel = self::locate_stylesheet( $rels );
		if ( '' === $css_rel ) {
			self::discard_incoming( $incoming );
			return new WP_Error( 'wpfonts_package', 'css' );
		}
		$bytes = 0;
		foreach ( $rels as $rel ) {
			$bytes += (int) $wp_filesystem->size( $incoming . '/' . $rel );
			if ( $bytes > self::MAX_BYTES ) {
				self::discard_incoming( $incoming );
				return new WP_Error( 'wpfonts_package', 'size' );
			}
		}

		$existing = array();
		$previous = null;
		foreach ( self::all() as $package ) {
			$existing[] = $package['id'];
		}
		$raw = $wp_filesystem->get_contents( $incoming . '/' . $css_rel );
		if ( ! is_string( $raw ) || '' === $raw ) {
			self::discard_incoming( $incoming );
			return new WP_Error( 'wpfonts_package', 'read' );
		}
		$meta = self::metadata_from_directory( $incoming, $rels );
		$base = self::clean_id( self::package_slug_base( $name, $raw, $meta['token'] ) );
		if ( '' === $base ) {
			$base = 'package';
		}
		foreach ( self::all() as $package ) {
			if ( $package['id'] === $base ) {
				$previous = $package;
				break;
			}
		}
		if ( is_array( $previous ) ) {
			$slug   = $base;
			$action = 'reinstall';
		} else {
			$slug   = self::unique_slug( $base, $existing );
			$action = 'install';
		}
		$baseurl = trailingslashit( $uploads['baseurl'] ) . 'wpfonts/packages/' . $slug;
		if ( '' !== self::catalog_family( $base ) ) {
			$raw = self::rewrite_family_css( $raw, $slug );
		}
		$local = self::rewrite_css( $raw, $css_rel, $baseurl );
		if ( ! $wp_filesystem->put_contents( $incoming . '/local.css', $local, FS_CHMOD_FILE ) ) {
			self::discard_incoming( $incoming );
			return new WP_Error( 'wpfonts_package', 'write' );
		}

		$final = $root . '/' . $slug;
		if ( function_exists( 'wp_normalize_path' ) ) {
			$final = wp_normalize_path( $final );
		}
		if ( ! $wp_filesystem->move( $incoming, $final, true ) ) {
			self::discard_incoming( $incoming );
			return new WP_Error( 'wpfonts_package', 'move' );
		}

		$display = self::resolve_display_name(
			isset( $meta['name'] ) ? $meta['name'] : '',
			$slug,
			$local,
			$slug
		);
		if ( '' === $display ) {
			$display = $slug;
		}
		$family = self::family_from_css( $local );
		if ( '' === $family ) {
			$family = $slug;
		}
		$enabled = 1;
		if ( is_array( $previous ) ) {
			$enabled = empty( $previous['enabled'] ) ? 0 : 1;
		}
		$row      = array(
			'id'           => $slug,
			'name'         => $display,
			'family'       => $family,
			'enabled'      => $enabled,
			'installed_at' => time(),
			'format'       => 'legacy_zip',
			'sig_status'   => 'legacy_unsigned',
		);
		$packages = self::all();
		$written  = false;
		if ( 'reinstall' === $action ) {
			foreach ( $packages as $index => $package ) {
				if ( $package['id'] === $slug ) {
					$packages[ $index ] = $row;
					$written            = true;
					break;
				}
			}
		}
		if ( ! $written ) {
			$packages[] = $row;
		}
		update_option( self::OPTION, $packages, true );

		$files   = self::list_rels( $final );
		$payload = self::package_location( $action, $slug, $final, $files );
		/**
		 * Fires after a font package is installed or replaced.
		 *
		 * The directory and the package list both include this package.
		 * `files` may be an empty list. Listeners can read `dir`.
		 *
		 * @param array $package Package location. Keys: action, slug, package_id, dir, uploads_rel, local_css, files.
		 */
		do_action( 'wpfonts_package_installed', $payload );
		return $payload;
	}

	/**
	 * Enable or disable one package.
	 *
	 * @param string $id      Package id.
	 * @param bool   $enabled Whether it should load on the front.
	 * @return bool
	 */
	public static function set_enabled( $id, $enabled ) {
		$id       = self::clean_id( $id );
		$packages = self::all();
		$found    = false;
		foreach ( $packages as $index => $package ) {
			if ( $package['id'] === $id ) {
				$packages[ $index ]['enabled'] = $enabled ? 1 : 0;
				$found                         = true;
			}
		}
		if ( ! $found ) {
			return false;
		}
		update_option( self::OPTION, $packages, true );
		return true;
	}

	/**
	 * Package row for a slug or id, or null.
	 *
	 * The package id is the directory name under wpfonts/packages.
	 * A display name is not an id.
	 *
	 * @param string $slug_or_id Slug or package id.
	 * @return array<string, mixed>|null
	 */
	public static function find( $slug_or_id ) {
		$want = self::clean_id( $slug_or_id );
		if ( '' === $want ) {
			return null;
		}
		foreach ( self::all() as $package ) {
			if ( $package['id'] === $want ) {
				return $package;
			}
		}
		return null;
	}
}
