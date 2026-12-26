<?php
/**
 * WPFonts Admin specimen preview, link preview, health result, and CDN status helpers.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Admin_Preview_Status_Trait {

	/**
	 * Attach a confirmed CSS face, and the public stylesheet URL, to catalog rows.
	 *
	 * cssFace is set only after this site has already read that stylesheet.
	 * cssUrl is the allowlisted public address. The browser may use it to
	 * learn a face that is not confirmed yet. The API key is not included.
	 * previewUrl, cardPreviewUrl, and fontPreviewUrl are derived from the slug.
	 * They are not stored in the catalog snapshot. A row that already has
	 * those fields, or the same keys under assets, keeps a matching webp.
	 * The checkbox list uses the card strip. fontPreviewUrl stays on the row
	 * and is not painted on that strip or on the installed package detail.
	 *
	 * @param array $fonts    Catalog rows.
	 * @param array $settings Public settings.
	 * @return array<int,array<string,string>>
	 */
	private static function annotate_catalog_fonts( array $fonts, array $settings ) {
		$map = array();
		if ( class_exists( 'WPFonts_Settings', false ) ) {
			foreach ( WPFonts_Settings::confirmed_faces( $settings ) as $face ) {
				if ( '' !== $face['css_face'] ) {
					$map[ $face['family'] ] = $face['css_face'];
				}
			}
		}
		$official = array_merge( $settings, array( 'custom_cdn_host' => '' ) );
		$out      = array();
		foreach ( $fonts as $font ) {
			if ( ! is_array( $font ) || empty( $font['fontFamily'] ) ) {
				continue;
			}
			$token = (string) $font['fontFamily'];
			$row   = array(
				'name'       => isset( $font['name'] ) ? (string) $font['name'] : $token,
				'fontFamily' => $token,
			);
			if ( isset( $map[ $token ] ) ) {
				$row['cssFace'] = $map[ $token ];
			}
			if ( class_exists( 'WPFonts_Link', false ) ) {
				$url = WPFonts_Link::family_stylesheet_url( $official, $token, isset( $official['subset'] ) ? $official['subset'] : '' );
				if ( '' !== $url && WPFonts_Link::is_allowlisted( $url ) ) {
					$row['cssUrl'] = $url;
				}
				$region = isset( $settings['region'] ) ? $settings['region'] : 'cn';
				$spec   = WPFonts_Link::package_specimen_urls( $token, $region, $font );
				if ( '' !== $spec['previewUrl'] ) {
					$row['previewUrl'] = $spec['previewUrl'];
				}
				if ( '' !== $spec['cardPreviewUrl'] ) {
					$row['cardPreviewUrl'] = $spec['cardPreviewUrl'];
				}
				if ( '' !== $spec['fontPreviewUrl'] ) {
					$row['fontPreviewUrl'] = $spec['fontPreviewUrl'];
				}
				$license = WPFonts_Link::package_license_url( $token, $region );
				if ( '' !== $license ) {
					$row['licenseUrl'] = $license;
				}
			}
			$out[] = $row;
		}
		return $out;
	}

	/**
	 * Whether this string is a CDN specimen image URL.
	 *
	 * @param string $url Candidate URL.
	 * @return bool
	 */
	private static function specimen_url_ok( $url ) {
		if ( ! class_exists( 'WPFonts_Link', false ) || ! is_string( $url ) || '' === $url ) {
			return false;
		}
		if ( ! preg_match( '#/fonts-packages/([a-z0-9-]+)/preview/(preview|card|og|fontpreview)\.(?:webp|png)$#', $url, $matches ) ) {
			return false;
		}
		return WPFonts_Link::is_package_specimen_url( $url, $matches[1], $matches[2] );
	}

	/**
	 * Print one specimen image. webp first; data-fallback is the png sibling.
	 *
	 * The admin script swaps to png, then reveals the text specimen, when
	 * the image is missing. Printing the URL does not download a font.
	 *
	 * @param string $url Image URL, already checked.
	 * @param string $alt Accessible name.
	 * @return void
	 */
	private static function render_specimen_image( $url, $alt ) {
		echo '<img class="wpfonts-specimen" src="' . esc_url( $url ) . '" alt="' . esc_attr( $alt ) . '" decoding="async" loading="lazy"';
		if ( class_exists( 'WPFonts_Link', false ) ) {
			$png = WPFonts_Link::specimen_png_url( $url );
			if ( '' !== $png ) {
				echo ' data-fallback="' . esc_attr( $png ) . '"';
			}
		}
		echo '>';
	}

	/**
	 * Inline font-family for a confirmed CSS face, or empty.
	 *
	 * @param string $face CSS font-family name.
	 * @return string
	 */
	private static function glyph_family_style( $face ) {
		if ( ! class_exists( 'WPFonts_Library', false ) ) {
			return '';
		}
		$stack = WPFonts_Library::css_stack( $face );
		if ( '' === $stack ) {
			return '';
		}
		return 'font-family: ' . $stack;
	}

	/**
	 * Load confirmed 文风云 stylesheets so the catalog sample can use them.
	 *
	 * Only faces this site has already confirmed. Each URL is allowlisted.
	 *
	 * @return void
	 */
	private static function enqueue_catalog_glyphs() {
		if ( ! function_exists( 'wp_enqueue_style' ) || ! class_exists( 'WPFonts_Settings', false ) || ! class_exists( 'WPFonts_Link', false ) ) {
			return;
		}
		$settings = WPFonts_Settings::get();
		$official = array_merge( $settings, array( 'custom_cdn_host' => '' ) );
		$seen     = array();
		foreach ( WPFonts_Settings::confirmed_faces( $settings ) as $face ) {
			$url = WPFonts_Link::family_stylesheet_url( $official, $face['family'], $face['subset'] );
			if ( '' === $url || ! WPFonts_Link::is_allowlisted( $url ) || isset( $seen[ $url ] ) ) {
				continue;
			}
			$seen[ $url ] = true;
			wp_enqueue_style( 'wpfonts-catalog-' . $face['family'], $url, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- The allowlisted URL must stay free of a ver query arg.
		}
	}

	/**
	 * Optional project slug.
	 *
	 * @param array $settings Public settings.
	 * @return void
	 */
	private static function render_project_field( array $settings ) {
		$display = method_exists( __CLASS__, 'suite_display' ) ? self::suite_display() : array();
		$wl_hide = ! empty( $display['whitelabel'] ) || ! empty( $display['hide_links'] );
		$body    = '<div class="field wenpai-field--row">'
			. '<label class="field-label" for="wpfonts-slug">' . esc_html__( '项目名', 'wpfonts' ) . '</label>'
			. '<div class="field-ctl">'
			. '<input type="text" id="wpfonts-slug" name="wpfonts_settings[project_slug]" value="' . esc_attr( $settings['project_slug'] ) . '" autocomplete="off" spellcheck="false">'
			. '<p class="hint">' . esc_html__( '选填。填写后前台改用项目样式。域名白名单在文风控制台配置，不在本插件里改。', 'wpfonts' ) . '</p>';
		if ( ! $wl_hide ) {
			$console_href = Wenpai_Admin_UI::outbound_url( WPFonts_Link::CONSOLE_URL, 'wpfonts', 'settings_project', $display );
			$body        .= '<p><a class="btn btn-secondary" href="' . esc_url( $console_href ) . '" target="_blank" rel="noopener noreferrer">'
				. esc_html__( '打开文风控制台', 'wpfonts' ) . ' <span aria-hidden="true">↗</span>'
				. '<span class="screen-reader-text">' . esc_html__( '（在新标签页打开）', 'wpfonts' ) . '</span></a></p>';
		}
		$body .= '</div></div>';
		echo '<div id="wpfonts-project-wrap"';
		self::cdn_depends( ! empty( $settings['cdn_enabled'] ) );
		echo '>';
		Wenpai_Admin_UI::fold_list(
			array(
				'items' => array(
					array(
						'icon'      => 'settings',
						'title'     => __( '项目与白名单', 'wpfonts' ),
						'body_html' => $body,
						'open'      => '' !== (string) $settings['project_slug'],
					),
				),
			)
		);
		echo '</div>';
	}

	/**
	 * Read-only chosen font on the tools screen.
	 *
	 * @param array $settings Public settings.
	 * @return void
	 */
	private static function render_selection_summary( array $settings ) {
		$family  = WPFonts_Link::family( $settings );
		$subset  = WPFonts_Link::subset( isset( $settings['subset'] ) ? $settings['subset'] : '' );
		$choices = self::subset_choices();
		$choice  = isset( $choices[ $subset ] ) ? $choices[ $subset ] : $choices['zh-common'];
		echo Wenpai_Admin_UI::card_open_html( array( 'title' => __( '选用字体', 'wpfonts' ), 'tile' => false, 'attrs' => array( 'id' => 'wpfonts-selection-summary' ) ) );
		$items = array(
			array(
				'label' => __( '字体名', 'wpfonts' ),
				'value' => '' !== $family ? $family : __( '未设置', 'wpfonts' ),
			),
			array(
				'label' => __( '字符范围', 'wpfonts' ),
				'value' => $choice['label'],
				'desc'  => $choice['hint'],
			),
		);
		if ( ! empty( $settings['cdn_enabled'] ) && class_exists( 'WPFonts_Usage', false ) ) {
			$items[] = array(
				'label' => __( '本月用量', 'wpfonts' ),
				'value' => WPFonts_Usage::summary_text(),
			);
		}
		echo Wenpai_Admin_UI::status_list_html( array( 'items' => $items ) );
		if ( '' === $family ) {
			echo Wenpai_Admin_UI::card_foot_html(
				array(
					'start'   => true,
					'actions' => array(
						array(
							'label'   => __( '去设置', 'wpfonts' ),
							'href'    => self::page_url( array( 'tab' => 'settings' ) ),
							'variant' => 'secondary',
						),
					),
				)
			);
		}
		echo Wenpai_Admin_UI::card_close_html();
	}

	/**
	 * Link field inside the settings card.
	 *
	 * @param array  $settings Public settings.
	 * @param string $state    View state.
	 * @return void
	 */
	private static function render_link_field( array $settings, $state ) {
		echo '<div class="field wenpai-field--row"';
		self::cdn_depends( ! empty( $settings['cdn_enabled'] ) );
		echo '>';
		echo '<div class="field-label">' . esc_html__( '样式链接', 'wpfonts' ) . '</div>';
		echo '<div class="field-ctl">';
		self::render_link_preview( $settings, $state, true );
		echo '</div></div>';
	}

	/**
	 * The link we would print, or a short reason we will not.
	 *
	 * @param array  $settings Public settings.
	 * @param string $state    View state.
	 * @param bool   $in_form  True on the settings form.
	 * @return void
	 */
	private static function render_link_preview( array $settings, $state, $in_form ) {
		$faces = WPFonts_Settings::confirmed_faces( $settings );
		if ( ! WPFonts_Link::has_target( $settings ) ) {
			if ( array() === $faces ) {
				self::notice( 'warn', __( '还不能放到前台。请填写字体名，或填写项目名。', 'wpfonts' ) );
				echo '<p class="hint">' . esc_html__( '公开样式地址需要字体名或项目名。填写后这里显示前台加载的地址。', 'wpfonts' ) . '</p>';
				return;
			}
			self::render_face_links( $settings, $faces );
			return;
		}

		$url = WPFonts_Link::stylesheet_url( $settings );
		// Text preview only. esc_html() below keeps the browser from loading it.
		$css_status = isset( $settings['css_status'] ) ? (string) $settings['css_status'] : '';
		if ( 'css_missing' === $state || 'missing' === $css_status ) {
			self::notice( 'bad', __( '这条地址打不开，前台不会加载。换个字体，或改字符范围后再保存。', 'wpfonts' ) );
			self::echo_embed_code( $url, $settings );
			return;
		}
		self::echo_embed_code( $url, $settings );
		$front_loads = '' !== WPFonts_Link::embed_url( $settings );
		if ( $front_loads && 'ok' === $css_status ) {
			echo '<p class="hint is-ok">' . esc_html__( '前台会加载这一条。链接中没有 API Key。', 'wpfonts' ) . '</p>';
		} elseif ( $front_loads ) {
			echo '<p class="hint">' . esc_html__( '前台会加载这一条（免费额度）。保存后会自动验证地址。', 'wpfonts' ) . '</p>';
		} elseif ( 'unreachable' === $state || 'unchecked' === $state ) {
			echo '<p class="hint">' . esc_html__( 'Key 状态未确认；地址本身可用时前台仍会加载。', 'wpfonts' ) . '</p>';
		} elseif ( $in_form && 'empty' === $state ) {
			echo '<p class="hint">' . esc_html__( '开启文风云并保存后，前台才会使用。', 'wpfonts' ) . '</p>';
		} else {
			echo '<p class="hint">' . esc_html__( '前台目前不会使用。', 'wpfonts' ) . '</p>';
		}
		if ( '' !== $settings['project_slug'] ) {
			echo '<p class="hint">' . esc_html__( '使用的是项目中已经准备好的样式。', 'wpfonts' ) . '</p>';
		} else {
			echo '<p class="hint">';
			echo esc_html(
				sprintf(
					/* translators: %s: subset id such as zh-common. */
					__( '公开字体地址，字符范围 %s 附在地址后面。', 'wpfonts' ),
					$settings['subset']
				)
			);
			echo '</p>';
		}
	}

	/**
	 * The copyable embed. License comment, preconnect, then the stylesheet.
	 *
	 * @param string $url      Stylesheet URL.
	 * @param array  $settings Optional public settings row.
	 * @return void
	 */
	private static function echo_embed_code( $url, array $settings = array() ) {
		$snippet = WPFonts_Link::embed_snippet( $url, $settings );
		if ( '' === $snippet ) {
			return;
		}
		echo '<p class="meta">' . esc_html__( '链接文字（不加载字体）', 'wpfonts' ) . '</p>';
		echo Wenpai_Admin_UI::code_block_html( array( 'code' => $snippet, 'lang' => 'html' ) );
	}

	/**
	 * Per-face stylesheet preview for catalog-only selections.
	 *
	 * @param array $settings Public settings.
	 * @param array $faces    Confirmed faces from WPFonts_Settings::confirmed_faces().
	 * @return void
	 */
	private static function render_face_links( array $settings, array $faces ) {
		echo '<p class="hint">';
		echo esc_html(
			sprintf(
				/* translators: %d: number of confirmed cloud fonts. */
				__( '前台按已确认字体各加载一条样式，共 %d 条。链接中没有 API Key。', 'wpfonts' ),
				count( $faces )
			)
		);
		echo '</p>';
		foreach ( $faces as $face ) {
			$furl = WPFonts_Link::family_stylesheet_url(
				$settings,
				isset( $face['family'] ) ? $face['family'] : '',
				isset( $face['subset'] ) ? $face['subset'] : ''
			);
			if ( '' === $furl || ! WPFonts_Link::is_allowlisted( $furl, $settings ) ) {
				continue;
			}
			$label = '' !== (string) ( $face['name'] ?? '' ) ? (string) $face['name'] : (string) $face['family'];
			echo '<p class="meta">' . esc_html( $label ) . '</p>';
			echo Wenpai_Admin_UI::code_inline_html( array( 'code' => $furl ) );
		}
	}

	/**
	 * Health result copy.
	 *
	 * @param string $status  Stored key status.
	 * @param bool   $has_key Whether a key is stored.
	 * @return void
	 */
	private static function render_health_result( $status, $has_key ) {
		if ( ! $has_key ) {
			self::notice( 'warn', __( '尚未填写文风 API Key。', 'wpfonts' ) );
			return;
		}
		if ( 'invalid' === $status ) {
			self::notice( 'bad', __( '文风 API Key 无效。', 'wpfonts' ) );
			return;
		}
		if ( 'unreachable' === $status ) {
			self::notice( 'warn', __( '这次未能连接。请稍后再试。', 'wpfonts' ) );
			echo '<p class="hint">' . esc_html__( '可能是超时或服务暂时不可用，并非 Key 无效。前台仍按免费额度加载字体，请稍后再检查。', 'wpfonts' ) . '</p>';
			return;
		}
		if ( 'valid' === $status ) {
			self::notice( 'ok', __( '文风 API Key 可用。', 'wpfonts' ) );
			return;
		}
		self::notice( 'warn', __( '尚未检查。请点击下方再检查一次。', 'wpfonts' ) );
	}

	/**
	 * Tile color for the CDN row.
	 *
	 * @param string $state View state.
	 * @return string
	 */
	private static function cdn_tile( $state ) {
		if ( 'ok' === $state || 'incomplete' === $state ) {
			return 'ok';
		}
		if ( 'invalid' === $state || 'css_missing' === $state ) {
			return 'bad';
		}
		if ( 'unreachable' === $state || 'unchecked' === $state || 'nokey' === $state ) {
			return 'warn';
		}
		return '';
	}

	/**
	 * CDN row description.
	 *
	 * @param string $state View state.
	 * @return string
	 */
	private static function cdn_desc( $state, array $settings = array() ) {
		if ( 'empty' === $state ) {
			return '';
		}
		if ( 'nokey' === $state ) {
			return __( '未填写 Key，按免费额度加载。', 'wpfonts' );
		}
		if ( 'invalid' === $state ) {
			return __( 'API Key 无效，按免费额度加载。', 'wpfonts' );
		}
		if ( 'unreachable' === $state ) {
			return __( '这次未能连接。', 'wpfonts' );
		}
		if ( 'unchecked' === $state ) {
			return __( 'Key 尚未验证，按免费额度加载。', 'wpfonts' );
		}
		if ( 'incomplete' === $state ) {
			return __( '还需要字体名、项目名或已确认字体。', 'wpfonts' );
		}
		if ( 'css_missing' === $state ) {
			return __( '这条地址打不开，前台不会加载。', 'wpfonts' );
		}
		$custom = class_exists( 'WPFonts_Link', false )
			? WPFonts_Link::clean_custom_host( isset( $settings['custom_cdn_host'] ) ? $settings['custom_cdn_host'] : '' )
			: '';
		if ( '' !== $custom ) {
			return __( '自定义域名', 'wpfonts' );
		}
		$region = class_exists( 'WPFonts_Link', false )
			? WPFonts_Link::region( isset( $settings['region'] ) ? $settings['region'] : 'cn' )
			: 'cn';
		$labels = method_exists( __CLASS__, 'region_labels' ) ? self::region_labels() : array();
		return isset( $labels[ $region ] ) ? $labels[ $region ] : __( '中国大陆', 'wpfonts' );
	}

	/**
	 * CDN pill class.
	 *
	 * @param string $state View state.
	 * @return string
	 */
	private static function cdn_pill( $state ) {
		if ( 'ok' === $state ) {
			return 'ok';
		}
		if ( 'invalid' === $state || 'css_missing' === $state ) {
			return 'bad';
		}
		if ( 'empty' === $state ) {
			return 'mute';
		}
		return 'warn';
	}

	/** CDN pill label. @param string $state View state. @return string */
	private static function cdn_pill_label( $state ) {
		if ( 'empty' === $state ) {
			return __( '未开启', 'wpfonts' );
		}
		if ( 'invalid' === $state ) {
			return __( '无效', 'wpfonts' );
		}
		if ( 'unreachable' === $state ) {
			return __( '未能连接', 'wpfonts' );
		}
		if ( 'nokey' === $state ) {
			return __( '未填写', 'wpfonts' );
		}
		if ( 'unchecked' === $state ) {
			return __( '未验证', 'wpfonts' );
		}
		if ( 'incomplete' === $state ) {
			return __( '未完成', 'wpfonts' );
		}
		if ( 'css_missing' === $state ) {
			return __( '打不开', 'wpfonts' );
		}
		return __( '已开启', 'wpfonts' );
	}
}
