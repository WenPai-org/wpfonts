<?php
/**
 * WPFonts CJK stack parser, category-tuned OS fallback stacks, and SFNT metric-override rules.
 *
 * Reduces layout shift and style flash on weak networks by pairing built-in flagship
 * Chinese webfonts with matching local OS font stacks and `@font-face` metric overrides.
 *
 * @package WPFonts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WPFonts_CJK_Fallbacks_Trait {

	/**
	 * Category-matched local OS fallback stacks.
	 *
	 * @return array<string, array{local:string,stack:string}>
	 */
	private static function fallback_groups() {
		return array(
			'sans-sc'  => array(
				'local' => 'local("PingFang SC"),local("Hiragino Sans GB"),local("Microsoft YaHei"),local("HarmonyOS Sans SC"),local("Noto Sans CJK SC")',
				'stack' => '"PingFang SC","Hiragino Sans GB","Microsoft YaHei","HarmonyOS Sans SC","Noto Sans CJK SC",sans-serif',
			),
			'sans-tc'  => array(
				'local' => 'local("PingFang TC"),local("Microsoft JhengHei"),local("Heiti TC"),local("Noto Sans CJK TC")',
				'stack' => '"PingFang TC","Microsoft JhengHei","Heiti TC","Noto Sans CJK TC",sans-serif',
			),
			'sans-hk'  => array(
				'local' => 'local("PingFang HK"),local("PingFang TC"),local("Microsoft JhengHei"),local("Noto Sans CJK HK")',
				'stack' => '"PingFang HK","PingFang TC","Microsoft JhengHei","Noto Sans CJK HK",sans-serif',
			),
			'sans-jp'  => array(
				'local' => 'local("Hiragino Sans"),local("Hiragino Kaku Gothic ProN"),local("Yu Gothic UI"),local("Meiryo"),local("Noto Sans CJK JP")',
				'stack' => '"Hiragino Sans","Hiragino Kaku Gothic ProN","Yu Gothic UI","Meiryo","Noto Sans CJK JP",sans-serif',
			),
			'serif-sc' => array(
				'local' => 'local("Songti SC"),local("STSong"),local("SimSun"),local("Noto Serif CJK SC")',
				'stack' => '"Songti SC","STSong","SimSun","Noto Serif CJK SC",serif',
			),
			'serif-tc' => array(
				'local' => 'local("Songti TC"),local("PMingLiU"),local("Hiragino Mincho ProN"),local("Noto Serif CJK TC")',
				'stack' => '"Songti TC","PMingLiU","Hiragino Mincho ProN","Noto Serif CJK TC",serif',
			),
			'kai'      => array(
				'local' => 'local("Kaiti SC"),local("STKaiti"),local("KaiTi"),local("BiauKai")',
				'stack' => '"Kaiti SC","STKaiti","KaiTi","BiauKai",cursive',
			),
			'mono-cjk' => array(
				'local' => 'local("Menlo"),local("Consolas"),local("Noto Sans Mono CJK SC"),local("PingFang SC")',
				'stack' => 'ui-monospace,"SFMono-Regular",Menlo,Consolas,"Noto Sans Mono CJK SC",monospace',
			),
		);
	}

	/**
	 * Built-in flagship Chinese webfont profiles (exact SFNT-measured metric overrides).
	 *
	 * @return array<string, array{group:string,metrics?:array<int,string>}>
	 */
	private static function flagship_profiles() {
		return array(
			'syhtcn'  => array( 'group' => 'sans-sc', 'metrics' => array( '100.13%', '115.85%', '28.76%', '0.00%' ) ),
			'syhtsc'  => array( 'group' => 'sans-sc', 'metrics' => array( '100.13%', '115.85%', '28.76%', '0.00%' ) ),
			'syhtcjk' => array( 'group' => 'sans-sc', 'metrics' => array( '100.13%', '87.88%', '11.98%', '49.93%' ) ),
			'syhttw'  => array( 'group' => 'sans-tc', 'metrics' => array( '100.13%', '115.85%', '28.76%', '0.00%' ) ),
			'syhttc'  => array( 'group' => 'sans-tc', 'metrics' => array( '100.13%', '115.85%', '28.76%', '0.00%' ) ),
			'syhthk'  => array( 'group' => 'sans-hk', 'metrics' => array( '100.13%', '115.85%', '28.76%', '0.00%' ) ),
			'syhtjp'  => array( 'group' => 'sans-jp', 'metrics' => array( '100.13%', '115.85%', '28.76%', '0.00%' ) ),
			'albbpht' => array( 'group' => 'sans-sc', 'metrics' => array( '98.64%', '106.45%', '32.64%', '0.00%' ) ),
			'ddjbt'   => array( 'group' => 'sans-sc', 'metrics' => array( '100.67%', '94.76%', '24.44%', '0.00%' ) ),
			'xwxxh'   => array( 'group' => 'sans-sc', 'metrics' => array( '100.38%', '87.66%', '11.97%', '0.00%' ) ),
			'ibmps'   => array( 'group' => 'sans-sc', 'metrics' => array( '100.57%', '87.50%', '11.93%', '99.44%' ) ),
			'ibmpstc' => array( 'group' => 'sans-tc', 'metrics' => array( '100.57%', '87.50%', '11.93%', '99.44%' ) ),
			'ibmpsjp' => array( 'group' => 'sans-jp', 'metrics' => array( '100.57%', '87.50%', '11.93%', '99.44%' ) ),
			'misa'    => array( 'group' => 'sans-sc', 'metrics' => array( '100.10%', '104.29%', '28.17%', '0.00%' ) ),
			'dyh'     => array( 'group' => 'sans-sc', 'metrics' => array( '79.98%', '121.28%', '28.76%', '0.00%' ) ),
			'zkklt'   => array( 'group' => 'sans-sc', 'metrics' => array( '100.51%', '85.47%', '14.03%', '14.03%' ) ),
			'systcn'  => array( 'group' => 'serif-sc', 'metrics' => array( '100.52%', '114.51%', '28.45%', '0.00%' ) ),
			'systsc'  => array( 'group' => 'serif-sc', 'metrics' => array( '100.58%', '114.43%', '28.43%', '0.00%' ) ),
			'systtc'  => array( 'group' => 'serif-tc', 'metrics' => array( '100.58%', '114.43%', '28.43%', '0.00%' ) ),
			'systhk'  => array( 'group' => 'serif-tc', 'metrics' => array( '100.58%', '114.43%', '28.43%', '0.00%' ) ),
			'systjp'  => array( 'group' => 'serif-tc', 'metrics' => array( '100.58%', '114.43%', '28.43%', '0.00%' ) ),
			'xwwk'    => array( 'group' => 'kai', 'metrics' => array( '100.31%', '92.51%', '25.52%', '0.00%' ) ),
			'xwwkb'   => array( 'group' => 'kai', 'metrics' => array( '99.75%', '91.33%', '28.97%', '0.00%' ) ),
			'xwwkgb'  => array( 'group' => 'kai', 'metrics' => array( '100.32%', '92.50%', '25.52%', '0.00%' ) ),
			'xwwktc'  => array( 'group' => 'serif-tc', 'metrics' => array( '100.58%', '92.23%', '24.27%', '0.00%' ) ),
			'zmxs'    => array( 'group' => 'kai', 'metrics' => array( '88.58%', '99.35%', '13.55%', '0.00%' ) ),
			'zjgljt'  => array( 'group' => 'kai', 'metrics' => array( '105.25%', '94.54%', '19.48%', '0.00%' ) ),
			'sydkmjp' => array( 'group' => 'mono-cjk', 'metrics' => array( '102.27%', '114.89%', '27.77%', '0.00%' ) ),
			'xwwkdk'  => array( 'group' => 'mono-cjk' ),
			'xwwkbc'  => array( 'group' => 'mono-cjk' ),
			'minmjp'  => array( 'group' => 'mono-cjk' ),
			'fzss'    => array( 'group' => 'serif-sc' ),
			'fzbs'    => array( 'group' => 'serif-sc' ),
			'fzxbs'   => array( 'group' => 'serif-sc' ),
			'fzkt'    => array( 'group' => 'kai' ),
		);
	}

	/**
	 * Resolve a flagship fallback profile by family name or `wenfeng-*` / `windfonts-*` slug.
	 *
	 * @param string $identifier CSS family name or catalog slug.
	 * @param string $hint_slug  Optional explicit slug hint.
	 * @return array{slug:string,local:string,stack:string,metrics:array<string,string>}|null
	 */
	public static function flagship_profile( $identifier, $hint_slug = '' ) {
		$profiles = self::flagship_profiles();
		$groups   = self::fallback_groups();
		$slug     = '';

		foreach ( array( $hint_slug, $identifier ) as $candidate ) {
			$norm = strtolower( trim( (string) $candidate, " \t\n\r\0\x0B\"'" ) );
			if ( '' === $norm ) {
				continue;
			}
			$norm = (string) preg_replace( '/^(?:cloud:|pkg:|wenfeng-|windfonts-|wf-)/i', '', $norm );
			if ( isset( $profiles[ $norm ] ) ) {
				$slug = $norm;
				break;
			}
		}

		if ( '' === $slug ) {
			return null;
		}
		$entry = $profiles[ $slug ];
		$group = isset( $groups[ $entry['group'] ] ) ? $groups[ $entry['group'] ] : $groups['sans-sc'];
		$met   = array();
		if ( isset( $entry['metrics'] ) && 4 === count( $entry['metrics'] ) ) {
			$met = array(
				'size-adjust'       => $entry['metrics'][0],
				'ascent-override'   => $entry['metrics'][1],
				'descent-override'  => $entry['metrics'][2],
				'line-gap-override' => $entry['metrics'][3],
			);
		}
		return array(
			'slug'    => $slug,
			'local'   => $group['local'],
			'stack'   => $group['stack'],
			'metrics' => $met,
		);
	}

	/**
	 * Build a metric-matched local `@font-face` (`"<family> Fallback"`) for flagship fonts.
	 *
	 * @param string $family    Safe CSS family name.
	 * @param string $hint_slug Optional slug hint.
	 * @return string
	 */
	public static function fallback_face_rule( $family, $hint_slug = '' ) {
		$safe = self::safe_family( $family );
		if ( '' === $safe ) {
			return '';
		}
		$profile = self::flagship_profile( $safe, $hint_slug );
		if ( null === $profile || array() === $profile['metrics'] ) {
			return '';
		}
		$m = $profile['metrics'];
		return '@font-face{font-family:"' . $safe . ' Fallback";src:' . $profile['local'] . ';size-adjust:' . $m['size-adjust'] . ';ascent-override:' . $m['ascent-override'] . ';descent-override:' . $m['descent-override'] . ';line-gap-override:' . $m['line-gap-override'] . ';}';
	}

	/**
	 * Compose `"<family>"` plus tailored local fallback stack (or `,sans-serif` for unknown families).
	 *
	 * @param string $family    Safe CSS family name.
	 * @param string $hint_slug Optional slug hint.
	 * @return string
	 */
	public static function family_with_local_fallback( $family, $hint_slug = '' ) {
		$safe = self::safe_family( $family );
		if ( '' === $safe ) {
			return '';
		}
		$quoted  = self::quote_family( $safe );
		$profile = self::flagship_profile( $safe, $hint_slug );
		if ( null === $profile ) {
			return $quoted . ',sans-serif';
		}
		if ( array() !== $profile['metrics'] ) {
			return $quoted . ',' . self::quote_family( $safe . ' Fallback' ) . ',' . $profile['stack'];
		}
		return $quoted . ',' . $profile['stack'];
	}

	/**
	 * Split a font stack on commas that are not inside quotes or parentheses.
	 *
	 * @param string $value Stack without `!important`.
	 * @return string[]
	 */
	private static function split_stack( $value ) {
		$parts = array();
		$buf   = '';
		$quote = '';
		$depth = 0;
		$len   = strlen( (string) $value );
		for ( $i = 0; $i < $len; $i++ ) {
			$ch = $value[ $i ];
			if ( '' !== $quote ) {
				$buf .= $ch;
				if ( $ch === $quote && ( 0 === $i || '\\' !== $value[ $i - 1 ] ) ) {
					$quote = '';
				}
				continue;
			}
			if ( '"' === $ch || "'" === $ch ) {
				$quote = $ch;
				$buf  .= $ch;
				continue;
			}
			if ( '(' === $ch ) {
				++$depth;
				$buf .= $ch;
				continue;
			}
			if ( ')' === $ch && $depth > 0 ) {
				--$depth;
				$buf .= $ch;
				continue;
			}
			if ( ',' === $ch && 0 === $depth ) {
				$part = trim( $buf );
				if ( '' !== $part ) {
					$parts[] = $part;
				}
				$buf = '';
				continue;
			}
			$buf .= $ch;
		}
		$part = trim( $buf );
		if ( '' !== $part ) {
			$parts[] = $part;
		}
		return $parts;
	}

	/**
	 * Whether this token is a generic family or a CSS-wide keyword.
	 *
	 * @param string $part One stack token.
	 * @return bool
	 */
	private static function is_generic( $part ) {
		$part = strtolower( self::unquote( $part ) );
		return in_array(
			$part,
			array(
				'serif',
				'sans-serif',
				'monospace',
				'cursive',
				'fantasy',
				'system-ui',
				'ui-serif',
				'ui-sans-serif',
				'ui-monospace',
				'ui-rounded',
				'emoji',
				'math',
				'fangsong',
				'inherit',
				'initial',
				'unset',
				'revert',
				'revert-layer',
			),
			true
		);
	}

	/**
	 * Whether this token is `inherit`, `initial`, `unset`, or `revert`.
	 *
	 * @param string $part One stack token.
	 * @return bool
	 */
	private static function is_css_wide( $part ) {
		$part = strtolower( self::unquote( $part ) );
		return in_array( $part, array( 'inherit', 'initial', 'unset', 'revert', 'revert-layer' ), true );
	}

	/**
	 * Whether two tokens name the same family.
	 *
	 * @param string $part   One stack token.
	 * @param string $family CSS family name, unquoted.
	 * @return bool
	 */
	private static function same_family( $part, $family ) {
		return 0 === strcasecmp( self::unquote( $part ), (string) $family );
	}

	/**
	 * Drop one pair of matching quotes.
	 *
	 * @param string $part Token.
	 * @return string
	 */
	private static function unquote( $part ) {
		$part = trim( (string) $part );
		$len  = strlen( $part );
		if ( $len >= 2 ) {
			$quote = $part[0];
			if ( ( '"' === $quote || "'" === $quote ) && $part[ $len - 1 ] === $quote ) {
				return substr( $part, 1, -1 );
			}
		}
		return $part;
	}

	/**
	 * Family name safe to place in a stylesheet, or empty.
	 *
	 * @param string $family Raw family.
	 * @return string
	 */
	private static function safe_family( $family ) {
		if ( ! class_exists( 'WPFonts_Library', false ) ) {
			return '';
		}
		$family = WPFonts_Library::plain_family( $family );
		if ( '' === $family || false !== strpos( $family, ',' ) ) {
			return '';
		}
		return $family;
	}

	/**
	 * Double-quoted family.
	 *
	 * @param string $family Safe family name.
	 * @return string
	 */
	private static function quote_family( $family ) {
		return '"' . $family . '"';
	}
}
