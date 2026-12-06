<?php
/**
 * WPFonts Link enterprise custom CNAME validation, host resolution, and browser probe metadata.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Link_Hosts_Trait {

	/**
	 * Hostname for a region id, or validated enterprise custom_cdn_host when set.
	 *
	 * Compatible with single-argument `host( $region )` calls (which always
	 * resolve to the official built-in WindFonts host for `$region`).
	 *
	 * @param mixed      $region   Region id.
	 * @param array|null $settings Optional public settings row.
	 * @return string
	 */
	public static function host( $region, $settings = null ) {
		if ( is_array( $settings ) && isset( $settings['custom_cdn_host'] ) ) {
			$custom = self::clean_custom_host( $settings['custom_cdn_host'] );
			if ( '' !== $custom ) {
				return $custom;
			}
		}
		$region = self::region( $region );
		return self::HOSTS[ $region ];
	}

	/**
	 * Validate an optional enterprise custom CNAME into a strict lowercase FQDN, or empty.
	 *
	 * Strips optional leading `https://` and a single trailing `/` only when no path
	 * segment is present. Rejects `http://`, paths, ports, query strings, fragments,
	 * userinfo, IPv4/IPv6/octal literals, `localhost`, and `.local`/`.internal` suffixes.
	 *
	 * @param mixed $raw Candidate hostname or `https://hostname/`.
	 * @return string
	 */
	public static function clean_custom_host( $raw ) {
		if ( ! is_scalar( $raw ) ) {
			return '';
		}
		$val = strtolower( trim( (string) $raw ) );
		if ( '' === $val || 1 === preg_match( '/[\s\x00-\x20\x7F\\\\?#@\[\]]/', $val ) ) {
			return '';
		}
		if ( 0 === strpos( $val, 'https://' ) ) {
			$val = substr( $val, 8 );
		} elseif ( 1 === preg_match( '#^[a-z][a-z0-9+.-]*://#', $val ) ) {
			return '';
		}
		if ( '' === $val || '/' === $val[0] ) {
			return '';
		}
		if ( '/' === substr( $val, -1 ) && false === strpos( substr( $val, 0, -1 ), '/' ) ) {
			$val = substr( $val, 0, -1 );
		}
		if ( '' === $val || strlen( $val ) > 253 || false !== strpos( $val, '/' ) || false !== strpos( $val, ':' ) ) {
			return '';
		}
		if ( ! preg_match( '/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)+$/', $val ) ) {
			return '';
		}
		if ( false !== filter_var( $val, FILTER_VALIDATE_IP ) ) {
			return '';
		}
		$labels = explode( '.', $val );
		$tld    = (string) end( $labels );
		if ( 1 === preg_match( '/^\d+$/', $tld ) ) {
			return '';
		}
		if ( in_array( $tld, array( 'localhost', 'local', 'internal', 'localdomain', 'intranet', 'lan' ), true ) ) {
			return '';
		}
		if ( '.home.arpa' === substr( $val, -10 ) || 'home.arpa' === $val ) {
			return '';
		}
		return $val;
	}

	/**
	 * Whether a normalized lowercase hostname is one of the official built-in WindFonts CDN hosts.
	 *
	 * @param string $host Candidate hostname.
	 * @return bool
	 */
	public static function is_official_host( $host ) {
		return in_array( strtolower( trim( (string) $host ) ), array_values( self::HOSTS ), true );
	}

	/**
	 * Official WindFonts CDN hosts plus the validated `custom_cdn_host` from `$settings` when supplied.
	 *
	 * @param array|null $settings Optional public settings row.
	 * @return string[]
	 */
	public static function allowed_hosts( $settings = null ) {
		$hosts = array_values( self::HOSTS );
		if ( is_array( $settings ) && isset( $settings['custom_cdn_host'] ) ) {
			$custom = self::clean_custom_host( $settings['custom_cdn_host'] );
			if ( '' !== $custom && ! in_array( $custom, $hosts, true ) ) {
				$hosts[] = $custom;
			}
		}
		return $hosts;
	}

	/**
	 * Built-in line definitions for the admin browser speed probe (never includes custom_cdn_host).
	 *
	 * Stage 1 marks `auto` (`cdn.windfonts.com`) and `pro` (`pro.windfonts.com`) as `enabled => false`
	 * until public DNS cutover completes; filterable via `wpfonts_enabled_probe_regions`.
	 *
	 * @return array<int, array{id:string,label:string,host:string,enabled:bool}>
	 */
	public static function probe_lines() {
		$enabled = self::DEFAULT_ENABLED_PROBE_REGIONS;
		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'wpfonts_enabled_probe_regions', $enabled );
			if ( is_array( $filtered ) ) {
				$enabled = $filtered;
			}
		}
		$tr     = static function ( $text ) {
			return function_exists( '__' ) ? __( $text, 'wpfonts' ) : $text;
		};
		$labels = array(
			'cn'   => $tr( '中国大陆' ),
			'hk'   => $tr( '中国香港' ),
			'en'   => $tr( '国际' ),
			'jp'   => $tr( '日本' ),
			'auto' => $tr( '智能全球双线' ),
			'pro'  => $tr( '商业高速专线' ),
		);
		$out    = array();
		foreach ( self::HOSTS as $id => $host ) {
			$out[] = array(
				'id'      => $id,
				'label'   => isset( $labels[ $id ] ) ? $labels[ $id ] : $id,
				'host'    => $host,
				'enabled' => in_array( $id, $enabled, true ),
			);
		}
		return $out;
	}

	/**
	 * Whether a stylesheet URL or settings row requires `crossorigin="anonymous"` (`pro` line).
	 *
	 * @param string     $url      Stylesheet URL.
	 * @param array|null $settings Optional settings row.
	 * @return bool
	 */
	public static function needs_crossorigin_stylesheet( $url, $settings = null ) {
		if ( is_array( $settings ) && isset( $settings['region'] ) && 'pro' === strtolower( (string) $settings['region'] ) ) {
			return true;
		}
		$parts = parse_url( (string) $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- CLI test compatibility.
		if ( is_array( $parts ) && ! empty( $parts['host'] ) ) {
			return 'pro.windfonts.com' === strtolower( (string) $parts['host'] );
		}
		return false;
	}
}
