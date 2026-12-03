<?php
/**
 * Global Styles sync, post persistence, and cache assertions for global-styles.php.
 */

$assert( false === WPFonts_Global_Styles::settings_need_sync(
	array(
		'css_status'  => 'ok',
		'css_face'    => 'windfonts-ibmps',
		'family'      => 'wenfeng-ibmps',
		'cdn_enabled' => 1,
		'key_checked' => 1,
	),
	array(
		'css_status'  => 'ok',
		'css_face'    => 'windfonts-ibmps',
		'family'      => 'wenfeng-ibmps',
		'cdn_enabled' => 1,
		'key_checked' => 9,
	)
), 'an unrelated settings save asked for a sync' );
$assert( true === WPFonts_Global_Styles::settings_need_sync(
	array( 'css_status' => 'ok', 'css_face' => 'windfonts-ibmps' ),
	array( 'css_status' => '', 'css_face' => '' )
), 'clearing a confirmed stylesheet did not ask for a sync' );
$assert( true === WPFonts_Global_Styles::settings_need_sync(
	array( 'css_status' => 'ok', 'css_face' => 'windfonts-ibmps', 'family' => 'wenfeng-ibmps' ),
	array( 'css_status' => 'ok', 'css_face' => 'windfonts-other', 'family' => 'wenfeng-ibmps' )
), 'a new face on an ok stylesheet did not ask for a sync' );

file_put_contents(
	WPFONTS_CATALOG_PATH,
	wp_json_encode(
		array(
			'updated_at' => 10,
			'fonts'      => array(
				array(
					'name'       => 'IBM Plex 无衬线简体中文',
					'fontFamily' => 'wenfeng-ibmps',
				),
			),
		)
	)
);

$initial = array(
	'version'                      => 3,
	'isGlobalStylesUserThemeJSON'  => true,
	'settings'                     => array(
		'color'      => array(
			'palette' => array(
				'theme' => array(
					array(
						'slug'  => 'ink',
						'name'  => '墨',
						'color' => '#111111',
					),
				),
			),
		),
		'typography' => array(
			'fontFamilies' => array(
				'theme'  => array(
					array(
						'slug'       => 'system',
						'name'       => '系统',
						'fontFamily' => 'sans-serif',
					),
				),
				'custom' => array(
					array(
						'slug'       => 'user-serif',
						'name'       => '用户字体',
						'fontFamily' => 'Georgia, serif',
					),
					array(
						'fontFamily' => '"Old Face", sans-serif',
						'name'       => '旧名',
						'slug'       => 'wpfonts-pkg-demo',
						'fontFace'   => array(
							array(
								'src' => 'https://example.test/a.woff2',
							),
						),
					),
					array(
						'fontFamily' => '"Paused", sans-serif',
						'name'       => '停用包',
						'slug'       => 'wpfonts-pkg-paused',
					),
					array(
						'fontFamily' => '"Kept", sans-serif',
						'name'       => '别的文风',
						'slug'       => 'wenfeng-keep',
						'fontFace'   => array(
							array(
								'src' => 'https://example.test/keep.woff2',
							),
						),
					),
					array(
						'fontFamily' => '"Gone", sans-serif',
						'name'       => '上次的云',
						'slug'       => 'wenfeng-old',
					),
				),
			),
		),
	),
	'styles'                       => array(
		'typography' => array(
			'fontFamily' => 'var(--wp--preset--font-family--user-serif)',
		),
	),
);
$GLOBALS['wpfonts_gs_post'] = (object) array(
	'ID'           => 5,
	'post_content' => wp_json_encode( $initial, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
);
$GLOBALS['wpfonts_options'] = array(
	'wpfonts_gs_slugs' => array( 'wenfeng-old' ),
	'wpfonts_packages' => array(
		array(
			'id'      => 'demo',
			'name'    => '演示包',
			'family'  => 'IBM Plex Sans SC',
			'enabled' => 1,
		),
	),
	'wpfonts_settings' => array(
		'cdn_enabled'  => 1,
		'region'       => 'cn',
		'subset'       => 'zh-common',
		'family'       => 'wenfeng-ibmps',
		'key_status'   => 'valid',
		'css_status'   => 'ok',
		'css_face'     => 'windfonts-ibmps',
	),
);
$GLOBALS['wpfonts_updates']       = array();
$GLOBALS['wpfonts_option_writes'] = array();
$GLOBALS['wpfonts_can_edit']      = false;

WPFonts_Global_Styles::reconcile();
$assert( array() === $GLOBALS['wpfonts_updates'], 'a visitor reconciled Global Styles' );

$GLOBALS['wpfonts_can_edit'] = true;
WPFonts_Global_Styles::sync();
$stored = json_decode( $GLOBALS['wpfonts_gs_post']->post_content, true );
$assert( is_array( $stored ), 'stored global styles were not JSON' );
$custom = $stored['settings']['typography']['fontFamilies']['custom'];
$found  = array();
foreach ( $custom as $item ) {
	$found[ $item['slug'] ] = $item;
}
$assert( isset( $found['user-serif'] ) && isset( $found['wenfeng-keep'] ) && isset( $found['wpfonts-pkg-demo'] ) && isset( $found['wenfeng-ibmps'] ), 'sync dropped a family that should remain' );
$assert( ! isset( $found['wpfonts-pkg-paused'] ) && ! isset( $found['wenfeng-old'] ), 'sync left a removed family in place' );
$assert( '"IBM Plex Sans SC", sans-serif' === $found['wpfonts-pkg-demo']['fontFamily'], 'persisted package stack drifted' );
$assert( 'https://example.test/a.woff2' === $found['wpfonts-pkg-demo']['fontFace'][0]['src'], 'persisted fontFace was wiped' );
$assert( '"windfonts-ibmps", sans-serif' === $found['wenfeng-ibmps']['fontFamily'], 'persisted cloud stack used the catalog token' );
$assert( 'IBM Plex 无衬线简体中文' === $found['wenfeng-ibmps']['name'], 'persisted cloud label drifted' );
$assert( 'https://example.test/keep.woff2' === $found['wenfeng-keep']['fontFace'][0]['src'], 'an unrelated wenfeng face was rewritten' );
$assert( 'system' === $stored['settings']['typography']['fontFamilies']['theme'][0]['slug'], 'persisted theme families changed' );
$assert( '#111111' === $stored['settings']['color']['palette']['theme'][0]['color'], 'persisted colors changed' );
$assert( 'var(--wp--preset--font-family--user-serif)' === $stored['styles']['typography']['fontFamily'], 'persisted styles changed' );
$assert( false === strpos( $GLOBALS['wpfonts_gs_post']->post_content, 'theme.json' ), 'global styles JSON mentions theme.json' );
$assert( 1 === count( $GLOBALS['wpfonts_updates'] ), 'first sync did not write the post' );
$assert( $GLOBALS['wpfonts_cleaned'] > 0, 'resolver cache was not cleared' );
$assert( array( 'wpfonts-pkg-demo', 'wenfeng-ibmps' ) === $GLOBALS['wpfonts_options']['wpfonts_gs_slugs'], 'owned slugs were not recorded' );

$writes_after_first = count( $GLOBALS['wpfonts_updates'] );
WPFonts_Global_Styles::sync();
$assert( $writes_after_first === count( $GLOBALS['wpfonts_updates'] ), 'an in-sync list was written again' );

WPFonts_Global_Styles::on_settings(
	array(
		'css_status' => 'ok',
		'css_face'   => 'windfonts-ibmps',
		'family'     => 'wenfeng-ibmps',
	),
	array(
		'css_status'  => 'ok',
		'css_face'    => 'windfonts-ibmps',
		'family'      => 'wenfeng-ibmps',
		'key_checked' => 3,
	)
);
$assert( $writes_after_first === count( $GLOBALS['wpfonts_updates'] ), 'settings hook synced when the cloud face did not change' );

$GLOBALS['wpfonts_options']['wpfonts_settings']['css_status'] = '';
$GLOBALS['wpfonts_options']['wpfonts_settings']['css_face']   = '';
WPFonts_Global_Styles::on_settings(
	array(
		'css_status' => 'ok',
		'css_face'   => 'windfonts-ibmps',
		'family'     => 'wenfeng-ibmps',
	),
	array(
		'css_status' => '',
		'css_face'   => '',
		'family'     => 'wenfeng-ibmps',
	)
);
$stored = json_decode( $GLOBALS['wpfonts_gs_post']->post_content, true );
$slugs  = array();
foreach ( $stored['settings']['typography']['fontFamilies']['custom'] as $item ) {
	$slugs[] = $item['slug'];
}
$assert( ! in_array( 'wenfeng-ibmps', $slugs, true ), 'clearing css_status left the cloud family' );
$assert( in_array( 'wpfonts-pkg-demo', $slugs, true ), 'clearing css_status removed the package' );
$assert( in_array( 'wenfeng-keep', $slugs, true ), 'clearing css_status removed an unrelated family' );
$assert( in_array( 'user-serif', $slugs, true ), 'clearing css_status removed the user family' );

$GLOBALS['wpfonts_options']['wpfonts_packages'][0]['enabled'] = 0;
WPFonts_Global_Styles::on_store_change( array(), array(), 'wpfonts_packages' );
$stored = json_decode( $GLOBALS['wpfonts_gs_post']->post_content, true );
$slugs  = array();
foreach ( $stored['settings']['typography']['fontFamilies']['custom'] as $item ) {
	$slugs[] = $item['slug'];
}
$assert( ! in_array( 'wpfonts-pkg-demo', $slugs, true ), 'disabling a package left its family' );
$assert( array( 'user-serif', 'wenfeng-keep' ) === $slugs, 'disabling a package changed the remaining families' );

$corrupt                         = $GLOBALS['wpfonts_gs_post']->post_content;
$GLOBALS['wpfonts_gs_post']->post_content = '{';
$before_corrupt                  = count( $GLOBALS['wpfonts_updates'] );
WPFonts_Global_Styles::sync();
$assert( $before_corrupt === count( $GLOBALS['wpfonts_updates'] ), 'corrupt JSON was overwritten' );
$GLOBALS['wpfonts_gs_post']->post_content = $corrupt;

$flat_raw = wp_json_encode(
	array(
		'version'  => 2,
		'settings' => array(
			'typography' => array(
				'fontFamilies' => array(
					array(
						'slug'       => 'user-serif',
						'name'       => '用户字体',
						'fontFamily' => 'Georgia, serif',
					),
				),
			),
		),
		'styles'   => new stdClass(),
	),
	JSON_UNESCAPED_UNICODE
);
$GLOBALS['wpfonts_gs_post'] = (object) array(
	'ID'           => 6,
	'post_content' => $flat_raw,
);
$GLOBALS['wpfonts_options']['wpfonts_packages'][0]['enabled'] = 1;
$GLOBALS['wpfonts_options']['wpfonts_gs_slugs']               = array();
$GLOBALS['wpfonts_updates']                                   = array();
WPFonts_Global_Styles::sync();
$flat_stored = json_decode( $GLOBALS['wpfonts_gs_post']->post_content, true );
$flat_keys   = array_keys( $flat_stored['settings']['typography']['fontFamilies'] );
$assert( array( 0, 1 ) === $flat_keys, 'a flat fontFamilies list was converted to an origin map' );
$assert( 'user-serif' === $flat_stored['settings']['typography']['fontFamilies'][0]['slug'], 'flat list lost the user family' );
$assert( 'wpfonts-pkg-demo' === $flat_stored['settings']['typography']['fontFamilies'][1]['slug'], 'flat list did not gain the package' );
$assert( false !== strpos( $GLOBALS['wpfonts_gs_post']->post_content, '"styles":{}' ), 'styles object was rewritten as a list' );

$GLOBALS['wpfonts_gs_post']     = null;
$GLOBALS['wpfonts_inserts']     = array();
$GLOBALS['wpfonts_terms']       = array();
$GLOBALS['wpfonts_options']['wpfonts_gs_slugs'] = array();
WPFonts_Global_Styles::sync();
$assert( 1 === count( $GLOBALS['wpfonts_inserts'] ), 'missing user styles post was not created' );
$inserted = $GLOBALS['wpfonts_inserts'][0];
$assert( 'wp_global_styles' === $inserted['post_type'], 'created post is not wp_global_styles' );
$assert( 'wp-global-styles-fixture-theme' === $inserted['post_name'], 'created post name drifted' );
$assert( isset( $GLOBALS['wpfonts_terms'][0] ) && 'wp_theme' === $GLOBALS['wpfonts_terms'][0][2], 'created post was not tagged with the theme' );
$assert( 'fixture-theme' === $GLOBALS['wpfonts_terms'][0][1], 'created post used the wrong stylesheet' );
$created = json_decode( wp_unslash( $inserted['post_content'] ), true );
$assert( ! empty( $created['isGlobalStylesUserThemeJSON'] ), 'created post is not user theme JSON' );
$assert( isset( $created['settings']['typography']['fontFamilies']['custom'] ), 'created post has no custom families' );
$assert( false !== strpos( wp_unslash( $inserted['post_content'] ), '"styles":{}' ), 'created styles were not an empty object' );
$created_slugs = array();
foreach ( $created['settings']['typography']['fontFamilies']['custom'] as $item ) {
	$created_slugs[] = $item['slug'];
}
$assert( in_array( 'wpfonts-pkg-demo', $created_slugs, true ), 'created post missed the enabled package' );
$assert( false === strpos( wp_unslash( $inserted['post_content'] ), 'theme.json' ), 'created post mentions a theme file' );
