<?php
/**
 * Global Styles merge and placement assertions for global-styles.php.
 */

$failures = array();

$assert = static function ( $condition, $message ) use ( &$failures ) {
	if ( ! $condition ) {
		$failures[] = $message;
	}
};

$package = WPFonts_Library::package_families(
	array(
		array(
			'id'      => 'demo',
			'name'    => '演示包',
			'family'  => 'IBM Plex Sans SC',
			'enabled' => 1,
		),
		array(
			'id'      => 'paused',
			'name'    => '停用包',
			'family'  => 'Paused Face',
			'enabled' => 0,
		),
	),
	array()
);
$cloud   = WPFonts_Library::confirmed_cloud_families(
	array(
		'cdn_enabled' => 1,
		'family'      => 'wenfeng-ibmps',
		'css_status'  => 'ok',
		'css_face'    => 'windfonts-ibmps',
	),
	'IBM Plex 无衬线简体中文'
);
$desired = array_merge( $package, $cloud );
$merged  = WPFonts_Global_Styles::merge_custom_families(
	array(
		array(
			'fontFamily' => 'Georgia, serif',
			'name'       => '用户字体',
			'slug'       => 'user-serif',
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
		),
		array(
			'fontFamily' => '"Gone", sans-serif',
			'name'       => '上次的云',
			'slug'       => 'wenfeng-old',
		),
		'leave-non-array',
	),
	$desired,
	array( 'wenfeng-old' )
);

$by_slug = array();
foreach ( $merged['custom'] as $item ) {
	if ( is_array( $item ) && isset( $item['slug'] ) ) {
		$by_slug[ $item['slug'] ] = $item;
	}
}
$assert( isset( $by_slug['user-serif'] ), 'unrelated family was removed' );
$assert( 'Georgia, serif' === $by_slug['user-serif']['fontFamily'], 'unrelated stack was rewritten' );
$assert( isset( $by_slug['wenfeng-keep'] ), 'a wenfeng family this plugin did not write was removed' );
$assert( ! isset( $by_slug['wpfonts-pkg-paused'] ), 'disabled package slug stayed' );
$assert( ! isset( $by_slug['wenfeng-old'] ), 'previously owned cloud slug stayed' );
$assert( isset( $by_slug['wpfonts-pkg-demo'] ), 'enabled package was not added' );
$assert( '"IBM Plex Sans SC", sans-serif' === $by_slug['wpfonts-pkg-demo']['fontFamily'], 'package stack was reinvented' );
$assert( '演示包' === $by_slug['wpfonts-pkg-demo']['name'], 'package name drifted' );
$assert( 'https://example.test/a.woff2' === $by_slug['wpfonts-pkg-demo']['fontFace'][0]['src'], 'existing fontFace was wiped' );
$assert( isset( $by_slug['wenfeng-ibmps'] ), 'confirmed cloud family was not added' );
$assert( '"windfonts-ibmps", sans-serif' === $by_slug['wenfeng-ibmps']['fontFamily'], 'cloud stack used the catalog token' );
$assert( 'IBM Plex 无衬线简体中文' === $by_slug['wenfeng-ibmps']['name'], 'cloud label drifted' );
$assert( ! isset( $by_slug['wenfeng-ibmps']['fontFace'] ), 'cloud preset invented a font file' );
$assert( in_array( 'leave-non-array', $merged['custom'], true ), 'non-array entry was dropped' );
$assert( array( 'wpfonts-pkg-demo', 'wenfeng-ibmps' ) === $merged['owned'], 'owned slug list drifted' );

$fallback = WPFonts_Global_Styles::merge_custom_families(
	array(
		array(
			'slug'       => 'wpfonts-cloud',
			'name'       => '云',
			'fontFamily' => '"Face", sans-serif',
		),
		array(
			'slug'       => 'user-serif',
			'name'       => '用户字体',
			'fontFamily' => 'Georgia, serif',
		),
	),
	array(),
	array()
);
$fallback_slugs = array();
foreach ( $fallback['custom'] as $item ) {
	$fallback_slugs[] = $item['slug'];
}
$assert( array( 'user-serif' ) === $fallback_slugs, 'the cloud fallback slug stayed after the stylesheet was cleared' );

$again = WPFonts_Global_Styles::merge_custom_families( $merged['custom'], $desired, $merged['owned'] );
$assert( wp_json_encode( $merged['custom'] ) === wp_json_encode( $again['custom'] ), 'second merge changed the list' );

$cleared = WPFonts_Global_Styles::merge_custom_families( $merged['custom'], $package, array( 'wenfeng-ibmps', 'wpfonts-pkg-demo' ) );
$cleared_slugs = array();
foreach ( $cleared['custom'] as $item ) {
	if ( is_array( $item ) && isset( $item['slug'] ) ) {
		$cleared_slugs[] = $item['slug'];
	}
}
$assert( ! in_array( 'wenfeng-ibmps', $cleared_slugs, true ), 'cleared cloud face stayed' );
$assert( in_array( 'user-serif', $cleared_slugs, true ), 'clearing the cloud face removed an unrelated family' );
$assert( in_array( 'wenfeng-keep', $cleared_slugs, true ), 'clearing the cloud face removed another wenfeng family' );

$user = array(
	'version'  => 3,
	'settings' => array(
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
				),
			),
		),
	),
	'styles'   => array(
		'typography' => array(
			'fontFamily' => 'var(--wp--preset--font-family--user-serif)',
		),
	),
);
$placed = WPFonts_Global_Styles::place_custom_families( $user, $merged['custom'] );
$assert( true === $placed['changed'], 'origin map was treated as unchanged' );
$assert( '墨' === $placed['data']['settings']['color']['palette']['theme'][0]['name'], 'color palette was rewritten' );
$assert( 'system' === $placed['data']['settings']['typography']['fontFamilies']['theme'][0]['slug'], 'theme font families were rewritten' );
$assert( 'var(--wp--preset--font-family--user-serif)' === $placed['data']['styles']['typography']['fontFamily'], 'styles were rewritten' );
$assert( isset( $placed['data']['settings']['typography']['fontFamilies']['custom'] ), 'custom list was not stored under custom' );

$same = WPFonts_Global_Styles::place_custom_families( $placed['data'], $merged['custom'] );
$assert( false === $same['changed'], 'placing the same list reported a change' );

$flat = array(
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
);
$flat_placed = WPFonts_Global_Styles::place_custom_families(
	$flat,
	array(
		array(
			'slug'       => 'user-serif',
			'name'       => '用户字体',
			'fontFamily' => 'Georgia, serif',
		),
		array(
			'fontFamily' => '"IBM Plex Sans SC", sans-serif',
			'name'       => '演示包',
			'slug'       => 'wpfonts-pkg-demo',
		),
	)
);
$flat_families = $flat_placed['data']['settings']['typography']['fontFamilies'];
$assert( true === $flat_placed['changed'], 'flat list was treated as unchanged' );
$assert( array( 0, 1 ) === array_keys( $flat_families ), 'flat list was wrapped in an origin map' );
$assert( 'user-serif' === $flat_families[0]['slug'], 'flat list dropped the existing family' );

$weird = array(
	'settings' => array(
		'typography' => array(
			'fontFamilies' => array(
				'custom' => array(
					'slug' => 'weird',
				),
			),
		),
	),
);
$weird_placed = WPFonts_Global_Styles::place_custom_families( $weird, array() );
$assert( false === $weird_placed['changed'], 'unrecognized custom shape was rewritten' );
$assert( 'weird' === $weird_placed['data']['settings']['typography']['fontFamilies']['custom']['slug'], 'unrecognized custom entry was wiped' );

$empty_user = array( 'styles' => array( 'color' => array( 'background' => '#fff' ) ) );
$empty_same = WPFonts_Global_Styles::place_custom_families( $empty_user, array() );
$assert( false === $empty_same['changed'], 'empty desired created a fontFamilies key' );
$assert( ! isset( $empty_same['data']['settings'] ), 'empty desired invented settings' );
