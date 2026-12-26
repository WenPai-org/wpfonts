<?php
/**
 * WPFonts Admin local package UI and POST action handlers.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Admin_Packages_Actions_Trait {

	/**
	 * Overview row for on-site packages.
	 *
	 * @return void
	 */
	private static function render_local_row() {
		$presence = WPFonts_Packages::presence();
		$pill     = 'mute';
		$label    = __( '未安装', 'wpfonts' );
		$desc     = '';
		if ( 'active' === $presence ) {
			$pill  = 'ok';
			$label = __( '使用中', 'wpfonts' );
			$desc  = '';
		} elseif ( 'inactive' === $presence ) {
			$label = __( '已停用', 'wpfonts' );
			$desc  = '';
		}
		echo Wenpai_Admin_UI::row_html(
			array(
				'icon'       => 'download',
				'state'      => 'active' === $presence ? 'ok' : '',
				'title'      => __( '文风字体包', 'wpfonts' ),
				'tip'        => __( '上传文风已切好的字体包 zip，字体文件保存在本站，无需依赖远程 CDN。', 'wpfonts' ),
				'desc'       => $desc,
				'pill'       => array(
					'text'  => $label,
					'state' => $pill,
				),
				'right_html' => '<a class="btn btn-ghost btn-sm" href="' . esc_url( self::page_url( array( 'tab' => 'tools', 'section' => 'packages' ) ) ) . '">' . esc_html__( '字体包', 'wpfonts' ) . '</a>',
			)
		);
	}

	/**
	 * Packages body under 工具 → 字体包. Renders inside the tools stack.
	 *
	 * @return void
	 */
	private static function render_packages_body() {
		$note     = self::query_key( 'wpfonts_pkg', '' );
		$packages = WPFonts_Packages::all();
		echo '<div class="wenpai-stack">';
		if ( 'installed' === $note ) {
			self::notice( 'ok', __( '已安装。前台会加载本站这份字体样式，也会出现在全站样式里。', 'wpfonts' ) );
		} elseif ( 'reinstalled' === $note ) {
			self::notice( 'ok', __( '已替换本站这份字体。前台会加载新的样式。', 'wpfonts' ) );
		} elseif ( 'enabled' === $note ) {
			self::notice( 'ok', __( '前台会加载本站这份字体样式，也会出现在全站样式里。', 'wpfonts' ) );
		} elseif ( 'disabled' === $note ) {
			self::notice( 'info', __( '已停用。前台和全站样式不再使用这份字体，文件仍保留在本站。', 'wpfonts' ) );
		} elseif ( 'deleted' === $note ) {
			self::notice( 'ok', __( '已删除这份字体包。前台和全站样式不再使用它，本站文件也已移除。', 'wpfonts' ) );
		} elseif ( 'failed' === $note ) {
			self::notice( 'bad', __( '暂时无法安装字体包，请上传文风已切好的 zip（内含样式和 woff2）。', 'wpfonts' ) );
		}
		if ( array() === $packages ) {
			self::render_install_zone( true );
		} else {
			foreach ( $packages as $package ) {
				self::render_package_row( $package );
			}
			self::render_install_zone( false );
		}
		echo '</div>';
	}

	/**
	 * One drop zone. Choosing or dropping a zip submits immediately.
	 *
	 * @param bool $blank Empty state fills the zone. Otherwise a compact strip.
	 * @return void
	 */
	private static function render_install_zone( $blank ) {
		echo Wenpai_Admin_UI::card_open_html( array( 'attrs' => array( 'id' => 'wpfonts-install-zone' ) ) );
		echo '<form id="wpfonts-install-form" method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'wpfonts_install_package' );
		echo '<input type="hidden" name="action" value="wpfonts_install_package">';
		echo '<span class="wenpai-file" data-wenpai-file data-wenpai-file-local data-multiple="0" data-name="wpfonts_package" data-remove="' . esc_attr__( '移除', 'wpfonts' ) . '">';
		echo '<span class="wenpai-file__drop" role="button" tabindex="0" aria-label="' . esc_attr__( '拖入字体包 zip，或点击选择', 'wpfonts' ) . '">';
		self::icon( 'upload' );
		echo '<span>' . esc_html( $blank ? __( '把 zip 拖到这里，或点击选择文件', 'wpfonts' ) : __( '拖入 zip 安装，或点击选择', 'wpfonts' ) ) . '</span>';
		echo '<input type="file" class="wenpai-file__input" id="wpfonts-package-file" name="wpfonts_package" accept=".zip,application/zip" hidden>';
		echo '</span>';
		echo '<span class="wenpai-file__list"></span>';
		echo '</span>';
		if ( ! $blank ) {
			echo '<p class="meta wpfonts-install-note">' . esc_html__( '安装后由本站托管、直接加载。', 'wpfonts' ) . '</p>';
		}
		echo '<p class="meta" id="wpfonts-install-status" data-busy="' . esc_attr__( '正在安装', 'wpfonts' ) . '" hidden></p>';
		echo '</form>';
		echo Wenpai_Admin_UI::card_close_html();
	}

	/**
	 * One installed package.
	 *
	 * @param array $package Package row.
	 * @return void
	 */
	private static function render_package_row( array $package ) {
		$on = ! empty( $package['enabled'] );
		echo Wenpai_Admin_UI::card_open_html();
		ob_start();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'wpfonts_package_toggle' );
		echo '<input type="hidden" name="action" value="wpfonts_package_toggle">';
		echo '<input type="hidden" name="id" value="' . esc_attr( $package['id'] ) . '">';
		echo '<input type="hidden" name="enabled" value="' . esc_attr( $on ? '0' : '1' ) . '">';
		echo '<button type="submit" class="btn btn-secondary">' . esc_html( $on ? __( '停用', 'wpfonts' ) : __( '启用', 'wpfonts' ) ) . '</button>';
		echo '</form>';
		$wpfonts_toggle = (string) ob_get_clean();
		$health         = WPFonts_Packages::health( $package );
		echo Wenpai_Admin_UI::row_html(
			array(
				'icon'         => 'download',
				'state'        => $on ? 'ok' : '',
				'title'        => $package['name'],
				'desc'         => $health['reason'],
				'pill'         => array(
					'text'  => $on ? __( '使用中', 'wpfonts' ) : __( '已停用', 'wpfonts' ),
					'state' => $on ? 'ok' : 'mute',
				),
				'control_html' => $wpfonts_toggle,
			)
		);
		self::render_package_preview( $package );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'wpfonts_package_delete' );
		echo '<input type="hidden" name="action" value="wpfonts_package_delete">';
		echo '<input type="hidden" name="id" value="' . esc_attr( $package['id'] ) . '">';
		echo Wenpai_Admin_UI::gate_html(
			array(
				'name'  => 'wpfonts_delete_ack',
				'label' => __( '删除后本站不再提供这份字体。我已核对。', 'wpfonts' ),
			)
		);
		echo Wenpai_Admin_UI::card_foot_html(
			array(
				'start'   => true,
				'meta'    => __( '未勾选不能点。', 'wpfonts' ),
				'actions' => array(
					array( 'label' => __( '删除', 'wpfonts' ), 'type' => 'submit', 'variant' => 'danger', 'need_apply' => true, 'disabled' => true ),
				),
			)
		);
		echo '</form>';
		echo Wenpai_Admin_UI::card_close_html();
	}

	/**
	 * Card strip for one installed package.
	 *
	 * The detail screen shows cardPreviewUrl only (asset card, 1200×280).
	 * fontPreviewUrl stays on the specimen row and is not rendered here.
	 * Catalog choice cards also use the card strip. Font Library families
	 * stay on previewUrl. webp is printed first; the img carries the png
	 * sibling as data-fallback. A live pangram is only the fallback when
	 * the card image is missing. It is not painted on top of a CDN image.
	 *
	 * @param array $package Package row.
	 * @return void
	 */
	private static function render_package_preview( array $package ) {
		$family   = isset( $package['family'] ) ? (string) $package['family'] : '';
		$id       = isset( $package['id'] ) ? (string) $package['id'] : '';
		$name     = isset( $package['name'] ) ? (string) $package['name'] : $id;
		$declared = WPFonts_Packages::installed_css_family( $id );
		$plain    = WPFonts_Library::plain_family( '' !== $declared ? $declared : $family );
		$health   = WPFonts_Packages::health( $package );
		$ready    = '' !== $plain && 'ok' === $health['code'];
		$sliced   = class_exists( 'WPFonts_Library', false ) && WPFonts_Library::package_is_sliced( $id );
		$region   = 'cn';
		$image    = '';
		if ( class_exists( 'WPFonts_Settings', false ) ) {
			$saved  = WPFonts_Settings::get();
			$region = isset( $saved['region'] ) ? (string) $saved['region'] : 'cn';
		}
		if ( class_exists( 'WPFonts_Link', false ) ) {
			$spec  = WPFonts_Link::package_specimen_urls( $id, $region, $package );
			$image = isset( $spec['cardPreviewUrl'] ) ? (string) $spec['cardPreviewUrl'] : '';
		}
		$has_img = self::specimen_url_ok( $image );
		echo '<div class="wpfonts-preview"';
		if ( '' !== $plain ) {
			echo ' data-family="' . esc_attr( $plain ) . '"';
		}
		echo '>';
		if ( $sliced ) {
			echo '<p class="hint">' . esc_html__( '本包按字符切片托管，前台会自动按需加载；字体库里每个字重只显示一条即可。', 'wpfonts' ) . '</p>';
		}
		if ( 'unknown' === $health['code'] ) {
			$ready = '' !== $plain && self::package_css_ready( $id );
		}
		if ( $has_img ) {
			echo '<div class="wpfonts-specimen-wrap">';
			self::render_specimen_image( $image, $name );
		}
		if ( ! $ready ) {
			if ( ! $has_img ) {
				$reason = ( '' !== $health['reason'] ) ? $health['reason'] : __( '预览暂时不可用。', 'wpfonts' );
				echo '<p class="meta">' . esc_html( $reason ) . '</p>';
			}
			if ( $has_img ) {
				echo '</div>';
			}
			echo '</div>';
			return;
		}
		$style = self::glyph_family_style( $plain );
		echo '<div class="wpfonts-specimen-fallback"';
		if ( $has_img ) {
			echo ' hidden';
		}
		echo '>';
		echo '<p class="meta">' . esc_html__( '字形预览', 'wpfonts' ) . '</p>';
		echo '<div class="wpfonts-glyph" style="' . esc_attr( $style ) . '">';
		echo '<p class="wpfonts-preview-zh">' . esc_html__( '永和九年，岁在癸丑。暮春之初，会于会稽山阴之兰亭。', 'wpfonts' ) . '</p>';
		echo '<p class="wpfonts-preview-en">The quick brown fox jumps over the lazy dog.</p>';
		echo '<p class="wpfonts-preview-num">0123456789</p>';
		echo '</div></div>';
		if ( $has_img ) {
			echo '</div>';
		}
		echo '</div>';
	}

	/**
	 * Whether this package's local.css can be read. Unknown hosts still preview.
	 *
	 * @param string $id Package id.
	 * @return bool
	 */
	private static function package_css_ready( $id ) {
		if ( ! function_exists( 'wp_upload_dir' ) ) {
			return true;
		}
		$uploads = wp_upload_dir();
		if ( ! empty( $uploads['error'] ) ) {
			return false;
		}
		$path = trailingslashit( $uploads['basedir'] ) . 'wpfonts/packages/' . $id . '/local.css';
		return is_readable( $path );
	}

	/**
	 * Install a zip from the packages screen.
	 *
	 * @return void
	 */
	public static function install_package() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( '你没有权限做这件事。', 'wpfonts' ) );
		}
		check_admin_referer( 'wpfonts_install_package' );
		$file = array();
		if ( isset( $_FILES['wpfonts_package'] ) && is_array( $_FILES['wpfonts_package'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- install_uploaded_file() checks each upload field.
			$file = wp_unslash( $_FILES['wpfonts_package'] );
		}
		$result = WPFonts_Packages::install_uploaded_file( $file );
		if ( is_wp_error( $result ) ) {
			$code = 'failed';
		} elseif ( is_array( $result ) && isset( $result['action'] ) && 'reinstall' === $result['action'] ) {
			$code = 'reinstalled';
		} else {
			$code = 'installed';
		}
		wp_safe_redirect(
			self::page_url(
				array(
					'tab'         => 'tools',
					'section'     => 'packages',
					'wpfonts_pkg' => $code,
				)
			)
		);
		exit;
	}

	/**
	 * Enable or disable a package.
	 *
	 * @return void
	 */
	public static function toggle_package() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( '你没有权限做这件事。', 'wpfonts' ) );
		}
		check_admin_referer( 'wpfonts_package_toggle' );
		$id      = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
		$enabled = isset( $_POST['enabled'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['enabled'] ) );
		WPFonts_Packages::set_enabled( $id, $enabled );
		wp_safe_redirect(
			self::page_url(
				array(
					'tab'         => 'tools',
					'section'     => 'packages',
					'wpfonts_pkg' => $enabled ? 'enabled' : 'disabled',
				)
			)
		);
		exit;
	}

	/**
	 * Delete a package. The screen checkbox must be posted with the nonce.
	 *
	 * @return void
	 */
	public static function delete_package() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( '你没有权限做这件事。', 'wpfonts' ) );
		}
		check_admin_referer( 'wpfonts_package_delete' );
		$ack = isset( $_POST['wpfonts_delete_ack'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['wpfonts_delete_ack'] ) );
		$code = 'noop';
		if ( $ack ) {
			$id   = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
			$gone = WPFonts_Packages::delete( $id );
			$code = $gone ? 'deleted' : 'noop';
		}
		wp_safe_redirect(
			self::page_url(
				array(
					'tab'         => 'tools',
					'section'     => 'packages',
					'wpfonts_pkg' => $code,
				)
			)
		);
		exit;
	}

	/**
	 * Download enabled package metadata and confirmed cloud faces.
	 *
	 * The API key is not part of the document.
	 *
	 * @return void
	 */
	public static function export_migration() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( '你没有权限做这件事。', 'wpfonts' ) );
		}
		check_admin_referer( 'wpfonts_export' );
		$payload = WPFonts_Transfer::export_json();
		if ( '' === $payload ) {
			wp_safe_redirect(
				self::page_url(
					array(
						'tab'          => 'tools',
						'section'      => 'migration',
						'wpfonts_xfer' => 'invalid',
					)
				)
			);
			exit;
		}
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="wpfonts-migration.json"' );
		echo $payload; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON file download. Secret fields are stripped before encode.
		exit;
	}

	/**
	 * Import a migration file. A file that contains a key is refused.
	 *
	 * @return void
	 */
	public static function import_migration() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( '你没有权限做这件事。', 'wpfonts' ) );
		}
		check_admin_referer( 'wpfonts_import' );
		$ack = isset( $_POST['wpfonts_import_ack'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['wpfonts_import_ack'] ) );
		if ( ! $ack ) {
			wp_safe_redirect(
				self::page_url(
					array(
						'tab'          => 'tools',
						'section'      => 'migration',
						'wpfonts_xfer' => 'invalid',
					)
				)
			);
			exit;
		}
		$file = array();
		if ( isset( $_FILES['wpfonts_import'] ) && is_array( $_FILES['wpfonts_import'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The upload is read as JSON and then validated.
			$file = wp_unslash( $_FILES['wpfonts_import'] );
		}
		$tmp  = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
		$err  = isset( $file['error'] ) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
		$size = isset( $file['size'] ) ? (int) $file['size'] : 0;
		$code = 'empty';
		if ( UPLOAD_ERR_OK === $err && '' !== $tmp && $size > 0 && $size <= 524288 && is_uploaded_file( $tmp ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- One uploaded JSON file, size-capped above.
			$raw    = file_get_contents( $tmp );
			$result = WPFonts_Transfer::import_json( is_string( $raw ) ? $raw : '' );
			$code   = isset( $result['code'] ) ? (string) $result['code'] : 'invalid';
			if ( 'imported' === $code && isset( $result['message'] ) && function_exists( 'get_current_user_id' ) && function_exists( 'set_transient' ) ) {
				$user = (int) get_current_user_id();
				if ( $user > 0 ) {
					set_transient( 'wpfonts_xfer_' . $user, (string) $result['message'], 60 );
				}
			}
		}
		if ( ! in_array( $code, array( 'imported', 'refused', 'invalid', 'empty' ), true ) ) {
			$code = 'invalid';
		}
		wp_safe_redirect(
			self::page_url(
				array(
					'tab'          => 'tools',
					'section'      => 'migration',
					'wpfonts_xfer' => $code,
				)
			)
		);
		exit;
	}
}
