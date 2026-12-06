<?php
/**
 * WPFonts Settings cloud-face normalization, probing, and legacy migration helpers.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Settings_Faces_Trait {

	/**
	 * Stored cloud faces, including a single rc.6 face when `faces` was never written.
	 *
	 * An empty `faces` array is explicit: the legacy family is not put back.
	 * Rows without a CSS face are kept so a selection survives until a probe.
	 *
	 * @param array $settings Public settings.
	 * @return array<int,array{family:string,name:string,css_face:string,subset:string}>
	 */
	public static function saved_faces( array $settings ) {
		if ( array_key_exists( 'faces', $settings ) ) {
			return self::clean_stored_faces( $settings['faces'] );
		}
		$legacy = self::legacy_face( $settings );
		return ( null === $legacy ) ? array() : array( $legacy );
	}

	/**
	 * Faces that may be listed and loaded.
	 *
	 * @param array $settings Public settings.
	 * @return array<int,array{family:string,name:string,css_face:string,subset:string}>
	 */
	public static function confirmed_faces( array $settings ) {
		if ( array_key_exists( 'cdn_enabled', $settings ) && empty( $settings['cdn_enabled'] ) ) {
			return array();
		}
		$out = array();
		foreach ( self::saved_faces( $settings ) as $face ) {
			if ( '' !== $face['css_face'] ) {
				$out[] = $face;
			}
		}
		return $out;
	}

	/**
	 * Stable signature for Global Styles. Order does not matter.
	 *
	 * @param mixed $settings Settings row.
	 * @return string
	 */
	public static function faces_signature( $settings ) {
		if ( ! is_array( $settings ) || ! array_key_exists( 'faces', $settings ) ) {
			return '';
		}
		$parts = array();
		foreach ( self::clean_stored_faces( $settings['faces'] ) as $face ) {
			$parts[] = $face['family'] . '|' . $face['css_face'] . '|' . $face['subset'];
		}
		sort( $parts );
		return implode( "\n", $parts );
	}

	/**
	 * One stored face, or null when the family is not wenfeng-*.
	 *
	 * @param mixed $row         Raw row.
	 * @param bool  $require_css True when a CSS face is required.
	 * @return array{family:string,name:string,css_face:string,subset:string}|null
	 */
	public static function normalize_face( $row, $require_css = false ) {
		if ( ! is_array( $row ) || ! class_exists( 'WPFonts_Link', false ) ) {
			return null;
		}
		$family = WPFonts_Link::token( isset( $row['family'] ) ? $row['family'] : '', 80 );
		if ( '' === $family || 0 !== strpos( $family, 'wenfeng-' ) ) {
			return null;
		}
		$css = WPFonts_Link::face_name( isset( $row['css_face'] ) ? $row['css_face'] : '' );
		if ( $require_css && '' === $css ) {
			return null;
		}
		$name = isset( $row['name'] ) ? (string) $row['name'] : '';
		$name = preg_replace( '/[\x00-\x1F\x7F<>]/', '', $name );
		if ( ! is_string( $name ) ) {
			$name = '';
		}
		$name = trim( $name );
		if ( function_exists( 'mb_substr' ) ) {
			$name = mb_substr( $name, 0, 80 );
		} elseif ( strlen( $name ) > 80 ) {
			$name = substr( $name, 0, 80 );
		}
		$subset = isset( $row['subset'] ) ? $row['subset'] : 'zh-common';
		return array(
			'family'   => $family,
			'name'     => $name,
			'css_face' => $css,
			'subset'   => WPFonts_Link::subset( $subset ),
		);
	}

	/**
	 * Probe each requested face. A miss is dropped. A timeout keeps a prior confirmation.
	 *
	 * @param array $settings Public settings. Must include faces.
	 * @return array<int,array{family:string,name:string,css_face:string,subset:string}>
	 */
	private static function probe_face_list( array $settings ) {
		$out   = array();
		$seen  = array();
		$rows  = is_array( $settings['faces'] ) ? $settings['faces'] : array();
		$count = 0;
		foreach ( $rows as $row ) {
			$face = self::normalize_face( $row, false );
			if ( null === $face || isset( $seen[ $face['family'] ] ) ) {
				continue;
			}
			$seen[ $face['family'] ] = true;
			if ( $count >= self::MAX_FACES ) {
				break;
			}
			++$count;
			$probe = WPFonts_Link::probe_family( $settings, $face['family'], $face['subset'] );
			if ( 'ok' === $probe['status'] && '' !== $probe['face'] ) {
				$face['css_face'] = $probe['face'];
				$named            = self::catalog_name( $face['family'] );
				if ( '' !== $named ) {
					$face['name'] = $named;
				}
				if ( '' === $face['name'] ) {
					$face['name'] = $face['css_face'];
				}
				$out[] = $face;
				continue;
			}
			if ( 'unchecked' === $probe['status'] && '' !== $face['css_face'] ) {
				if ( '' === $face['name'] ) {
					$face['name'] = $face['css_face'];
				}
				$out[] = $face;
			}
		}
		return $out;
	}

	/**
	 * Display name from the local catalog snapshot, or empty.
	 *
	 * @param string $token wenfeng-* family.
	 * @return string
	 */
	private static function catalog_name( $token ) {
		if ( ! class_exists( 'WPFonts_Catalog', false ) ) {
			return '';
		}
		foreach ( WPFonts_Catalog::stored_fonts() as $font ) {
			if ( isset( $font['fontFamily'] ) && $font['fontFamily'] === $token && isset( $font['name'] ) ) {
				return trim( (string) $font['name'] );
			}
		}
		return '';
	}

	/**
	 * rc.6 confirmation: one wenfeng-* family whose stylesheet opened.
	 *
	 * @param array $settings Public settings.
	 * @return array{family:string,name:string,css_face:string,subset:string}|null
	 */
	private static function legacy_face( array $settings ) {
		$status = isset( $settings['css_status'] ) ? (string) $settings['css_status'] : '';
		if ( 'ok' !== $status ) {
			return null;
		}
		$face = self::normalize_face(
			array(
				'family'   => isset( $settings['family'] ) ? $settings['family'] : '',
				'name'     => '',
				'css_face' => isset( $settings['css_face'] ) ? $settings['css_face'] : '',
				'subset'   => isset( $settings['subset'] ) ? $settings['subset'] : 'zh-common',
			),
			true
		);
		if ( null === $face ) {
			return null;
		}
		$named = self::catalog_name( $face['family'] );
		if ( '' !== $named ) {
			$face['name'] = $named;
		}
		if ( '' === $face['name'] ) {
			$face['name'] = $face['css_face'];
		}
		return $face;
	}

	/**
	 * Deduped wenfeng-* rows. A CSS face may be empty.
	 *
	 * @param mixed $rows Raw list.
	 * @return array<int,array{family:string,name:string,css_face:string,subset:string}>
	 */
	private static function clean_stored_faces( $rows ) {
		$out  = array();
		$seen = array();
		if ( ! is_array( $rows ) ) {
			return $out;
		}
		foreach ( $rows as $row ) {
			$face = self::normalize_face( $row, false );
			if ( null === $face || isset( $seen[ $face['family'] ] ) ) {
				continue;
			}
			$seen[ $face['family'] ] = true;
			$out[]                   = $face;
			if ( count( $out ) >= self::MAX_FACES ) {
				break;
			}
		}
		return $out;
	}
}
