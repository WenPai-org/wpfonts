<?php
/**
 * Screen definitions and HTML fixture generation for render-fixtures.php.
 */

$out = $root . '/fixtures/admin';
if ( ! is_dir( $out ) && ! mkdir( $out, 0777, true ) && ! is_dir( $out ) ) {
	fwrite( STDERR, "Could not create fixtures directory.\n" );
	exit( 1 );
}

$public = array(
	'cdn_enabled'  => 0,
	'region'       => 'cn',
	'subset'       => 'zh-common',
	'project_slug' => '',
	'family'       => '',
	'key_status'   => '',
	'key_checked'  => 0,
);

$screens = array(
	'overview-empty'  => array(
		'title'   => '概览 · 还没开',
		'tab'     => 'overview',
		'mode'    => 'simple',
		'options' => array(
			'wpfonts_settings' => $public,
			'wpfonts_api_key'  => '',
		),
	),
	'settings-ok'     => array(
		'title'   => '设置 · Key 能用',
		'tab'     => 'settings',
		'mode'    => 'advanced',
		'options' => array(
			'wpfonts_settings' => array_merge(
				$public,
				array(
					'cdn_enabled' => 1,
					'family'      => 'wenfeng-ibmps',
					'css_status'  => 'ok',
					'css_face'    => 'windfonts-ibmps',
					'key_status'  => 'valid',
					'key_checked' => 1700000000,
				)
			),
			'wpfonts_api_key'  => 'wf_aaaaaaaaaaaak7Qm',
		),
	),
	'settings-simple' => array(
		'title'   => '设置 · 简单模式',
		'tab'     => 'settings',
		'mode'    => 'simple',
		'options' => array(
			'wpfonts_settings' => array_merge(
				$public,
				array(
					'cdn_enabled' => 1,
					'family'      => 'wenfeng-ibmps',
					'key_status'  => 'valid',
					'key_checked' => 1700000000,
				)
			),
			'wpfonts_api_key'  => 'wf_aaaaaaaaaaaak7Qm',
		),
	),
	'settings-error'  => array(
		'title'   => '设置 · Key 无效',
		'tab'     => 'settings',
		'mode'    => 'advanced',
		'options' => array(
			'wpfonts_settings' => array_merge(
				$public,
				array(
					'cdn_enabled' => 1,
					'family'      => 'wenfeng-ibmps',
					'key_status'  => 'invalid',
					'key_checked' => 1700000000,
				)
			),
			'wpfonts_api_key'  => 'wf_bbbbbbbbbbbbbb99',
		),
	),
	'tools-degraded'  => array(
		'title'   => '工具 · 没连上',
		'tab'     => 'tools',
		'mode'    => 'simple',
		'options' => array(
			'wpfonts_settings' => array_merge(
				$public,
				array(
					'cdn_enabled' => 1,
					'family'      => 'wenfeng-ibmps',
					'key_status'  => 'unreachable',
					'key_checked' => 1700000000,
				)
			),
			'wpfonts_api_key'  => 'wf_aaaaaaaaaaaak7Qm',
		),
	),
	'packages-empty'  => array(
		'title'   => '字体包 · 空',
		'tab'     => 'packages',
		'mode'    => 'simple',
		'options' => array(
			'wpfonts_settings' => $public,
			'wpfonts_api_key'  => '',
			'wpfonts_packages' => array(),
		),
	),
	'packages-one'    => array(
		'title'   => '字体包 · 已安装',
		'tab'     => 'packages',
		'mode'    => 'simple',
		'options' => array(
			'wpfonts_settings' => $public,
			'wpfonts_api_key'  => '',
			'wpfonts_packages' => array(
				array(
					'id'           => 'wenfeng-ibmps',
					'name'         => 'wenfeng-ibmps',
					'family'       => 'IBM Plex Sans SC',
					'enabled'      => 1,
					'installed_at' => 1700000000,
				),
			),
		),
	),
	'overview-with-local' => array(
		'title'   => '概览 · 文风字体包使用中',
		'tab'     => 'overview',
		'mode'    => 'simple',
		'options' => array(
			'wpfonts_settings' => $public,
			'wpfonts_api_key'  => '',
			'wpfonts_packages' => array(
				array(
					'id'           => 'wenfeng-ibmps',
					'name'         => 'wenfeng-ibmps',
					'family'       => 'IBM Plex Sans SC',
					'enabled'      => 1,
					'installed_at' => 1700000000,
				),
			),
		),
	),
	'settings-catalog' => array(
		'title'   => '设置 · 选用字体',
		'tab'     => 'settings',
		'mode'    => 'advanced',
		'options' => array(
			'wpfonts_settings' => array_merge(
				$public,
				array(
					'cdn_enabled' => 1,
					'family'      => 'wenfeng-ibmps',
					'css_status'  => 'ok',
					'css_face'    => 'windfonts-ibmps',
					'subset'      => 'zh-common',
					'key_status'  => 'valid',
					'key_checked' => 1700000000,
				)
			),
			'wpfonts_api_key'  => 'wf_aaaaaaaaaaaak7Qm',
		),
		'catalog' => wpfonts_sample_catalog(),
	),
	'tools-faces'      => array(
		'title'   => '工具 · 只勾目录字体',
		'tab'     => 'tools',
		'mode'    => 'simple',
		'options' => array(
			'wpfonts_settings' => array_merge(
				$public,
				array(
					'cdn_enabled' => 1,
					'key_status'  => 'valid',
					'key_checked' => 1700000000,
					'faces'       => array(
						array(
							'family'   => 'wenfeng-ibmps',
							'name'     => 'IBM Plex Sans SC',
							'css_face' => 'windfonts-ibmps',
							'subset'   => 'zh-common',
						),
					),
				)
			),
			'wpfonts_api_key'  => 'wf_aaaaaaaaaaaak7Qm',
		),
	),
	'migration'       => array(
		'title'   => '工具 · 迁移',
		'tab'     => 'tools',
		'section' => 'migration',
		'mode'    => 'simple',
		'options' => array(
			'wpfonts_settings' => $public,
			'wpfonts_api_key'  => '',
		),
	),
	'help'            => array(
		'title'   => '帮助',
		'tab'     => 'help',
		'mode'    => 'simple',
		'options' => array(
			'wpfonts_settings' => $public,
			'wpfonts_api_key'  => '',
		),
	),
	'settings-css-missing' => array(
		'title'   => '设置 · 地址打不开',
		'tab'     => 'settings',
		'mode'    => 'advanced',
		'options' => array(
			'wpfonts_settings' => array_merge(
				$public,
				array(
					'cdn_enabled' => 1,
					'family'      => 'wenfeng-zhi-mang-xing',
					'subset'      => 'zh-common',
					'css_status'  => 'missing',
					'css_face'    => '',
					'key_status'  => 'valid',
					'key_checked' => 1700000000,
				)
			),
			'wpfonts_api_key'  => 'wf_aaaaaaaaaaaak7Qm',
		),
		'catalog' => wpfonts_sample_catalog(),
	),
	'settings-catalog-fail' => array(
		'title'   => '设置 · 目录读不到',
		'tab'     => 'settings',
		'mode'    => 'advanced',
		'options' => array(
			'wpfonts_settings' => array_merge(
				$public,
				array(
					'cdn_enabled' => 1,
					'family'      => 'wenfeng-ibmps',
					'css_status'  => 'ok',
					'css_face'    => 'windfonts-ibmps',
					'subset'      => 'zh-common',
					'key_status'  => 'valid',
					'key_checked' => 1700000000,
				)
			),
			'wpfonts_api_key'  => 'wf_aaaaaaaaaaaak7Qm',
		),
		'catalog' => array(
			'ok'    => false,
			'fonts' => array(),
			'code'  => 0,
		),
	),
);

foreach ( $screens as $name => $screen ) {
	$html = wpfonts_fixture_document(
		$screen['title'],
		wpfonts_render_screen(
			$screen['options'],
			$screen['tab'],
			$screen['mode'],
			isset( $screen['catalog'] ) ? $screen['catalog'] : null,
			isset( $screen['section'] ) ? $screen['section'] : ''
		)
	);
	$path = $out . '/' . $name . '.html';
	file_put_contents( $path, $html );
	echo $path . "\n";
}
