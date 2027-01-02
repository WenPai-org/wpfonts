<?php
/**
 * WPFonts wfpack/v1.2 installation, disk verification, remote fetch, and WindType linkage trait.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Packages_Wfpack_Trait {

	/**
	 * Install an official HTTPS `.wfpack` or `.zip` URL directly on the server.
	 *
	 * @param string $url Official HTTPS package URL.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function install_remote_url( $url ) {
		return WPFonts_Wfpack_Remote::download_and_install( $url );
	}

	/**
	 * Install a verified `.wfpack` (or manifest-bearing `.zip`) archive atomically.
	 *
	 * @param string $path    Archive path on disk.
	 * @param string $name    Original file name.
	 * @param array  $uploads wp_upload_dir() output.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function install_wfpack_archive( $path, $name, array $uploads ) {
		unset( $name );
		require_once ABSPATH . 'wp-admin/includes/file.php';
		WP_Filesystem();
		global $wp_filesystem;
		if ( ! $wp_filesystem ) {
			return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::BAD_ARCHIVE );
		}

		$root = trailingslashit( $uploads['basedir'] ) . 'wpfonts/packages';
		if ( ! wp_mkdir_p( $root ) ) {
			return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::BAD_ARCHIVE );
		}
		$incoming = $root . '/.incoming-' . wp_generate_password( 12, false, false );
		if ( ! wp_mkdir_p( $incoming ) ) {
			return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::BAD_ARCHIVE );
		}

		$verified = WPFonts_Wfpack_Verifier::inspect_and_extract( $path, $incoming );
		if ( is_wp_error( $verified ) ) {
			self::discard_incoming( $incoming );
			return $verified;
		}

		$meta = $verified['metadata'];
		$base = self::clean_id( '' !== $meta['catalog_token'] ? $meta['catalog_token'] : self::package_slug_base( 'package.wfpack', $verified['css_text'], '' ) );
		if ( '' === $base ) {
			$base = 'package';
		}

		$existing = array();
		$previous = null;
		foreach ( self::all() as $package ) {
			$existing[] = $package['id'];
			if ( $package['id'] === $base ) {
				$previous = $package;
			}
		}
		$slug    = is_array( $previous ) ? $base : self::unique_slug( $base, $existing );
		$action  = is_array( $previous ) ? 'reinstall' : 'install';
		$baseurl = trailingslashit( $uploads['baseurl'] ) . 'wpfonts/packages/' . $slug;
		$raw_css = '' !== self::catalog_family( $base ) ? self::rewrite_family_css( $verified['css_text'], $slug ) : $verified['css_text'];
		$local   = self::rewrite_css( $raw_css, $verified['css_rel'], $baseurl );
		if ( ! $wp_filesystem->put_contents( $incoming . '/local.css', $local, FS_CHMOD_FILE ) ) {
			self::discard_incoming( $incoming );
			return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::BAD_ARCHIVE );
		}

		$final = $root . '/' . $slug;
		if ( function_exists( 'wp_normalize_path' ) ) {
			$final = wp_normalize_path( $final );
		}
		if ( ! $wp_filesystem->move( $incoming, $final, true ) ) {
			self::discard_incoming( $incoming );
			return WPFonts_Wfpack_Errors::error( WPFonts_Wfpack_Errors::BAD_ARCHIVE );
		}

		$display = self::resolve_display_name( $meta['display_zh'], $slug, $local, $slug, $meta['brand_line'] );
		if ( '' === $display ) {
			$display = $slug;
		}
		$family  = self::family_from_css( $local );
		$enabled = is_array( $previous ) ? ( empty( $previous['enabled'] ) ? 0 : 1 ) : 1;
		$row     = array(
			'id'               => $slug,
			'name'             => $display,
			'family'           => '' !== $family ? $family : $slug,
			'enabled'          => $enabled,
			'installed_at'     => time(),
			'format'           => $meta['format'],
			'spec_revision'    => $meta['spec_revision'],
			'version'          => $meta['version'],
			'pack_sha256'      => $meta['pack_sha256'],
			'merkle_root'      => $meta['merkle_root'],
			'issuer_domain'    => $meta['issuer_domain'],
			'brand_line'       => $meta['brand_line'],
			'brand_line_label' => $meta['brand_line_label'],
			'upstream_lineage' => $meta['upstream_lineage'],
			'is_variable'      => $meta['is_variable'],
			'axes'             => $meta['axes'],
			'pinned_axes'      => $meta['pinned_axes'],
			'metric_override'  => $meta['metric_override'],
			'windtype_ready'   => $meta['windtype_ready'],
			'sig_status'       => $meta['sig_status'],
			'signer_key_id'    => $meta['signer_key_id'],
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
		if ( '' !== $verified['sig_message'] ) {
			$payload['sig_notice'] = $verified['sig_message'];
		}
		do_action( 'wpfonts_package_installed', $payload );
		return $payload;
	}

	/**
	 * Verify one installed package directory on disk.
	 *
	 * @param string $id Package id.
	 * @return array{ok:bool,code:string,message:string,sig_status:string,slices_checked:int,id:string}
	 */
	public static function verify_installed( $id ) {
		$id      = self::clean_id( $id );
		$package = self::find( $id );
		if ( ! is_array( $package ) || ! function_exists( 'wp_upload_dir' ) ) {
			return array( 'id' => $id, 'ok' => false, 'code' => WPFonts_Wfpack_Errors::BAD_ARCHIVE, 'message' => '没有找到这个字体包。', 'sig_status' => 'missing', 'slices_checked' => 0 );
		}
		$uploads = wp_upload_dir();
		if ( ! is_array( $uploads ) || ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
			return array( 'id' => $id, 'ok' => false, 'code' => WPFonts_Wfpack_Errors::BAD_ARCHIVE, 'message' => '读不到上传目录。', 'sig_status' => 'unknown', 'slices_checked' => 0 );
		}
		$dir = rtrim( str_replace( '\\', '/', (string) $uploads['basedir'] ), '/' ) . '/wpfonts/packages/' . $id;
		$res = WPFonts_Wfpack_Verifier::verify_installed_dir( $dir );
		$res['id'] = $id;
		return $res;
	}

	/**
	 * Verify every installed package on disk.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function verify_all_installed() {
		$out = array();
		foreach ( self::all() as $package ) {
			$id         = (string) $package['id'];
			$out[ $id ] = self::verify_installed( $id );
		}
		return $out;
	}

	/**
	 * Aggregate WindType capabilities declared by currently enabled installed `.wfpack` packages.
	 *
	 * @return array{dark_antihalation:bool,a11y_zero_reflow:bool}
	 */
	public static function active_windtype_capabilities() {
		$caps = array(
			'dark_antihalation' => false,
			'a11y_zero_reflow'  => false,
		);
		foreach ( self::all() as $package ) {
			if ( empty( $package['enabled'] ) ) {
				continue;
			}
			$wt = isset( $package['windtype_ready'] ) && is_array( $package['windtype_ready'] ) ? $package['windtype_ready'] : array();
			if ( ! empty( $wt['dark_antihalation'] ) ) {
				$caps['dark_antihalation'] = true;
			}
			if ( ! empty( $wt['a11y_zero_reflow'] ) ) {
				$caps['a11y_zero_reflow'] = true;
			}
		}
		return $caps;
	}

	/**
	 * Build secret-free summary of installed `.wfpack` and legacy packages for Abilities API.
	 *
	 * @return array<string, mixed>
	 */
	public static function status_summary() {
		$rows     = self::all();
		$wfpack   = 0;
		$verified = 0;
		$brands   = array();
		foreach ( $rows as $row ) {
			if ( isset( $row['format'] ) && 0 === strpos( (string) $row['format'], 'wfpack/v1' ) ) {
				++$wfpack;
			}
			if ( isset( $row['sig_status'] ) && 'verified' === (string) $row['sig_status'] ) {
				++$verified;
			}
			if ( ! empty( $row['brand_line'] ) ) {
				$b            = (string) $row['brand_line'];
				$brands[ $b ] = isset( $brands[ $b ] ) ? $brands[ $b ] + 1 : 1;
			}
		}
		return array(
			'total'          => count( $rows ),
			'wfpack_count'   => $wfpack,
			'verified_count' => $verified,
			'brand_lines'    => $brands,
			'windtype_ready' => self::active_windtype_capabilities(),
		);
	}

	/**
	 * Partition relative file paths into public static render assets (.css/.woff2) vs local attestation files.
	 *
	 * @param string[] $files Clean relative file paths.
	 * @return array{public:string[],attestation:string[]}
	 */
	private static function partition_package_files( array $files ) {
		$pub = array();
		$att = array();
		foreach ( $files as $rel ) {
			$ext = strtolower( pathinfo( $rel, PATHINFO_EXTENSION ) );
			if ( 'css' === $ext || 'woff2' === $ext ) {
				$pub[] = $rel;
			} else {
				$att[] = $rel;
			}
		}
		return array(
			'public'      => $pub,
			'attestation' => $att,
		);
	}
}
