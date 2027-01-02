<?php
/**
 * WP-CLI commands for on-site font packages and locale font recommendations.
 *
 * Command groups are `wp fonts package …` and `wp fonts recommend`.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Install, delete, list font packages, and inspect locale recommendations from WP-CLI.
 */
class WPFonts_CLI {

	/**
	 * Install a font package from a local `.wfpack` / `.zip` path or an official HTTPS URL.
	 *
	 * ## OPTIONS
	 *
	 * <path-or-url>
	 * : Path to a local `.wfpack` / `.zip` file, or an official HTTPS URL.
	 *
	 * ## EXAMPLES
	 *
	 *     wp fonts package install /path/to/wenfeng-juzhen-1.0.0.wfpack
	 *     wp fonts package install https://cn.windfonts.com/fonts-packages/juzhen/pack/wenfeng-juzhen-1.0.0.wfpack
	 *
	 * @param string[] $args       Positional arguments. First is the path or HTTPS URL.
	 * @param array    $assoc_args Associative arguments. Unused.
	 * @return void
	 */
	public function install( $args, $assoc_args ) {
		unset( $assoc_args );
		$target = isset( $args[0] ) ? trim( (string) $args[0] ) : '';
		if ( '' === $target ) {
			WP_CLI::error( __( '请提供 .wfpack/.zip 文件路径或官方 HTTPS 链接。', 'wpfonts' ) );
		}
		if ( 1 === preg_match( '#^https?://#i', $target ) ) {
			$result = WPFonts_Packages::install_remote_url( $target );
		} else {
			if ( ! is_file( $target ) || ! is_readable( $target ) ) {
				WP_CLI::error( __( '找不到这个字体包文件。', 'wpfonts' ) );
			}
			$name   = function_exists( 'sanitize_file_name' ) ? sanitize_file_name( basename( $target ) ) : basename( $target );
			$result = WPFonts_Packages::install_local_zip( $target, $name );
		}
		if ( is_wp_error( $result ) ) {
			$data    = method_exists( $result, 'get_error_data' ) ? $result->get_error_data() : array();
			$missing = is_array( $data ) && isset( $data['missing'] ) ? (int) $data['missing'] : 0;
			WP_CLI::error( self::failure_message( $result->get_error_message(), $missing ) );
		}
		$id = '';
		if ( is_array( $result ) && isset( $result['package_id'] ) ) {
			$id = (string) $result['package_id'];
		}
		if ( is_array( $result ) && isset( $result['action'] ) && 'reinstall' === $result['action'] ) {
			/* translators: %s: package id */
			WP_CLI::success( sprintf( __( '已替换 %s。', 'wpfonts' ), $id ) );
			return;
		}
		/* translators: %s: package id */
		WP_CLI::success( sprintf( __( '已安装 %s。', 'wpfonts' ), $id ) );
	}

	/**
	 * Verify integrity and Ed25519 signature of installed font package(s) on disk.
	 *
	 * ## OPTIONS
	 *
	 * [<slug>]
	 * : Optional package slug or id to check; omits to verify all installed packages.
	 *
	 * [--format=<format>]
	 * : Output format (`table`, `json`, `csv`, `yaml`).
	 *
	 * @param string[] $args       Positional arguments.
	 * @param array    $assoc_args Associative arguments.
	 * @return void
	 */
	public function verify( $args, $assoc_args ) {
		$slug   = isset( $args[0] ) ? trim( (string) $args[0] ) : '';
		$rows   = array();
		$failed = false;
		if ( '' !== $slug ) {
			$res    = WPFonts_Packages::verify_installed( $slug );
			$rows[] = array(
				'id'             => $res['id'],
				'status'         => ! empty( $res['ok'] ) ? 'ok' : 'fail',
				'code'           => $res['code'],
				'sig_status'     => $res['sig_status'],
				'slices_checked' => (string) $res['slices_checked'],
				'message'        => $res['message'],
			);
			$failed = empty( $res['ok'] );
		} else {
			foreach ( WPFonts_Packages::verify_all_installed() as $res ) {
				$rows[] = array(
					'id'             => $res['id'],
					'status'         => ! empty( $res['ok'] ) ? 'ok' : 'fail',
					'code'           => $res['code'],
					'sig_status'     => $res['sig_status'],
					'slices_checked' => (string) $res['slices_checked'],
					'message'        => $res['message'],
				);
				if ( empty( $res['ok'] ) ) {
					$failed = true;
				}
			}
		}
		$format = isset( $assoc_args['format'] ) && is_string( $assoc_args['format'] ) ? $assoc_args['format'] : 'table';
		if ( array() === $rows && 'table' === $format ) {
			WP_CLI::log( __( '还没有字体包。', 'wpfonts' ) );
			return;
		}
		\WP_CLI\Utils\format_items( $format, $rows, array( 'id', 'status', 'code', 'sig_status', 'slices_checked', 'message' ) );
		if ( $failed ) {
			WP_CLI::error( __( '部分字体包完整性核验未通过。', 'wpfonts' ) );
		}
	}

	/**
	 * Delete one font package by its slug or id.
	 *
	 * ## OPTIONS
	 *
	 * <slug-or-id>
	 * : Package slug or id.
	 *
	 * ## EXAMPLES
	 *
	 *     wp fonts package delete <slug-or-id>
	 *
	 * @param string[] $args       Positional arguments. First is the slug or id.
	 * @param array    $assoc_args Associative arguments. Unused.
	 * @return void
	 */
	public function delete( $args, $assoc_args ) {
		unset( $assoc_args );
		$slug    = isset( $args[0] ) ? (string) $args[0] : '';
		$package = WPFonts_Packages::find( $slug );
		if ( ! is_array( $package ) ) {
			WP_CLI::error( __( '没有这个字体包。', 'wpfonts' ) );
		}
		$id = isset( $package['id'] ) ? (string) $package['id'] : '';
		if ( ! WPFonts_Packages::delete( $id ) ) {
			WP_CLI::error( __( '没能删除这个字体包。', 'wpfonts' ) );
		}
		/* translators: %s: package id */
		WP_CLI::success( sprintf( __( '已删除 %s。', 'wpfonts' ), $id ) );
	}

	/**
	 * List installed font packages.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Render output in a particular format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 *   - yaml
	 *   - ids
	 *   - count
	 * ---
	 *
	 * @subcommand list
	 *
	 * @param string[] $args       Positional arguments. Unused.
	 * @param array    $assoc_args Associative arguments. Accepts --format.
	 * @return void
	 */
	public function list_packages( $args, $assoc_args ) {
		unset( $args );
		$items = array();
		foreach ( WPFonts_Packages::all() as $package ) {
			$items[] = array(
				'id'           => $package['id'],
				'name'         => $package['name'],
				'family'       => $package['family'],
				'enabled'      => empty( $package['enabled'] ) ? '0' : '1',
				'installed_at' => (string) $package['installed_at'],
			);
		}
		$format = 'table';
		if ( isset( $assoc_args['format'] ) && is_string( $assoc_args['format'] ) && '' !== $assoc_args['format'] ) {
			$format = $assoc_args['format'];
		}
		if ( array() === $items && 'table' === $format ) {
			WP_CLI::log( __( '还没有字体包。', 'wpfonts' ) );
			return;
		}
		\WP_CLI\Utils\format_items( $format, $items, array( 'id', 'name', 'family', 'enabled', 'installed_at' ) );
	}

	/**
	 * Recommend the locale-matched Source Han Sans token without modifying saved settings.
	 *
	 * ## OPTIONS
	 *
	 * [--locale=<locale>]
	 * : Optional WordPress locale to evaluate (defaults to site locale).
	 *
	 * [--format=<format>]
	 * : Render output in table, json, csv, or yaml.
	 *
	 * @param string[] $args       Positional arguments. Unused.
	 * @param array    $assoc_args Associative arguments.
	 * @return void
	 */
	public function recommend( $args, $assoc_args ) {
		unset( $args );
		$locale = isset( $assoc_args['locale'] ) ? (string) $assoc_args['locale'] : '';
		$advice = WPFonts_Health::locale_check( null, $locale );
		$format = isset( $assoc_args['format'] ) && is_string( $assoc_args['format'] ) ? $assoc_args['format'] : 'table';
		\WP_CLI\Utils\format_items(
			$format,
			array( $advice ),
			array( 'locale', 'recommended', 'label', 'status', 'message' )
		);
	}

	/**
	 * One sentence for a package install failure code.
	 *
	 * @param string $code Machine code from WP_Error.
	 * @return string
	 */
	private static function failure_message( $code, $missing = 0 ) {
		if ( class_exists( 'WPFonts_Wfpack_Errors', false ) ) {
			$norm = WPFonts_Wfpack_Errors::normalize_code( (string) $code );
			if ( WPFonts_Wfpack_Errors::is_wfpack_code( $norm ) ) {
				return WPFonts_Wfpack_Errors::message( $norm, $missing );
			}
		}
		switch ( (string) $code ) {
			case 'size':
				return __( '这个 zip 太大，或是空的。', 'wpfonts' );
			case 'type':
				return __( '请提供 .zip 文件。', 'wpfonts' );
			case 'uploads':
				return __( '读不到上传目录。', 'wpfonts' );
			case 'filesystem':
				return __( '现在写不了文件。', 'wpfonts' );
			case 'mkdir':
				return __( '建不了字体包目录。', 'wpfonts' );
			case 'unzip':
				return __( '解不开这个 zip。', 'wpfonts' );
			case 'contents':
				return __( '包里需要有 woff2，并且不能有脚本文件。', 'wpfonts' );
			case 'css':
				return __( '包里需要一份样式。', 'wpfonts' );
			case 'missing':
			case 'read':
				return __( '找不到这个 zip，或读不到包里的样式。', 'wpfonts' );
			case 'write':
				return __( '写不了本站样式。', 'wpfonts' );
			case 'move':
				return __( '没能把字体包放到上传目录。', 'wpfonts' );
			default:
				return __( '装不上。请用文风已切好的 zip（内含样式和 woff2）。', 'wpfonts' );
		}
	}
}

WP_CLI::add_command( 'fonts package', 'WPFonts_CLI' );
WP_CLI::add_command( 'fonts recommend', array( 'WPFonts_CLI', 'recommend' ) );
