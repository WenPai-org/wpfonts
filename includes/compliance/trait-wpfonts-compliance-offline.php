<?php
/**
 * Offline allowlist indexing, family normalization, and fallback checklist rendering.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_Compliance_Offline_Trait {

	/** @var array<string, mixed>|null */
	private static $allowlist_cache = null;

	/**
	 * Deterministic offline fallback against bundled `data/catalog-allowlist.json`.
	 *
	 * @param string[]             $families Normalized families.
	 * @param array<string, mixed> $context  mode, site_name, site_url.
	 * @param string               $reason   Short non-secret fallback code.
	 * @return array<string, mixed>
	 */
	private static function offline_fallback( array $families, array $context, $reason ) {
		$allow = self::load_allowlist();
		$items = array();
		$pass  = 0;
		$unk   = 0;
		foreach ( $families as $fam ) {
			if ( isset( $allow['by_family'][ $fam ] ) ) {
				++$pass;
				$items[] = array(
					'family'             => $fam,
					'found'              => true,
					'name'               => $allow['by_family'][ $fam ]['name'],
					'license_type'       => '文风本地收录目录（离线核验）',
					'bundle_export_safe' => false,
					'status'             => 'pass',
					'reason'             => '已收录于文风本地目录快照，联网后可获取完整 SPDX 与 Ed25519 签章清单。',
				);
			} else {
				++$unk;
				$items[] = array(
					'family'             => $fam,
					'found'              => false,
					'name'               => $fam,
					'license_type'       => null,
					'bundle_export_safe' => false,
					'status'             => 'unknown',
					'reason'             => '未收录于文风本地允许目录，请核实字库授权来源或联网复核。',
				);
			}
		}
		$summary = array(
			'total'                => count( $items ),
			'passCount'            => $pass,
			'swapRecommendedCount' => 0,
			'blockedCount'         => 0,
			'unknownCount'         => $unk,
			'overallStatus'        => $unk > 0 ? 'action_required' : 'pass',
			'mode'                 => $context['mode'],
			'siteName'             => $context['site_name'],
			'siteUrl'              => $context['site_url'],
			'generatedAt'          => gmdate( 'c' ),
		);
		$attest = array(
			'signed'               => false,
			'algorithm'            => 'Ed25519',
			'payloadSha256'        => hash( 'sha256', (string) json_encode( array( 'summary' => $summary, 'items' => $items ) ) ),
			'signature'            => null,
			'publicKeyFingerprint' => null,
		);
		return array(
			'ok'             => true,
			'source'         => 'offline_fallback',
			'fallbackReason' => $reason,
			'detectedCount'  => count( $families ),
			'families'       => $families,
			'summary'        => $summary,
			'attestation'    => $attest,
			'items'          => $items,
			'markdownReport' => self::render_offline_markdown( $summary, $items, $attest ),
		);
	}

	private static function render_offline_markdown( array $summary, array $items, array $attest ) {
		$lines = array(
			'# 主题字体合规清单（离线兜底）',
			'',
			'- 核验来源：文派字库本地目录快照（`data/catalog-allowlist.json`），文风字体（Windfonts，官网 `https://windfonts.com`）',
			'- 站点名称：' . ( '' !== $summary['siteName'] ? $summary['siteName'] : '未指定' ),
			'- 站点地址：' . ( '' !== $summary['siteUrl'] ? $summary['siteUrl'] : '未指定' ),
			'- 生成时间：' . $summary['generatedAt'],
			'- 核验结论：共 ' . $summary['total'] . ' 款字体（本地目录命中 ' . $summary['passCount'] . ' 款，待核实 ' . $summary['unknownCount'] . ' 款）',
			'- Ed25519 签章：离线兜底模式未附加远端签章（本地 SHA-256 摘要 `' . $attest['payloadSha256'] . '`）',
			'',
		);
		if ( array() === $items ) {
			$lines[] = '当前主题与插件设置中未检测到自定义或文风字体声明（仅使用系统回退字体栈）。';
		} else {
			$lines[] = '| 字体族 | 名称 | 状态 | 说明 |';
			$lines[] = '| --- | --- | --- | --- |';
			foreach ( $items as $it ) {
				$st      = 'pass' === $it['status'] ? '已收录' : '待核实';
				$lines[] = sprintf(
					'| `%s` | %s | %s | %s |',
					str_replace( '|', '\\|', (string) $it['family'] ),
					str_replace( '|', '\\|', (string) $it['name'] ),
					$st,
					str_replace( '|', '\\|', (string) $it['reason'] )
				);
			}
		}
		$lines[] = '';
		$lines[] = '联网状态下可获取 `https://api.windfonts.com/v1/compliance/report` 返回的 Ed25519 签章清单；如需商用字体托管或项目级授权管理，可前往文风云（`https://app.windfonts.com`），开源许可归档见文风开源（`https://wenfeng.org`）。';
		return implode( "\n", $lines );
	}

	private static function normalize_family_list( array $raw ) {
		$allow = self::load_allowlist();
		$out   = array();
		$seen  = array();
		foreach ( $raw as $entry ) {
			$token = self::clean_plain( $entry );
			$lower = strtolower( $token );
			if ( '' === $token || isset( self::GENERIC_FAMILIES[ $lower ] ) ) {
				continue;
			}
			if ( isset( $allow['aliases'][ $lower ] ) ) {
				$token = $allow['aliases'][ $lower ];
			} elseif ( isset( $allow['by_family'][ $lower ] ) ) {
				$token = $lower;
			} elseif ( isset( $allow['by_name'][ $lower ] ) ) {
				$token = $allow['by_name'][ $lower ];
			} elseif ( isset( $allow['by_norm'][ $lower ] ) ) {
				$token = $allow['by_norm'][ $lower ];
			} elseif ( 0 === strpos( $lower, 'wenfeng-' ) ) {
				$token = $lower;
			}
			$key = strtolower( $token );
			if ( ! isset( $seen[ $key ] ) ) {
				$seen[ $key ] = true;
				$out[]        = $token;
				if ( count( $out ) >= self::MAX_FAMILIES ) {
					break;
				}
			}
		}
		return $out;
	}

	private static function load_allowlist() {
		if ( null !== self::$allowlist_cache ) {
			return self::$allowlist_cache;
		}
		$idx  = array( 'by_family' => array(), 'by_name' => array(), 'by_norm' => array(), 'aliases' => array() );
		$path = class_exists( 'WPFonts_Catalog', false ) ? WPFonts_Catalog::allowlist_path() : dirname( __DIR__, 2 ) . '/data/catalog-allowlist.json';
		if ( is_readable( $path ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Vendored allowlist JSON.
			$json = json_decode( (string) file_get_contents( $path ), true );
			if ( is_array( $json ) ) {
				foreach ( isset( $json['fonts'] ) && is_array( $json['fonts'] ) ? $json['fonts'] : array() as $row ) {
					if ( ! is_array( $row ) || empty( $row['fontFamily'] ) ) {
						continue;
					}
					$fam  = strtolower( trim( (string) $row['fontFamily'] ) );
					$name = isset( $row['name'] ) ? trim( (string) $row['name'] ) : $fam;
					$norm = isset( $row['normalized'] ) ? strtolower( trim( (string) $row['normalized'] ) ) : '';
					if ( '' !== $fam ) {
						$idx['by_family'][ $fam ] = array( 'name' => $name, 'fontFamily' => $fam );
						if ( '' !== $name ) {
							$idx['by_name'][ strtolower( $name ) ] = $fam;
						}
						if ( '' !== $norm ) {
							$idx['by_norm'][ $norm ] = $fam;
						}
					}
				}
				foreach ( isset( $json['aliases'] ) && is_array( $json['aliases'] ) ? $json['aliases'] : array() as $from => $to ) {
					$src = strtolower( trim( (string) $from ) );
					$dst = strtolower( trim( (string) $to ) );
					if ( '' !== $src && isset( $idx['by_family'][ $dst ] ) ) {
						$idx['aliases'][ $src ] = $dst;
					}
				}
			}
		}
		self::$allowlist_cache = $idx;
		return $idx;
	}

	private static function collect_configured_families( $settings = null ) {
		if ( null === $settings && class_exists( 'WPFonts_Settings', false ) ) {
			$settings = WPFonts_Settings::get();
		}
		if ( ! is_array( $settings ) ) {
			return array();
		}
		$out = array();
		if ( ! empty( $settings['family'] ) && is_string( $settings['family'] ) ) {
			$out[] = $settings['family'];
		}
		$faces = ( class_exists( 'WPFonts_Settings', false ) && method_exists( 'WPFonts_Settings', 'saved_faces' ) )
			? WPFonts_Settings::saved_faces( $settings )
			: ( isset( $settings['faces'] ) && is_array( $settings['faces'] ) ? $settings['faces'] : array() );
		foreach ( $faces as $face ) {
			if ( is_array( $face ) && ! empty( $face['family'] ) ) {
				$out[] = (string) $face['family'];
			}
		}
		foreach ( array( 'cjk_fallback', 'cjk_body', 'cjk_heading' ) as $key ) {
			if ( ! empty( $settings[ $key ] ) && is_string( $settings[ $key ] ) && 0 === strpos( $settings[ $key ], 'cloud:' ) ) {
				$out[] = substr( $settings[ $key ], 6 );
			}
		}
		return $out;
	}

	private static function split_family_list( $value ) {
		$value = preg_replace( '/!important\b/i', '', (string) $value );
		$out   = array();
		foreach ( explode( ',', (string) $value ) as $part ) {
			$token = trim( $part, " \t\n\r\0\x0B\"'" );
			if ( '' === $token || false !== stripos( $token, 'var(' ) || isset( self::GENERIC_FAMILIES[ strtolower( $token ) ] ) ) {
				continue;
			}
			$out[] = $token;
		}
		return $out;
	}

	private static function clean_plain( $raw ) {
		$clean = preg_replace( '/[\x00-\x1F\x7F]+/', ' ', trim( (string) $raw ) );
		return is_string( $clean ) ? trim( $clean ) : '';
	}
}
