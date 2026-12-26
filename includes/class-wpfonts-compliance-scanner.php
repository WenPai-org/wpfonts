<?php
/**
 * Theme & plugin font compliance scanner with Ed25519 remote attestation and offline fallback.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/compliance/trait-wpfonts-compliance-offline.php';

/**
 * Scans active theme CSS/theme.json and WPFonts settings for font compliance.
 */
class WPFonts_Compliance_Scanner {

	use WPFonts_Compliance_Offline_Trait;

	const REPORT_URL          = 'https://api.windfonts.com/v1/compliance/report';
	const MAX_FAMILIES        = 60;
	const REMOTE_MAX_FAMILIES = 50;
	const TIMEOUT             = 15;
	const AJAX_ACTION         = 'wpfonts_compliance_scan';
	const NONCE_ACTION        = 'wpfonts_compliance_scan';

	const GENERIC_FAMILIES = array(
		'sans-serif' => true, 'serif' => true, 'monospace' => true, 'cursive' => true,
		'fantasy' => true, 'system-ui' => true, 'ui-sans-serif' => true, 'ui-serif' => true,
		'ui-monospace' => true, 'ui-rounded' => true, 'emoji' => true, 'math' => true,
		'fangsong' => true, '-apple-system' => true, 'blinkmacsystemfont' => true,
		'inherit' => true, 'initial' => true, 'unset' => true, 'revert' => true,
		'revert-layer' => true, 'normal' => true, 'none' => true, 'auto' => true,
	);

	/** Enqueue tools-tab compliance scan script. */
	public static function enqueue_assets() {
		wp_enqueue_script(
			'wpfonts-compliance-scan',
			WPFONTS_DIR_URL . 'assets/js/wpfonts-admin-parts/04-compliance-scan.js',
			array( 'wpfonts-admin' ),
			WPFONTS_VERSION,
			true
		);
		wp_localize_script(
			'wpfonts-compliance-scan',
			'wpfontsCompliance',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::NONCE_ACTION ),
			)
		);
	}

	/** Admin-only AJAX handler for one-click theme font compliance scan. */
	public static function ajax_scan() {
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( '你没有权限执行合规扫描。', 'wpfonts' ) ), 403 );
			return;
		}
		if ( function_exists( 'check_ajax_referer' ) ) {
			check_ajax_referer( self::NONCE_ACTION );
		}
		wp_send_json_success( self::scan_current_site() );
	}

	/** Scan active theme and configured WPFonts families on the current site. */
	public static function scan_current_site( array $options = array() ) {
		$dirs     = isset( $options['theme_dirs'] ) && is_array( $options['theme_dirs'] ) ? $options['theme_dirs'] : array();
		$settings = isset( $options['settings'] ) && is_array( $options['settings'] ) ? $options['settings'] : null;
		$families = self::collect_families( $dirs, $settings );
		$context  = array(
			'mode'      => isset( $options['mode'] ) ? (string) $options['mode'] : 'online',
			'site_name' => isset( $options['site_name'] ) ? (string) $options['site_name'] : ( function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : '' ),
			'site_url'  => isset( $options['site_url'] ) ? (string) $options['site_url'] : ( function_exists( 'home_url' ) ? (string) home_url( '/' ) : '' ),
		);
		return self::scan( $families, array_merge( $options, $context ) );
	}

	/** Collect unique declared font families from theme files and WPFonts settings (max 60). */
	public static function collect_families( array $theme_dirs = array(), $settings = null ) {
		if ( array() === $theme_dirs ) {
			if ( function_exists( 'get_stylesheet_directory' ) ) {
				$theme_dirs[] = (string) get_stylesheet_directory();
			}
			if ( function_exists( 'get_template_directory' ) ) {
				$parent = (string) get_template_directory();
				if ( '' !== $parent && ! in_array( $parent, $theme_dirs, true ) ) {
					$theme_dirs[] = $parent;
				}
			}
		}
		$raw = array();
		foreach ( $theme_dirs as $dir ) {
			$dir = rtrim( (string) $dir, '/\\' );
			if ( '' === $dir || ! is_dir( $dir ) ) {
				continue;
			}
			if ( is_readable( $dir . '/style.css' ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local theme file.
				$raw = array_merge( $raw, self::extract_from_css( (string) file_get_contents( $dir . '/style.css' ) ) );
			}
			if ( is_readable( $dir . '/theme.json' ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local theme file.
				$raw = array_merge( $raw, self::extract_from_theme_json( (string) file_get_contents( $dir . '/theme.json' ) ) );
			}
		}
		return self::normalize_family_list( array_merge( $raw, self::collect_configured_families( $settings ) ) );
	}

	/** Extract declared font-family tokens from a CSS string. */
	public static function extract_from_css( $css ) {
		$css = preg_replace( '/\/\*.*?\*\//s', '', (string) $css );
		if ( ! is_string( $css ) || '' === trim( $css ) ) {
			return array();
		}
		$found = array();
		if ( preg_match_all( '/font-family\s*:\s*([^;}{]+)/i', $css, $matches ) ) {
			foreach ( $matches[1] as $decl ) {
				$found = array_merge( $found, self::split_family_list( $decl ) );
			}
		}
		return $found;
	}

	/** Extract declared font families from a WordPress `theme.json` string. */
	public static function extract_from_theme_json( $json ) {
		$data = json_decode( (string) $json, true );
		if ( ! is_array( $data ) ) {
			return array();
		}
		$found = array();
		$defs  = isset( $data['settings']['typography']['fontFamilies'] ) && is_array( $data['settings']['typography']['fontFamilies'] )
			? $data['settings']['typography']['fontFamilies'] : array();
		$rows  = array();
		foreach ( $defs as $k => $entry ) {
			if ( is_string( $k ) && is_array( $entry ) && ! isset( $entry['fontFamily'] ) ) {
				foreach ( $entry as $nested ) {
					if ( is_array( $nested ) ) {
						$rows[] = $nested;
					}
				}
			} elseif ( is_array( $entry ) ) {
				$rows[] = $entry;
			}
		}
		foreach ( $rows as $row ) {
			if ( isset( $row['fontFamily'] ) && is_string( $row['fontFamily'] ) ) {
				$found = array_merge( $found, self::split_family_list( $row['fontFamily'] ) );
			}
			if ( isset( $row['slug'] ) && is_string( $row['slug'] ) && 0 === strpos( strtolower( trim( $row['slug'] ) ), 'wenfeng-' ) ) {
				$found[] = $row['slug'];
			}
			if ( isset( $row['fontFace'] ) && is_array( $row['fontFace'] ) ) {
				foreach ( $row['fontFace'] as $face ) {
					if ( is_array( $face ) && isset( $face['fontFamily'] ) && is_string( $face['fontFamily'] ) ) {
						$found = array_merge( $found, self::split_family_list( $face['fontFamily'] ) );
					}
				}
			}
		}
		if ( isset( $data['styles']['typography']['fontFamily'] ) && is_string( $data['styles']['typography']['fontFamily'] ) ) {
			$found = array_merge( $found, self::split_family_list( $data['styles']['typography']['fontFamily'] ) );
		}
		if ( isset( $data['styles']['elements'] ) && is_array( $data['styles']['elements'] ) ) {
			foreach ( $data['styles']['elements'] as $el ) {
				if ( is_array( $el ) && isset( $el['typography']['fontFamily'] ) && is_string( $el['typography']['fontFamily'] ) ) {
					$found = array_merge( $found, self::split_family_list( $el['typography']['fontFamily'] ) );
				}
			}
		}
		return $found;
	}

	/** Run online compliance check via api.windfonts.com, degrading safely to local allowlist. */
	public static function scan( array $families, array $options = array() ) {
		$normalized = self::normalize_family_list( $families );
		$context    = array(
			'mode'      => ( isset( $options['mode'] ) && 'offline_bundle' === $options['mode'] ) ? 'offline_bundle' : 'online',
			'site_name' => self::clean_plain( isset( $options['site_name'] ) ? $options['site_name'] : '' ),
			'site_url'  => self::clean_plain( isset( $options['site_url'] ) ? $options['site_url'] : '' ),
		);
		$remote_fams = array();
		$local_only  = array();
		foreach ( $normalized as $fam ) {
			if ( preg_match( '/^wenfeng-[a-z0-9-]+$/', $fam ) ) {
				if ( count( $remote_fams ) < self::REMOTE_MAX_FAMILIES ) {
					$remote_fams[] = $fam;
				}
			} else {
				$local_only[] = $fam;
			}
		}
		$offline_forced = ! empty( $options['offline'] )
			|| ( defined( 'WP_HTTP_BLOCK_EXTERNAL' ) && WP_HTTP_BLOCK_EXTERNAL )
			|| ( class_exists( 'WPFonts_Ecosystem', false ) && ! WPFonts_Ecosystem::is_service_enabled( 'windfonts_cloud' ) );

		if ( ! $offline_forced && array() !== $remote_fams ) {
			$remote = self::call_remote( $remote_fams, $context, isset( $options['transport'] ) ? $options['transport'] : null );
			if ( is_array( $remote ) ) {
				return self::merge_local_advisories( $remote, $local_only, $normalized );
			}
			return self::offline_fallback( $normalized, $context, 'remote_unavailable' );
		}
		$reason = $offline_forced ? 'offline_mode' : ( array() === $normalized ? 'no_fonts_detected' : 'no_wenfeng_families' );
		return self::offline_fallback( $normalized, $context, $reason );
	}

	/** Build wire payload & WP HTTP args (redirection=0, timeout=15, optional ecosystem key). */
	public static function build_request_args( array $families, array $context = array() ) {
		$site_url = isset( $context['site_url'] ) ? (string) $context['site_url'] : '';
		$payload  = array(
			'families'  => array_values( $families ),
			'mode'      => ( isset( $context['mode'] ) && 'offline_bundle' === $context['mode'] ) ? 'offline_bundle' : 'online',
			'site_name' => isset( $context['site_name'] ) ? (string) $context['site_name'] : '',
			'site_url'  => $site_url,
		);
		$host = '' !== $site_url ? ( function_exists( 'wp_parse_url' ) ? wp_parse_url( $site_url, PHP_URL_HOST ) : parse_url( $site_url, PHP_URL_HOST ) ) : '';
		if ( is_string( $host ) && '' !== trim( $host ) ) {
			$payload['domain'] = strtolower( trim( $host ) );
		}
		$headers = array( 'Content-Type' => 'application/json', 'Accept' => 'application/json' );
		$eco_key = self::ecosystem_key();
		if ( '' !== $eco_key ) {
			$headers['X-WindFonts-Ecosystem-Key'] = $eco_key;
		}
		$encoded = function_exists( 'wp_json_encode' ) ? wp_json_encode( $payload ) : json_encode( $payload );
		return array(
			'timeout'             => self::TIMEOUT,
			'redirection'         => 0,
			'limit_response_size' => 1048576,
			'headers'             => $headers,
			'body'                => is_string( $encoded ) ? $encoded : '{}',
		);
	}

	private static function ecosystem_key() {
		$raw = '';
		if ( defined( 'WPFONTS_WINDFONTS_ECOSYSTEM_KEY' ) && is_string( WPFONTS_WINDFONTS_ECOSYSTEM_KEY ) ) {
			$raw = WPFONTS_WINDFONTS_ECOSYSTEM_KEY;
		} else {
			$env = getenv( 'WINDFONTS_ECOSYSTEM_KEY' );
			if ( is_string( $env ) ) {
				$raw = $env;
			}
		}
		$clean = preg_replace( '/[\x00-\x20\x7F]+/', '', trim( $raw ) );
		return is_string( $clean ) ? $clean : '';
	}

	private static function call_remote( array $families, array $context, $transport = null ) {
		$args = self::build_request_args( $families, $context );
		if ( is_callable( $transport ) ) {
			$res = call_user_func( $transport, self::REPORT_URL, $args );
		} elseif ( function_exists( 'wp_remote_post' ) ) {
			// wenpai-lint-disable-next-line no-sync-http-on-render -- triggered only by wp_ajax_wpfonts_compliance_scan.
			$res = wp_remote_post( self::REPORT_URL, $args );
		} else {
			return null;
		}
		if ( ! is_array( $res ) || ( function_exists( 'is_wp_error' ) && is_wp_error( $res ) ) ) {
			return null;
		}
		$code = function_exists( 'wp_remote_retrieve_response_code' ) ? (int) wp_remote_retrieve_response_code( $res ) : ( isset( $res['response']['code'] ) ? (int) $res['response']['code'] : 0 );
		if ( 200 !== $code ) {
			return null;
		}
		$body = function_exists( 'wp_remote_retrieve_body' ) ? (string) wp_remote_retrieve_body( $res ) : ( isset( $res['body'] ) ? (string) $res['body'] : '' );
		$data = json_decode( $body, true );
		if ( ! is_array( $data ) || ! isset( $data['items'] ) || ! is_array( $data['items'] ) ) {
			return null;
		}
		return array(
			'ok'             => true,
			'source'         => 'remote_api',
			'summary'        => isset( $data['summary'] ) && is_array( $data['summary'] ) ? $data['summary'] : array(),
			'attestation'    => isset( $data['attestation'] ) && is_array( $data['attestation'] ) ? $data['attestation'] : array( 'signed' => false, 'algorithm' => '', 'signature' => null ),
			'items'          => $data['items'],
			'markdownReport' => isset( $data['markdownReport'] ) && is_string( $data['markdownReport'] ) ? $data['markdownReport'] : '',
		);
	}

	private static function merge_local_advisories( array $remote, array $local_only, array $all ) {
		$remote['families']      = $all;
		$remote['detectedCount'] = count( $all );
		if ( array() === $local_only ) {
			return $remote;
		}
		$extra = array( '', '## 主题声明的其他非文风字体（需自行核实授权）', '' );
		foreach ( $local_only as $name ) {
			$remote['items'][] = array(
				'family' => $name, 'found' => false, 'name' => $name, 'license_type' => null,
				'bundle_export_safe' => false, 'status' => 'unknown',
				'reason' => '主题声明的非文风字体，未收录于文风开源目录，请自行核实商用授权。',
			);
			$extra[] = '- `' . str_replace( '`', '', $name ) . '`：未收录于文风开源目录，请核实授权来源。';
		}
		if ( '' !== $remote['markdownReport'] ) {
			$remote['markdownReport'] .= "\n" . implode( "\n", $extra );
		}
		return $remote;
	}
}
