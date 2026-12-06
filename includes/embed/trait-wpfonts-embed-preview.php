<?php
/**
 * Admin-only front-end font preview helpers (`?wpfonts_preview=wenfeng-*`).
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Embed_Preview_Trait {

	/**
	 * Admin-only preview token from ?wpfonts_preview=wenfeng-*, or empty.
	 *
	 * @return string
	 */
	private static function preview_request() {
		if ( is_admin() || ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
			return '';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only preview selector, gated by manage_options.
		if ( empty( $_GET['wpfonts_preview'] ) ) {
			return '';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Same read-only selector.
		$token = WPFonts_Link::token( sanitize_text_field( wp_unslash( $_GET['wpfonts_preview'] ) ), 80 );
		if ( '' === $token || 0 !== strpos( $token, 'wenfeng-' ) ) {
			return '';
		}
		return $token;
	}

	/**
	 * Allowlisted stylesheet URL for the preview token, or empty.
	 *
	 * @param array  $settings Public settings.
	 * @param string $token    wenfeng-* token.
	 * @return string
	 */
	private static function preview_url( array $settings, $token ) {
		$subset = isset( $settings['subset'] ) ? (string) $settings['subset'] : 'zh-common';
		$url    = WPFonts_Link::family_stylesheet_url( $settings, $token, $subset );
		if ( '' === $url || ! WPFonts_Link::is_allowlisted( $url, $settings ) ) {
			return '';
		}
		return $url;
	}

	/**
	 * Prevent reverse proxies and CDNs from caching admin-only `?wpfonts_preview=` pages.
	 *
	 * @return void
	 */
	private static function maybe_send_preview_nocache() {
		if ( ! headers_sent() && function_exists( 'nocache_headers' ) ) {
			nocache_headers();
		}
	}

	/**
	 * CSS that applies the preview face to body text for this request only.
	 *
	 * @param string $face  CSS font-family name.
	 * @param string $token Optional catalog token for metric-matched fallback stack.
	 * @return string
	 */
	private static function preview_css( $face, $token = '' ) {
		$safe = WPFonts_Link::face_name( $face );
		if ( '' === $safe ) {
			return '';
		}
		$fallback = ( class_exists( 'WPFonts_CJK', false ) && method_exists( 'WPFonts_CJK', 'fallback_stack' ) )
			? WPFonts_CJK::fallback_stack( $safe, (string) $token )
			: '-apple-system,BlinkMacSystemFont,"Segoe UI","PingFang SC","Hiragino Sans GB","Microsoft YaHei",sans-serif';
		$family   = '"' . $safe . '"';
		return 'body{font-family:' . $family . ',' . $fallback . '!important}'
			. 'h1,h2,h3,h4,h5,h6{font-family:inherit!important}';
	}

	/**
	 * Resolve the @font-face name for a preview token.
	 *
	 * @param array  $settings Public settings.
	 * @param string $token    wenfeng-* token.
	 * @return string CSS font-family name, or empty.
	 */
	private static function preview_face( array $settings, $token ) {
		if ( class_exists( 'WPFonts_Settings', false ) ) {
			foreach ( WPFonts_Settings::confirmed_faces( $settings ) as $face ) {
				if ( isset( $face['family'], $face['css_face'] ) && $face['family'] === $token && '' !== $face['css_face'] ) {
					return $face['css_face'];
				}
			}
		}
		$url = self::preview_url( $settings, $token );
		if ( '' === $url ) {
			return '';
		}
		$key    = 'wpfonts_preview_face_' . md5( $url );
		$cached = get_transient( $key );
		if ( is_string( $cached ) && '' !== $cached ) {
			$parts = explode( '|', $cached, 2 );
			return ( 'ok' === $parts[0] && isset( $parts[1] ) ) ? WPFonts_Link::face_name( $parts[1] ) : '';
		}
		$probe = WPFonts_Link::probe_family( $settings, $token );
		$ttl   = 'ok' === $probe['status'] ? DAY_IN_SECONDS : 10 * MINUTE_IN_SECONDS;
		set_transient( $key, $probe['status'] . '|' . $probe['face'], $ttl );
		return 'ok' === $probe['status'] ? $probe['face'] : '';
	}

	/**
	 * Admin bar node marking an active font preview; click exits the preview.
	 *
	 * @param WP_Admin_Bar $wp_admin_bar Admin bar instance.
	 * @return void
	 */
	public static function preview_admin_bar( $wp_admin_bar ) {
		$token = self::preview_request();
		if ( '' === $token ) {
			return;
		}
		$settings = WPFonts_Settings::get();
		if ( '' === self::preview_url( $settings, $token ) || '' === self::preview_face( $settings, $token ) ) {
			return;
		}
		$wp_admin_bar->add_node(
			array(
				'id'    => 'wpfonts-preview',
				'title' => esc_html(
					sprintf(
						/* translators: %s: previewed font family token. */
						__( '字体预览：%s', 'wpfonts' ),
						$token
					)
				),
				'href'  => esc_url( remove_query_arg( 'wpfonts_preview' ) ),
				'meta'  => array( 'title' => esc_attr__( '退出预览', 'wpfonts' ) ),
			)
		);
	}
}
