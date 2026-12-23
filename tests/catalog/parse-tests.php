<?php
/**
 * Catalog parsing and filtering assertions for catalog.php.
 */

$failures = array();

$assert = static function ( $condition, $message ) use ( &$failures ) {
	if ( ! $condition ) {
		$failures[] = $message;
	}
};

$assert( WPFonts_Catalog::TIMEOUT >= 30, 'catalog TIMEOUT is under 30 seconds' );

$catalog_body = static function ( $page, $page_total, array $rows ) {
	return (string) json_encode(
		array(
			'code' => 200,
			'data' => array(
				'total'     => count( $rows ),
				'page'      => $page,
				'pageTotal' => $page_total,
				'dataList'  => $rows,
			),
		)
	);
};

$reset = static function () {
	$GLOBALS['transients']    = array();
	$GLOBALS['http_log']      = array();
	$GLOBALS['http_queue']    = array();
	$GLOBALS['http_writes']   = array();
	$GLOBALS['wp_doing_cron'] = false;
	$GLOBALS['is_admin']      = true;
	foreach ( array( WPFONTS_CATALOG_PATH, WPFONTS_CATALOG_PATH . '.tmp' ) as $path ) {
		if ( is_file( $path ) ) {
			unlink( $path );
		}
	}
};

$body = $catalog_body(
	1,
	1,
	array(
		array(
			'id'             => '7f48fdc1-8032-4d2d-8f94-5f64cce36943',
			'normalizedName' => 'zhi-mang-xing',
			'name'           => '钟齐志莽行书',
			'fontFamily'     => 'wenfeng-zhi-mang-xing',
		),
		array(
			'name'       => 'Comfortaa',
			'fontFamily' => 'wenfeng-comfortaa',
		),
		array(
			'name'       => 'Cormorant',
			'fontFamily' => 'wenfeng-cormorant',
		),
		array(
			'name'       => 'Cuprum',
			'fontFamily' => 'wenfeng-cuprum',
		),
		array(
			'id'             => '7f48fdc1-8032-4d2d-8f94-5f64cce36943',
			'normalizedName' => 'not-a-family',
			'name'           => '丢弃',
			'fontFamily'     => 'zhi-mang-xing',
		),
		array(
			'name'       => '也丢弃',
			'fontFamily' => '7f48fdc1-8032-4d2d-8f94-5f64cce36943',
		),
		array(
			'name'       => '空前缀',
			'fontFamily' => 'wenfeng-',
		),
	)
);
$parsed = WPFonts_Catalog::parse_body( $body );
$assert( ! empty( $parsed['ok'] ), 'catalog JSON should parse' );
$assert( 1 === count( $parsed['fonts'] ), 'dirty catalog rows were kept' );
$assert( isset( $parsed['fonts'][0]['fontFamily'] ) && 'wenfeng-zmxs' === $parsed['fonts'][0]['fontFamily'], 'parsed fontFamily mismatch' );
$assert( isset( $parsed['fonts'][0]['name'] ) && false !== strpos( $parsed['fonts'][0]['name'], '志莽' ), 'parsed 志莽 name mismatch' );
$parsed_families = array();
foreach ( $parsed['fonts'] as $font ) {
	$parsed_families[] = $font['fontFamily'];
}
foreach ( array( 'wenfeng-comfortaa', 'wenfeng-cormorant', 'wenfeng-cuprum', 'wenfeng-zhi-mang-xing' ) as $fake_family ) {
	$assert( ! in_array( $fake_family, $parsed_families, true ), $fake_family . ' survived parse' );
}
$keys = array_keys( $parsed['fonts'][0] );
sort( $keys );
$assert( array( 'fontFamily', 'name' ) === $keys, 'parsed row kept id or normalizedName' );
$assert( '7f48fdc1-8032-4d2d-8f94-5f64cce36943' !== $parsed['fonts'][0]['fontFamily'], 'UUID was stored as the family' );
$assert( 'zhi-mang-xing' !== $parsed['fonts'][0]['fontFamily'], 'normalizedName was stored as the family' );
$assert( empty( WPFonts_Catalog::parse_body( 'not-json' )['ok'] ), 'bad JSON should fail' );
$assert( empty( WPFonts_Catalog::parse_body( '{"code":500,"data":{}}' )['ok'] ), 'non-200 catalog code should fail' );
$assert( WPFonts_Catalog::FONTS_URL === 'https://api.windfonts.com/v1/fonts', 'catalog host drifted' );
$assert( 'wpfonts/catalog.json' === WPFonts_Catalog::SNAPSHOT_RELATIVE, 'snapshot path drifted' );
$assert( 'data/catalog-allowlist.json' === WPFonts_Catalog::ALLOWLIST_RELATIVE, 'allowlist path drifted' );
$allowlist = json_decode( (string) file_get_contents( WPFonts_Catalog::allowlist_path() ), true );
$assert( is_array( $allowlist ) && isset( $allowlist['fonts'] ) && 831 === count( $allowlist['fonts'] ), 'vendored allowlist is not the 831-family pack' );
$allowlist_families = array();
if ( is_array( $allowlist ) && isset( $allowlist['fonts'] ) && is_array( $allowlist['fonts'] ) ) {
	foreach ( $allowlist['fonts'] as $allowlist_row ) {
		if ( is_array( $allowlist_row ) && isset( $allowlist_row['fontFamily'] ) ) {
			$allowlist_families[ (string) $allowlist_row['fontFamily'] ] = true;
		}
	}
}
foreach ( array( 'wenfeng-ubuntu', 'wenfeng-ubuntusans', 'wenfeng-maplemono' ) as $required_family ) {
	$assert( isset( $allowlist_families[ $required_family ] ), $required_family . ' missing from the vendored allowlist' );
}
$assert( isset( $allowlist['aliases']['wenfeng-zhi-mang-xing'] ) && 'wenfeng-zmxs' === $allowlist['aliases']['wenfeng-zhi-mang-xing'], 'zhi-mang-xing alias missing from the vendored pack' );
$new_published_check = WPFonts_Catalog::parse_body(
	$catalog_body(
		1,
		1,
		array(
			array(
				'name'       => 'MiSans TC',
				'fontFamily' => 'wenfeng-misatc',
				'status'     => 'published',
			),
			array(
				'name'       => 'Mona',
				'fontFamily' => 'wenfeng-mona',
				'status'     => 'published',
			),
			array(
				'name'       => 'Tekuplus',
				'fontFamily' => 'wenfeng-tekuplus',
				'status'     => 'published',
			),
			array(
				'name'       => '吉利银河美好体',
				'fontFamily' => 'wenfeng-jlyhmht',
				'status'     => 'published',
			),
			array(
				'name'       => '上海摩登体',
				'fontFamily' => 'wenfeng-shmdt',
				'status'     => 'published',
			),
		)
	)
);
$new_pub_families = array();
foreach ( $new_published_check['fonts'] as $font ) {
	$new_pub_families[] = $font['fontFamily'];
}
$assert( array( 'wenfeng-misatc', 'wenfeng-mona', 'wenfeng-tekuplus' ) === $new_pub_families, 'newly published fonts were dropped or cite-closed empty packs survived' );
$fakes_only = WPFonts_Catalog::parse_body(
	$catalog_body(
		1,
		1,
		array(
			array(
				'name'       => 'Comfortaa',
				'fontFamily' => 'wenfeng-comfortaa',
			),
			array(
				'name'       => 'Cormorant',
				'fontFamily' => 'wenfeng-cormorant',
			),
			array(
				'name'       => 'Cuprum',
				'fontFamily' => 'wenfeng-cuprum',
			),
		)
	)
);
$assert( array() === $fakes_only['fonts'], 'comfortaa, cormorant, or cuprum was kept' );
$canonical = WPFonts_Catalog::parse_body(
	$catalog_body(
		1,
		1,
		array(
			array(
				'name'       => '志莽行书',
				'fontFamily' => 'wenfeng-zmxs',
			),
		)
	)
);
$assert( 1 === count( $canonical['fonts'] ) && 'wenfeng-zmxs' === $canonical['fonts'][0]['fontFamily'], 'storefront zmxs was dropped' );
$assert( '志莽行书' === $canonical['fonts'][0]['name'], 'storefront 志莽 name was rewritten' );
$by_status = WPFonts_Catalog::parse_body(
	$catalog_body(
		1,
		1,
		array(
			array(
				'name'       => '钟齐志莽行书',
				'fontFamily' => 'wenfeng-zhi-mang-xing',
				'status'     => 'archived',
			),
			array(
				'name'       => 'Comfortaa',
				'fontFamily' => 'wenfeng-comfortaa',
				'status'     => 'offline',
			),
			array(
				'name'       => 'Cormorant',
				'fontFamily' => 'wenfeng-cormorant',
				'status'     => 'offline',
			),
			array(
				'name'       => 'Cuprum',
				'fontFamily' => 'wenfeng-cuprum',
				'status'     => 'offline',
			),
			array(
				'name'       => '志莽行书',
				'fontFamily' => 'wenfeng-zmxs',
				'status'     => 'published',
			),
		)
	)
);
$status_families = array();
foreach ( $by_status['fonts'] as $font ) {
	$status_families[] = $font['fontFamily'];
}
$assert( array( 'wenfeng-zmxs' ) === $status_families, 'archived or offline families stayed in the catalog' );
$assert( isset( $by_status['fonts'][0]['name'] ) && '志莽行书' === $by_status['fonts'][0]['name'], 'archived alias replaced the published 志莽 row' );
foreach ( array( 'wenfeng-comfortaa', 'wenfeng-cormorant', 'wenfeng-cuprum', 'wenfeng-zhi-mang-xing' ) as $fake_family ) {
	$assert( ! in_array( $fake_family, $status_families, true ), $fake_family . ' survived a status filter' );
}
$assert( 2592000 === WPFonts_Catalog::MONTH_INTERVAL, 'monthly interval is not 30 days' );
