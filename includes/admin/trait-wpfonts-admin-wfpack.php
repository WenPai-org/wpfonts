<?php
/**
 * WPFonts Admin helpers for wfpack/v1.2 notices, remote HTTPS install, lineage meta, and disk verify.
 *
 * Strictly uses `Wenpai_Admin_UI` helpers, 400 weight, and zero hardcoded colors.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Admin_Wfpack_Trait {

	/**
	 * Render status or specific wfpack error notice on 工具 → 字体包.
	 *
	 * @param string $note Query notice code (`wpfonts_pkg`).
	 * @return void
	 */
	private static function render_wfpack_notice( $note ) {
		if ( 'installed' === $note ) {
			self::notice( 'ok', __( '已安装。前台会加载本站这份字体样式，也会出现在全站样式里。', 'wpfonts' ) );
			return;
		}
		if ( 'reinstalled' === $note ) {
			self::notice( 'ok', __( '已替换本站这份字体。前台会加载新的样式。', 'wpfonts' ) );
			return;
		}
		if ( 'enabled' === $note ) {
			self::notice( 'ok', __( '前台会加载本站这份字体样式，也会出现在全站样式里。', 'wpfonts' ) );
			return;
		}
		if ( 'disabled' === $note ) {
			self::notice( 'info', __( '已停用。前台和全站样式不再使用这份字体，文件仍保留在本站。', 'wpfonts' ) );
			return;
		}
		if ( 'deleted' === $note ) {
			self::notice( 'ok', __( '已删除这份字体包。前台和全站样式不再使用它，本站文件也已移除。', 'wpfonts' ) );
			return;
		}
		if ( 'verified_ok' === $note ) {
			$msg = self::pull_verify_flash( __( '磁盘核验通过：签名有效，分片完整一致。', 'wpfonts' ) );
			self::notice( 'ok', $msg );
			return;
		}
		if ( 'verified_bad' === $note ) {
			$msg = self::pull_verify_flash( __( '磁盘核验未通过，请重新安装官方 .wfpack 字体包。', 'wpfonts' ) );
			self::notice( 'bad', $msg );
			return;
		}
		if ( '' === $note || 'noop' === $note ) {
			return;
		}
		$raw_code = self::query_key( 'wpfonts_err', '' );
		if ( '' !== $raw_code && class_exists( 'WPFonts_Wfpack_Errors', false ) ) {
			$raw_missing = isset( $_GET['wpfonts_missing'] ) ? wp_unslash( $_GET['wpfonts_missing'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$missing     = function_exists( 'absint' ) ? absint( $raw_missing ) : abs( (int) $raw_missing );
			self::notice( 'bad', WPFonts_Wfpack_Errors::message( $raw_code, $missing ) );
			return;
		}
		if ( class_exists( 'WPFonts_Wfpack_Errors', false ) ) {
			self::notice( 'bad', WPFonts_Wfpack_Errors::message( $note ) );
		} else {
			self::notice( 'bad', __( '暂时无法安装字体包，请上传文风官方 .wfpack 或兼容 .zip 字体包。', 'wpfonts' ) );
		}
	}

	/**
	 * Render official HTTPS URL server-side fetch form (bypasses PHP 2-8M upload caps).
	 *
	 * @return void
	 */
	private static function render_remote_install_zone() {
		echo Wenpai_Admin_UI::card_open_html(
			array(
				'title' => __( '官方链接拉取安装', 'wpfonts' ),
				'tip'   => __( '主机限制上传大小时，粘贴文风官方 HTTPS 字体包链接，由服务器直接拉取并离线验签安装。', 'wpfonts' ),
				'tile'  => false,
			)
		);
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'wpfonts_install_package_url' );
		echo '<input type="hidden" name="action" value="wpfonts_install_package_url">';
		echo '<div class="field wenpai-field--row">';
		echo '<label class="field-label" for="wpfonts-package-url">' . esc_html__( '字体包链接', 'wpfonts' ) . '</label>';
		echo '<div class="field-ctl">';
		echo '<input type="url" id="wpfonts-package-url" name="wpfonts_package_url" placeholder="https://cn.windfonts.com/fonts-packages/juzhen/pack/wenfeng-juzhen-1.0.0.wfpack" autocomplete="off" spellcheck="false" required>';
		echo '<p class="hint">' . esc_html__( '仅支持 wenfeng.org 与 cn/hk/en/jp.windfonts.com 的 HTTPS .wfpack 或 .zip 链接。', 'wpfonts' ) . '</p>';
		echo '</div></div>';
		echo Wenpai_Admin_UI::card_foot_html(
			array(
				'start'   => true,
				'meta'    => __( '拉取后在临时目录校验签名与分片，通过后原子替换。', 'wpfonts' ),
				'actions' => array(
					array(
						'label'   => __( '拉取并安装', 'wpfonts' ),
						'type'    => 'submit',
						'variant' => 'secondary',
					),
				),
			)
		);
		echo '</form>';
		echo Wenpai_Admin_UI::card_close_html();
	}

	/**
	 * Render subtle metadata strip (brand line, signature state, upstream lineage, WindType).
	 *
	 * @param array $package Package row.
	 * @return void
	 */
	private static function render_package_wfpack_meta( array $package ) {
		$bits  = array();
		$bline = isset( $package['brand_line'] ) ? (string) $package['brand_line'] : '';
		if ( 'windfonts_original' === $bline ) {
			$bits[] = __( '系列：', 'wpfonts' ) . __( '文风原创', 'wpfonts' );
		} elseif ( 'wenfengyun_series' === $bline ) {
			$bits[] = __( '系列：', 'wpfonts' ) . __( '文风云系列', 'wpfonts' );
		} elseif ( 'third_party_open' === $bline ) {
			$bits[] = __( '系列：', 'wpfonts' ) . __( '收录开源', 'wpfonts' );
		} elseif ( ! empty( $package['brand_line_label'] ) ) {
			$bits[] = __( '系列：', 'wpfonts' ) . (string) $package['brand_line_label'];
		}
		if ( ! empty( $package['version'] ) ) {
			$bits[] = __( '版本：', 'wpfonts' ) . (string) $package['version'];
		}
		$sig = isset( $package['sig_status'] ) ? (string) $package['sig_status'] : '';
		if ( 'verified' === $sig ) {
			$bits[] = __( '官方签名已核验', 'wpfonts' );
		} elseif ( 'sodium_missing' === $sig ) {
			$bits[] = __( '分片已核验（未启用 libsodium）', 'wpfonts' );
		} elseif ( 'legacy_unsigned' === $sig ) {
			$bits[] = __( '兼容旧版未签名包', 'wpfonts' );
		}
		if ( ! empty( $package['is_variable'] ) ) {
			$bits[] = __( '可变字体', 'wpfonts' );
		}
		if ( ! empty( $package['windtype_ready']['dark_antihalation'] ) || ! empty( $package['windtype_ready']['a11y_zero_reflow'] ) ) {
			$bits[] = __( '支持响应式排版护眼', 'wpfonts' );
		}
		if ( array() !== $bits ) {
			echo '<p class="meta wpfonts-wfpack-meta">' . esc_html( implode( ' · ', $bits ) ) . '</p>';
		}
		if ( 'wenfengyun_series' === $bline && ! empty( $package['upstream_lineage']['name'] ) ) {
			$up = $package['upstream_lineage'];
			$tx = sprintf(
				/* translators: 1: upstream name, 2: upstream version, 3: SPDX id. */
				__( '上游来源：%1$s %2$s（%3$s）', 'wpfonts' ),
				(string) $up['name'],
				isset( $up['version'] ) ? (string) $up['version'] : '',
				isset( $up['spdx'] ) ? (string) $up['spdx'] : ''
			);
			echo '<p class="meta wpfonts-wfpack-lineage">' . esc_html( $tx ) . '</p>';
		}
	}

	/**
	 * Render compact inline disk integrity verification button form inside the card header action bar.
	 *
	 * @param array $package Package row.
	 * @return void
	 */
	private static function render_package_verify_form( array $package ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="wpfonts-pkg-verify-form">';
		wp_nonce_field( 'wpfonts_package_verify' );
		echo '<input type="hidden" name="action" value="wpfonts_package_verify">';
		echo '<input type="hidden" name="id" value="' . esc_attr( $package['id'] ) . '">';
		echo '<button type="submit" class="btn btn-ghost btn-sm">' . esc_html__( '核验完整性', 'wpfonts' ) . '</button>';
		echo '</form>';
	}

	/**
	 * POST handler: download and install an official HTTPS `.wfpack` / `.zip` URL.
	 *
	 * @return void
	 */
	public static function install_package_url() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( '你没有权限做这件事。', 'wpfonts' ) );
		}
		check_admin_referer( 'wpfonts_install_package_url' );
		$url    = isset( $_POST['wpfonts_package_url'] ) ? trim( (string) wp_unslash( $_POST['wpfonts_package_url'] ) ) : '';
		$result = WPFonts_Packages::install_remote_url( $url );
		self::redirect_after_install( $result );
	}

	/**
	 * POST handler: re-verify one installed package on disk.
	 *
	 * @return void
	 */
	public static function verify_package() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( '你没有权限做这件事。', 'wpfonts' ) );
		}
		check_admin_referer( 'wpfonts_package_verify' );
		$id     = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
		$result = WPFonts_Packages::verify_installed( $id );
		$msg    = isset( $result['message'] ) ? (string) $result['message'] : '';
		if ( function_exists( 'get_current_user_id' ) && function_exists( 'set_transient' ) ) {
			$uid = (int) get_current_user_id();
			if ( $uid > 0 && '' !== $msg ) {
				set_transient( 'wpfonts_verify_msg_' . $uid, $msg, 60 );
			}
		}
		wp_safe_redirect(
			self::page_url(
				array(
					'tab'         => 'tools',
					'section'     => 'packages',
					'wpfonts_pkg' => ! empty( $result['ok'] ) ? 'verified_ok' : 'verified_bad',
				)
			)
		);
		exit;
	}

	/**
	 * Redirect helper preserving exact friendly wfpack error codes.
	 *
	 * @param array|\WP_Error $result Install return value.
	 * @return void
	 */
	private static function redirect_after_install( $result ) {
		$args = array(
			'tab'     => 'tools',
			'section' => 'packages',
		);
		if ( is_wp_error( $result ) ) {
			$code = WPFonts_Wfpack_Errors::normalize_code( $result->get_error_message() );
			$args['wpfonts_pkg'] = 'failed';
			$args['wpfonts_err'] = $code;
			$data                = method_exists( $result, 'get_error_data' ) ? $result->get_error_data() : array();
			if ( is_array( $data ) && isset( $data['missing'] ) && (int) $data['missing'] > 0 ) {
				$args['wpfonts_missing'] = (int) $data['missing'];
			}
		} elseif ( is_array( $result ) && isset( $result['action'] ) && 'reinstall' === $result['action'] ) {
			$args['wpfonts_pkg'] = 'reinstalled';
		} else {
			$args['wpfonts_pkg'] = 'installed';
		}
		wp_safe_redirect( self::page_url( $args ) );
		exit;
	}

	/**
	 * Read and clear one-shot verification flash notice for current user.
	 *
	 * @param string $fallback Default message.
	 * @return string
	 */
	private static function pull_verify_flash( $fallback ) {
		if ( function_exists( 'get_current_user_id' ) && function_exists( 'get_transient' ) && function_exists( 'delete_transient' ) ) {
			$uid = (int) get_current_user_id();
			if ( $uid > 0 ) {
				$key = 'wpfonts_verify_msg_' . $uid;
				$val = get_transient( $key );
				if ( is_string( $val ) && '' !== $val ) {
					delete_transient( $key );
					return $val;
				}
			}
		}
		return $fallback;
	}
}
