<?php
/**
 * WPFonts Admin help, banners, notices, system fonts, CJK fallback, and migration UI.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Admin_Notices_CJK_Trait {

	/**
	 * Help. Not a fourth tab.
	 *
	 * @return void
	 */
	private static function render_help() {
		$display = self::suite_display();
		$wl      = ! empty( $display['whitelabel'] ) || ! empty( $display['hide_links'] );
		$groups  = array(
			array(
				'icon'  => 'info',
				'title' => __( '排版与系统字体', 'wpfonts' ),
				'open'  => true,
				'steps' => array(
					array( 'title' => __( '编辑器与排版', 'wpfonts' ), 'body' => __( '侧栏里的「文派字库」作用于当前区块。已启用的文风字体包和已确认的文风云会进入全站样式，可在外观 → 样式 → 排版里选用。', 'wpfonts' ) ),
					array( 'title' => __( '中文', 'wpfonts' ), 'body' => __( '未指定中文回退时，站点使用系统中文。安装文风字体包或开启文风云后，可在设置里指定正文、标题和中文回退。', 'wpfonts' ) ),
					array( 'title' => __( '系统字体', 'wpfonts' ), 'body' => __( '打开即用。字体库里的「系统 · 中文」「系统 · 英文」「系统 · 日文」「系统 · 韩文」默认可用，前台直接使用设备字体。', 'wpfonts' ) ),
				),
			),
			array(
				'icon'  => 'cloud',
				'title' => __( '文风云与本地字体包', 'wpfonts' ),
				'steps' => array(
					array( 'title' => __( '文风云', 'wpfonts' ), 'body' => __( '默认关闭。开启并保存后，每条已确认的文风云字体各加一条样式链接，可选中国大陆、中国香港、国际、日本或已绑定的企业自定义域名。网页中不会出现 API Key。', 'wpfonts' ) ),
					array( 'title' => __( '文风字体包', 'wpfonts' ), 'body' => __( '安装文风已切好的字体包，文件保存在本站，由本站直接加载。', 'wpfonts' ) ),
					array( 'title' => __( '字体目录', 'wpfonts' ), 'body' => __( '目录保存在本站，每月自动更新一次；在设置里也可手动刷新。选中的字体会写入字体名。', 'wpfonts' ) ),
					array( 'title' => __( '使用范围', 'wpfonts' ), 'body' => __( '字体切分在文风侧完成，主题文件无需改动。已启用的文风字体包和确认能打开的文风云会出现在全站样式里；卸载插件时不删除全站样式。', 'wpfonts' ) ),
				),
			),
		);

		Wenpai_Admin_Shell::page_head( __( '帮助', 'wpfonts' ) );
		echo '<div class="wenpai-stack">';

		if ( class_exists( 'Wenpai_Admin_UI', false ) && method_exists( 'Wenpai_Admin_UI', 'help_page_html' ) ) {
			$diag_map   = self::filter_site_diagnostics( array() );
			$entry      = isset( $diag_map['wpfonts'] ) && is_array( $diag_map['wpfonts'] ) ? $diag_map['wpfonts'] : array();
			$diag_items = array();
			$copy_lines = array( '### ' . ( isset( $entry['label'] ) ? (string) $entry['label'] : __( '文派字库', 'wpfonts' ) ) . ' ' . WPFONTS_VERSION );
			foreach ( isset( $entry['items'] ) && is_array( $entry['items'] ) ? $entry['items'] : array() as $row ) {
				if ( is_array( $row ) && ! empty( $row['label'] ) ) {
					$val          = isset( $row['value'] ) ? (string) $row['value'] : '';
					$diag_items[] = array( 'label' => (string) $row['label'], 'value' => $val );
					$copy_lines[] = '- ' . (string) $row['label'] . '：' . $val;
				}
			}
			echo Wenpai_Admin_UI::help_page_html( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside Wenpai_Admin_UI::help_page_html().
				array(
					'slug'        => 'wpfonts',
					'whitelabel'  => $wl,
					'icon_style'  => 'bare',
					'wrap'        => false,
					'groups'      => $groups,
					'diagnostics'      => array( 'title' => __( '环境与支持信息', 'wpfonts' ), 'icon' => 'info', 'items' => $diag_items, 'copy_text' => implode( "\n", $copy_lines ) ),
					'telemetry_opt_in' => class_exists( 'WPFonts_Telemetry', false ) ? WPFonts_Telemetry::help_page_config( $display ) : null,
				)
			);
			if ( method_exists( 'Wenpai_Admin_UI', 'affiliated_plugins_html' ) ) {
				echo Wenpai_Admin_UI::affiliated_plugins_html( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside Wenpai_Admin_UI::affiliated_plugins_html().
					array(
						'attrs'        => array( 'id' => 'wpfonts-affiliated-synergy' ),
						'current_slug' => 'wpfonts',
						'slug'         => 'wpfonts',
						'whitelabel'   => $wl,
						'only'         => array( 'wp-china-yes', 'bisheng', 'wpsss' ),
						'synergies'    => array(
							'wp-china-yes' => __( '统一汇总站点字体状态与环境诊断', 'wpfonts' ),
							'bisheng'      => __( '笔笙品牌字体行自动读取已配置的中文字体栈', 'wpfonts' ),
							'wpsss'        => __( '安装或删除字体包时同步对象存储', 'wpfonts' ),
						),
					)
				);
			}
			echo '</div>';
			return;
		}

		foreach ( $groups as $group ) {
			foreach ( $group['steps'] as $step ) {
				self::help_card( $step['title'], $step['body'] );
			}
		}
		echo '</div>';
	}

	/**
	 * One short help card.
	 *
	 * @param string $title Title.
	 * @param string $body  Body.
	 * @return void
	 */
	private static function help_card( $title, $body ) {
		echo Wenpai_Admin_UI::card_open_html( array( 'title' => $title, 'tile' => false ) );
		echo '<p>' . esc_html( $body ) . '</p>';
		echo Wenpai_Admin_UI::card_close_html();
	}

	/**
	 * Top banner for the current state.
	 *
	 * @param string $state View state.
	 * @param string $tab   Current tab. The settings screen answers the empty
	 *                      state with its own switch, not a link to itself.
	 * @return void
	 */
	private static function render_state_banner( $state, $tab = 'overview' ) {
		$local = ( 'active' === WPFonts_Packages::presence() );
		if ( 'empty' === $state && $local ) {
			self::notice( 'ok', __( '文风字体包使用中。前台会加载本站这份字体样式。文风云仍可按需开启。', 'wpfonts' ) );
			return;
		}
		if ( 'empty' === $state && 'settings' === $tab ) {
			return;
		}
		if ( 'empty' === $state && 'tools' === $tab ) {
			return;
		}
		if ( 'empty' === $state ) {
			Wenpai_Admin_UI::next(
				array(
					'icon'    => 'cloud',
					'title'   => __( '按需开启文风中文字体', 'wpfonts' ),
					'desc'    => __( '当前默认使用系统字体；可开启文风云，或上传本地字体包。', 'wpfonts' ),
					'actions' => array(
						array(
							'label'   => __( '去设置', 'wpfonts' ),
							'variant' => 'primary',
							'href'    => self::page_url( array( 'tab' => 'settings' ) ),
						),
						array(
							'label'   => __( '字体包', 'wpfonts' ),
							'variant' => 'secondary',
							'href'    => self::page_url( array( 'tab' => 'tools', 'section' => 'packages' ) ),
						),
					),
				)
			);
			return;
		}
		$level = 'warn';
		$text  = __( '文风 API Key 尚未验证。请到工具中再检查一次。', 'wpfonts' );
		if ( 'nokey' === $state ) {
			$level = 'info';
			$text  = __( '未填写文风 API Key，前台按免费额度加载文风字体。本月用量见「工具」页；用量较大时请下载安装本地字体包，或联系文风平台开通域名白名单。', 'wpfonts' );
		} elseif ( 'invalid' === $state ) {
			$text = __( '文风 API Key 无效。前台仍按免费额度加载字体；更正 Key 后可验证正式额度。', 'wpfonts' );
		} elseif ( 'unreachable' === $state ) {
			$text = __( '这次未能连接文风接口，暂不判定 Key 状态。前台仍按免费额度加载字体，请稍后再检查。', 'wpfonts' );
		} elseif ( 'incomplete' === $state ) {
			$text = __( '还需要字体名或已确认的文风字体，前台暂不加载样式。', 'wpfonts' );
		} elseif ( 'css_missing' === $state ) {
			$level = 'bad';
			$text  = __( '这条地址打不开，前台不会加载。换个字体，或改字符范围后再保存。', 'wpfonts' );
		} elseif ( 'unchecked' === $state ) {
			$text = __( '文风 API Key 尚未验证，前台按免费额度加载字体。请到工具中检查一次。', 'wpfonts' );
		} elseif ( 'ok' === $state ) {
			$level = 'ok';
			$text  = __( '文风云已开启，文风 API Key 可用。前台会加载文风服务器上的样式，网页中不会出现 Key。', 'wpfonts' );
			if ( $local ) {
				$text .= __( '文风字体包也在使用。', 'wpfonts' );
			}
		}
		self::notice( $level, $text );
	}

	/**
	 * A kit notice line.
	 *
	 * @param string $level ok|warn|bad|info.
	 * @param string $text  Already translated text.
	 * @return void
	 */
	private static function notice( $level, $text ) {
		echo Wenpai_Admin_UI::notice_html(
			array(
				'level' => $level,
				'text'  => $text,
				'wrap'  => false,
			)
		);
	}

	/**
	 * Site-wide notice when the enabled Windfonts stylesheet cannot be used.
	 *
	 * @return void
	 */
	public static function cdn_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = WPFonts_Settings::get();
		if ( empty( $settings['cdn_enabled'] ) ) {
			return;
		}
		if ( ! WPFonts_Link::has_target( $settings ) && array() === WPFonts_Settings::confirmed_faces( $settings ) ) {
			return;
		}
		$css_status = isset( $settings['css_status'] ) ? (string) $settings['css_status'] : '';
		if ( 'missing' === $css_status ) {
			$message = __( '文风样式表返回 404，前台不会加载远程字体。', 'wpfonts' );
			$kind    = 'notice-error';
		} elseif ( 'unchecked' === $css_status ) {
			$message = __( '文风样式表暂时无法验证，前台字体可能回退到系统字体。', 'wpfonts' );
			$kind    = 'notice-warning';
		} else {
			return;
		}
		printf(
			'<div class="notice %s"><p>%s <a href="%s">%s</a></p></div>',
			esc_attr( $kind ),
			esc_html( $message ),
			esc_url( self::page_url( array( 'tab' => 'tools' ) ) ),
			esc_html__( '打开工具页再检查一次', 'wpfonts' )
		);
	}

	/**
	 * One status row.
	 *
	 * @param string $tile  Tile modifier.
	 * @param string $icon  Icon name.
	 * @param string $title Title.
	 * @param string $desc  Description.
	 * @param string $pill  Pill modifier.
	 * @param string $label Pill label.
	 * @return void
	 */
	private static function status_row( $tile, $icon, $title, $desc, $pill, $label, $tip = '' ) {
		$row = array(
			'icon'  => $icon,
			'state' => $tile,
			'title' => $title,
			'desc'  => $desc,
			'pill'  => array(
				'text'  => $label,
				'state' => $pill,
			),
		);
		if ( '' !== $tip ) {
			$row['tip'] = $tip;
		}
		echo Wenpai_Admin_UI::row_html( $row );
	}

	/**
	 * CDN switch. Hidden 0 keeps a save while the box is off.
	 *
	 * @param bool $on Whether CDN is enabled.
	 * @return void
	 */
	/**
	 * System collection toggles. Default on. Unchecked languages are not registered.
	 *
	 * @param array $settings Public settings.
	 * @return void
	 */
	private static function render_system_fonts( array $settings ) {
		$choices = array(
			'cn' => __( '系统 · 中文', 'wpfonts' ),
			'en' => __( '系统 · 英文', 'wpfonts' ),
			'jp' => __( '系统 · 日文', 'wpfonts' ),
			'kr' => __( '系统 · 韩文', 'wpfonts' ),
		);
		echo '<div class="field wenpai-field--row">';
		echo '<div class="field-label"><span>' . esc_html__( '系统字体', 'wpfonts' ) . '</span>'
			. Wenpai_Admin_UI::tip_html( __( '默认全部开启。取消勾选后，该语种不再出现在站点字体库中。', 'wpfonts' ) )
			. '</div>';
		echo '<div class="field-ctl">';
		echo '<input type="hidden" name="wpfonts_settings[system_form]" value="1">';
		$on_count = 0;
		foreach ( $choices as $code => $label ) {
			$key = 'system_' . $code;
			if ( ! isset( $settings[ $key ] ) || ! empty( $settings[ $key ] ) ) {
				++$on_count;
			}
		}
		/* translators: 1: number of system font families enabled, 2: total number of choices. */
		$count_tpl = __( '已启用 %1$d / %2$d', 'wpfonts' );
		echo '<div class="wenpai-checkgroup" data-wenpai-checkgroup data-wenpai-count-total="' . esc_attr( (string) count( $choices ) ) . '">'
			. '<div class="wenpai-checkgroup__head">'
			. '<span class="wpfonts-cg-count" data-wenpai-count-template="' . esc_attr( $count_tpl ) . '">'
			. esc_html( sprintf( $count_tpl, $on_count, count( $choices ) ) )
			. '</span>'
			. '<span class="wenpai-checkgroup__acts">'
			. '<button type="button" data-wenpai-cg-all>' . esc_html__( '全选', 'wpfonts' ) . '</button>'
			. '<button type="button" data-wenpai-cg-none>' . esc_html__( '清空', 'wpfonts' ) . '</button>'
			. '</span></div>'
			. '<ul class="wenpai-checkgroup__list">';
		foreach ( $choices as $code => $label ) {
			$key = 'system_' . $code;
			$on  = ! isset( $settings[ $key ] ) || ! empty( $settings[ $key ] );
			echo '<li><label class="chk"><input type="checkbox" name="wpfonts_settings[' . esc_attr( $key ) . ']" value="1"' . checked( $on, true, false ) . '> '
				. '<span class="wenpai-checkgroup__text">' . esc_html( $label ) . '</span></label></li>';
		}
		echo '</ul></div></div></div>';
	}

	/**
	 * Overview line for the Chinese assignment.
	 *
	 * @return void
	 */
	private static function render_cjk_row() {
		$state = array(
			'on'   => false,
			'text' => __( '未指定，前台使用系统中文。安装字体包或开启文风云后，可在设置里选择。', 'wpfonts' ),
		);
		if ( class_exists( 'WPFonts_CJK', false ) ) {
			$state = WPFonts_CJK::overview();
		}
		self::status_row(
			! empty( $state['on'] ) ? 'ok' : '',
			'info',
			__( '中文回退', 'wpfonts' ),
			isset( $state['text'] ) ? (string) $state['text'] : '',
			! empty( $state['on'] ) ? 'ok' : 'mute',
			! empty( $state['on'] ) ? __( '使用中', 'wpfonts' ) : __( '未指定', 'wpfonts' )
		);
	}

	/**
	 * Body, heading, and site fallback. Choices are packages and 文风云.
	 *
	 * @param array $settings Public settings.
	 * @return void
	 */
	private static function render_cjk_fields( array $settings ) {
		$choices   = class_exists( 'WPFonts_CJK', false ) ? WPFonts_CJK::choices() : array();
		$has_saved = '' !== (string) ( $settings['cjk_body'] ?? '' )
			|| '' !== (string) ( $settings['cjk_heading'] ?? '' )
			|| '' !== (string) ( $settings['cjk_fallback'] ?? '' );
		echo '<div class="field wenpai-field--row wpfonts-cjk">';
		echo '<div class="field-label"><span>' . esc_html__( '中文回退', 'wpfonts' ) . '</span>'
			. Wenpai_Admin_UI::tip_html( __( '从已启用的文风字体包或已确认的文风云中选择；中文回退会接在西文字体后面，留空则不单独指定。', 'wpfonts' ) )
			. '</div>';
		echo '<div class="field-ctl">';
		echo '<input type="hidden" name="wpfonts_settings[cjk_form]" value="1">';
		if ( array() === $choices && ! $has_saved ) {
			echo '<p class="hint wpfonts-cjk-blank">' . esc_html__( '还没有可以选的中文。安装文风字体包或开启文风云并确认后，就能在这里指定中文回退。', 'wpfonts' ) . '</p>';
		} else {
			echo '<div class="wpfonts-cjk-grid">';
			self::render_cjk_select( 'cjk_body', __( '正文', 'wpfonts' ), __( '与中文回退相同', 'wpfonts' ), $settings, $choices );
			self::render_cjk_select( 'cjk_heading', __( '标题', 'wpfonts' ), __( '与中文回退相同', 'wpfonts' ), $settings, $choices );
			self::render_cjk_select( 'cjk_fallback', __( '中文回退', 'wpfonts' ), __( '不使用', 'wpfonts' ), $settings, $choices );
			echo '</div>';
		}
		echo '</div></div>';
	}

	/**
	 * One Chinese assignment select.
	 *
	 * @param string $key      Settings key.
	 * @param string $label    Visible label.
	 * @param string $blank    Label for the blank option.
	 * @param array  $settings Public settings.
	 * @param array  $choices  Choice rows.
	 * @return void
	 */
	private static function render_cjk_select( $key, $label, $blank, array $settings, array $choices ) {
		$current = isset( $settings[ $key ] ) ? (string) $settings[ $key ] : '';
		$id      = 'wpfonts-' . $key;
		echo '<div class="wpfonts-cjk-item"><label class="wpfonts-cjk-label" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		echo '<select id="' . esc_attr( $id ) . '" name="wpfonts_settings[' . esc_attr( $key ) . ']">';
		echo '<option value=""' . selected( $current, '', false ) . '>' . esc_html( $blank ) . '</option>';
		$groups = array(
			'package' => __( '文风字体包', 'wpfonts' ),
			'cloud'   => __( '文风云', 'wpfonts' ),
		);
		$known  = array();
		foreach ( $groups as $group => $group_label ) {
			$rows = array();
			foreach ( $choices as $choice ) {
				if ( ! is_array( $choice ) || ( isset( $choice['group'] ) ? (string) $choice['group'] : '' ) !== $group ) {
					continue;
				}
				$rows[] = $choice;
				if ( isset( $choice['value'] ) ) {
					$known[ (string) $choice['value'] ] = true;
				}
			}
			if ( array() === $rows ) {
				continue;
			}
			echo '<optgroup label="' . esc_attr( $group_label ) . '">';
			foreach ( $rows as $choice ) {
				$value = isset( $choice['value'] ) ? (string) $choice['value'] : '';
				$text  = isset( $choice['label'] ) ? (string) $choice['label'] : $value;
				echo '<option value="' . esc_attr( $value ) . '"' . selected( $current, $value, false ) . '>' . esc_html( $text ) . '</option>';
			}
			echo '</optgroup>';
		}
		if ( '' !== $current && ! isset( $known[ $current ] ) ) {
			echo '<option value="' . esc_attr( $current ) . '" selected>' . esc_html__( '已保存，当前不可用', 'wpfonts' ) . '</option>';
		}
		echo '</select></div>';
	}

	/**
	 * Tools export and import. Secrets stay out of the file.
	 *
	 * The cards follow the WPSSS tools export: admin-post, a JSON download,
	 * and a line that says the key is not in the file.
	 *
	 * @param array $settings Public settings.
	 * @return void
	 */
	private static function render_migration( array $settings ) {
		unset( $settings );
		$note   = self::query_key( 'wpfonts_xfer', '' );
		$detail = '';
		if ( function_exists( 'get_current_user_id' ) && function_exists( 'get_transient' ) ) {
			$user = (int) get_current_user_id();
			if ( $user > 0 ) {
				$stored = get_transient( 'wpfonts_xfer_' . $user );
				if ( is_string( $stored ) ) {
					$detail = $stored;
					delete_transient( 'wpfonts_xfer_' . $user );
				}
			}
		}
		if ( 'imported' === $note ) {
			self::notice( 'ok', '' !== $detail ? $detail : __( '已导入。密钥没有写入本站。', 'wpfonts' ) );
		} elseif ( 'refused' === $note ) {
			self::notice( 'bad', __( '文件里有密钥，已拒绝导入。密钥不会写入本站。', 'wpfonts' ) );
		} elseif ( 'invalid' === $note ) {
			self::notice( 'bad', __( '这份文件不能导入。请使用本页导出的 JSON。', 'wpfonts' ) );
		} elseif ( 'empty' === $note ) {
			self::notice( 'warn', __( '没有读到文件。', 'wpfonts' ) );
		}

		echo Wenpai_Admin_UI::card_open_html( array( 'title' => __( '导出', 'wpfonts' ), 'tip' => __( '下载不含 API Key 的 JSON，便于在另一站点恢复已启用的文风字体包和已确认的文风云。', 'wpfonts' ), 'tile' => false ) );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="wpfonts_export">';
		wp_nonce_field( 'wpfonts_export' );
		echo Wenpai_Admin_UI::card_foot_html(
			array(
				'start'   => true,
				'meta'    => __( 'API Key 不会出现在文件中。', 'wpfonts' ),
				'actions' => array(
					array( 'label' => __( '导出 JSON', 'wpfonts' ), 'type' => 'submit', 'variant' => 'secondary' ),
				),
			)
		);
		echo '</form>';
		echo Wenpai_Admin_UI::card_close_html();

		echo Wenpai_Admin_UI::card_open_html( array( 'title' => __( '导入', 'wpfonts' ), 'tip' => __( '写入已启用的字体包记录和已确认的文风云。本站没有对应文件的字体包会跳过，带密钥的文件会被拒绝。', 'wpfonts' ), 'tile' => false ) );
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="wpfonts_import">';
		wp_nonce_field( 'wpfonts_import' );
		echo '<div class="wenpai-field wenpai-field--row"><label class="wenpai-field__label" for="wpfonts-import-file">' . esc_html__( 'JSON 文件', 'wpfonts' ) . '</label>';
		echo '<span class="wenpai-file" data-wenpai-file data-wenpai-file-local data-multiple="0" data-name="wpfonts_import" data-remove="' . esc_attr__( '移除', 'wpfonts' ) . '">';
		echo '<span class="wenpai-file__drop" role="button" tabindex="0" aria-label="' . esc_attr__( '拖入 JSON 文件，或点击选择', 'wpfonts' ) . '">';
		self::icon( 'upload' );
		echo '<span>' . esc_html__( '拖入 JSON 文件，或点击选择', 'wpfonts' ) . '</span>';
		echo '<input type="file" class="wenpai-file__input" id="wpfonts-import-file" name="wpfonts_import" accept="application/json,.json" hidden>';
		echo '</span>';
		echo '<span class="wenpai-file__list"></span>';
		echo '</span>';
		echo '<p class="wenpai-field__desc">' . esc_html__( '选择 .json 文件后随表单一起提交。', 'wpfonts' ) . '</p>';
		echo '</div>';
		echo Wenpai_Admin_UI::gate_html(
			array(
				'name'  => 'wpfonts_import_ack',
				'label' => __( '我确认用这份文件更新已启用的字体包，并覆盖已确认的文风云列表。', 'wpfonts' ),
			)
		);
		echo Wenpai_Admin_UI::card_foot_html(
			array(
				'start'   => true,
				'meta'    => __( '未勾选不能点。密钥不会写入。', 'wpfonts' ),
				'actions' => array(
					array( 'label' => __( '导入 JSON', 'wpfonts' ), 'type' => 'submit', 'variant' => 'secondary', 'need_apply' => true ),
				),
			)
		);
		echo '</form>';
		echo Wenpai_Admin_UI::card_close_html();
	}
}
