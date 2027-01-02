<?php
/**
 * Friendly error codes and messages for wfpack/v1.2 validation and installation.
 *
 * All messages avoid internal engineering jargon and match spec section 10.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WPFonts_Wfpack_Errors', false ) ) {

	/**
	 * Error code catalog for .wfpack and compatible .zip packages.
	 */
	final class WPFonts_Wfpack_Errors {

		const BAD_ARCHIVE        = 'WFPACK_BAD_ARCHIVE';
		const NOT_FONT_PACK      = 'WFPACK_NOT_FONT_PACK';
		const UNSAFE_FILE        = 'WFPACK_UNSAFE_FILE';
		const TOO_LARGE          = 'WFPACK_TOO_LARGE';
		const SIG_INVALID        = 'WFPACK_SIG_INVALID';
		const INCOMPLETE_SLICE   = 'WFPACK_INCOMPLETE_SLICE';
		const HASH_MISMATCH      = 'WFPACK_HASH_MISMATCH';
		const SECRET_REFUSED     = 'WFPACK_SECRET_REFUSED';
		const UNSUPPORTED_FORMAT = 'WFPACK_UNSUPPORTED_FORMAT';
		const REMOTE_BLOCKED     = 'WFPACK_REMOTE_BLOCKED';

		/**
		 * All canonical wfpack error codes.
		 *
		 * @return string[]
		 */
		public static function all_codes() {
			return array(
				self::BAD_ARCHIVE,
				self::NOT_FONT_PACK,
				self::UNSAFE_FILE,
				self::TOO_LARGE,
				self::SIG_INVALID,
				self::INCOMPLETE_SLICE,
				self::HASH_MISMATCH,
				self::SECRET_REFUSED,
				self::UNSUPPORTED_FORMAT,
				self::REMOTE_BLOCKED,
			);
		}

		/**
		 * Whether `$code` is one of the 10 canonical wfpack error codes.
		 *
		 * @param string $code Candidate code.
		 * @return bool
		 */
		public static function is_wfpack_code( $code ) {
			return in_array( strtoupper( trim( (string) $code ) ), self::all_codes(), true );
		}

		/**
		 * Normalize a raw WP_Error message/code into a query-safe canonical code.
		 *
		 * @param string $raw Raw error string from WP_Error.
		 * @return string
		 */
		public static function normalize_code( $raw ) {
			$upper = strtoupper( trim( (string) $raw ) );
			if ( self::is_wfpack_code( $upper ) ) {
				return $upper;
			}
			switch ( strtolower( trim( (string) $raw ) ) ) {
				case 'size':
					return self::TOO_LARGE;
				case 'type':
				case 'missing':
				case 'unzip':
				case 'upload':
					return self::BAD_ARCHIVE;
				case 'contents':
					return self::UNSAFE_FILE;
				case 'css':
				case 'read':
					return self::NOT_FONT_PACK;
				default:
					return 'failed';
			}
		}

		/**
		 * Return the human-readable Chinese error message for a code.
		 *
		 * @param string $code    Error code.
		 * @param int    $missing Optional missing slice count for incomplete packs.
		 * @return string
		 */
		public static function message( $code, $missing = 0 ) {
			$has_i18n = function_exists( '__' );
			$key      = strtoupper( trim( (string) $code ) );
			switch ( $key ) {
				case self::BAD_ARCHIVE:
					return $has_i18n ? __( '文件无法读取，请确认下载完整后重试。', 'wpfonts' ) : '文件无法读取，请确认下载完整后重试。';
				case self::NOT_FONT_PACK:
					return $has_i18n ? __( '这不是文风字体包，请勿上传主题、插件或其他压缩包。', 'wpfonts' ) : '这不是文风字体包，请勿上传主题、插件或其他压缩包。';
				case self::UNSAFE_FILE:
					return $has_i18n ? __( '压缩包内包含非字体文件或异常路径，出于安全原因已拒绝导入。', 'wpfonts' ) : '压缩包内包含非字体文件或异常路径，出于安全原因已拒绝导入。';
				case self::TOO_LARGE:
					return $has_i18n ? __( '字体包体积或文件数量超出限制，可改用「官方链接拉取安装」绕过主机上传限制。', 'wpfonts' ) : '字体包体积或文件数量超出限制，可改用「官方链接拉取安装」绕过主机上传限制。';
				case self::SIG_INVALID:
					return $has_i18n ? __( '官方签名校验未通过，该字体包可能已被修改，已停止安装。', 'wpfonts' ) : '官方签名校验未通过，该字体包可能已被修改，已停止安装。';
				case self::INCOMPLETE_SLICE:
					if ( $missing > 0 ) {
						$tpl = $has_i18n ? __( '字体包不完整（缺少 %d 个字体分片），请重新下载后再上传。', 'wpfonts' ) : '字体包不完整（缺少 %d 个字体分片），请重新下载后再上传。';
						return sprintf( $tpl, (int) $missing );
					}
					return $has_i18n ? __( '字体包不完整，请重新下载后再上传。', 'wpfonts' ) : '字体包不完整，请重新下载后再上传。';
				case self::HASH_MISMATCH:
					return $has_i18n ? __( '字体包校验未通过，部分文件可能已损坏，请重新下载。', 'wpfonts' ) : '字体包校验未通过，部分文件可能已损坏，请重新下载。';
				case self::SECRET_REFUSED:
					return $has_i18n ? __( '文件包含异常密钥字段，出于安全原因已拒绝导入。', 'wpfonts' ) : '文件包含异常密钥字段，出于安全原因已拒绝导入。';
				case self::UNSUPPORTED_FORMAT:
					return $has_i18n ? __( '当前插件版本较旧，无法读取新版字体包，请先更新文派字库插件。', 'wpfonts' ) : '当前插件版本较旧，无法读取新版字体包，请先更新文派字库插件。';
				case self::REMOTE_BLOCKED:
					return $has_i18n ? __( '仅支持从文风官方 HTTPS 链接直接拉取字体包。', 'wpfonts' ) : '仅支持从文风官方 HTTPS 链接直接拉取字体包。';
				default:
					return $has_i18n ? __( '暂时无法安装字体包，请上传文风官方 .wfpack 或兼容 .zip 字体包。', 'wpfonts' ) : '暂时无法安装字体包，请上传文风官方 .wfpack 或兼容 .zip 字体包。';
			}
		}

		/**
		 * Construct a standardized WP_Error carrying the canonical code and optional data.
		 *
		 * @param string $code   Canonical wfpack error code.
		 * @param array  $extra  Optional metadata (e.g. missing count or detail).
		 * @return \WP_Error
		 */
		public static function error( $code, array $extra = array() ) {
			$data = array_merge( array( 'wfpack_code' => (string) $code ), $extra );
			return new WP_Error( 'wpfonts_package', (string) $code, $data );
		}
	}
}
