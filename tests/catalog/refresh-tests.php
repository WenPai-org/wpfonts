<?php
/**
 * Catalog refresh, snapshot, and fallback assertions for catalog.php.
 */

$reset();
$GLOBALS['http_queue'] = array(
	array(
		'code' => 200,
		'body' => $body,
	),
);
$miss = WPFonts_Catalog::read( 1, '' );
$assert( empty( $miss['ok'] ), 'missing snapshot should not look successful' );
$assert( array() === $miss['fonts'], 'missing snapshot invented fonts' );
$assert( array() === $GLOBALS['http_log'], 'settings read called the directory' );
$assert( ! is_file( WPFONTS_CATALOG_PATH ), 'settings read wrote a snapshot' );

$page_two = $catalog_body(
	2,
	2,
	array(
		array(
			'id'             => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
			'normalizedName' => 'hcwjt',
			'name'           => '寒蝉无机体',
			'fontFamily'     => 'wenfeng-hcwjt',
		),
	)
);
$reset();
$GLOBALS['http_queue'] = array(
	array(
		'code' => 200,
		'body' => $catalog_body(
			1,
			2,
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
					'name'       => '丢弃',
					'fontFamily' => 'zhi-mang-xing',
				),
			)
		),
	),
	array(
		'code' => 200,
		'body' => $page_two,
	),
);
$written = WPFonts_Catalog::refresh( true );
$assert( ! empty( $written['ok'] ), 'manual refresh should succeed' );
$assert( empty( $written['stale'] ), 'successful refresh was marked stale' );
$assert( 2 === count( $written['fonts'] ), 'manual refresh did not merge pages' );
$families = array();
foreach ( $written['fonts'] as $font ) {
	$families[] = $font['fontFamily'];
}
$assert( array( 'wenfeng-zmxs', 'wenfeng-hcwjt' ) === $families, 'merged snapshot lost fontFamily' );
foreach ( array( 'wenfeng-comfortaa', 'wenfeng-cormorant', 'wenfeng-cuprum', 'wenfeng-zhi-mang-xing' ) as $fake_family ) {
	$assert( ! in_array( $fake_family, $families, true ), $fake_family . ' survived refresh' );
}
$assert( 2 === count( $GLOBALS['http_log'] ), 'manual refresh did not request both pages' );
$assert( false === strpos( $GLOBALS['http_log'][0]['url'], 'api_key' ), 'catalog URL contains a key' );
$assert( false === strpos( $GLOBALS['http_log'][0]['url'], 'search=' ), 'snapshot refresh sent a search query' );
$assert( false !== strpos( $GLOBALS['http_log'][0]['url'], 'page=1' ), 'refresh dropped the page query' );
$assert( false !== strpos( $GLOBALS['http_log'][0]['url'], 'status=published' ), 'refresh did not request published fonts' );
$assert( empty( $GLOBALS['http_log'][0]['args']['headers']['X-API-Key'] ), 'anonymous refresh sent the API key' );
$assert( isset( $GLOBALS['http_log'][0]['args']['timeout'] ) && (int) $GLOBALS['http_log'][0]['args']['timeout'] >= 30, 'catalog refresh HTTP timeout is under 30 seconds' );
$assert( false !== strpos( $GLOBALS['http_log'][1]['url'], 'page=2' ), 'second page was not requested' );
$assert( false !== strpos( $GLOBALS['http_log'][1]['url'], 'status=published' ), 'second page omitted published status' );
$assert( isset( $GLOBALS['http_log'][1]['args']['timeout'] ) && (int) $GLOBALS['http_log'][1]['args']['timeout'] >= 30, 'second catalog page HTTP timeout is under 30 seconds' );
$raw = (string) file_get_contents( WPFONTS_CATALOG_PATH );
$saved = json_decode( $raw, true );
$assert( is_array( $saved ) && isset( $saved['updated_at'] ) && is_int( $saved['updated_at'] ) && $saved['updated_at'] > 0, 'snapshot updated_at missing' );
$assert( isset( $saved['fonts'][0]['fontFamily'] ) && 'wenfeng-zmxs' === $saved['fonts'][0]['fontFamily'], 'snapshot file lost fontFamily' );
$assert( false === strpos( $raw, 'wenfeng-zhi-mang-xing' ), 'snapshot file stored the zhi-mang-xing alias' );
$assert( false === strpos( $raw, 'wenfeng-comfortaa' ), 'snapshot file stored comfortaa' );
$assert( false === strpos( $raw, 'wenfeng-cormorant' ), 'snapshot file stored cormorant' );
$assert( false === strpos( $raw, 'wenfeng-cuprum' ), 'snapshot file stored cuprum' );
$assert( false !== strpos( $saved['fonts'][0]['name'], '志莽' ), 'snapshot file dropped 志莽' );
$assert( false === strpos( $raw, 'normalizedName' ), 'snapshot file stored normalizedName' );
$assert( false === strpos( $raw, '7f48fdc1-8032-4d2d-8f94-5f64cce36943' ), 'snapshot file stored a UUID' );
$assert( false === strpos( $raw, 'wf_catalog_key_123' ), 'snapshot file stored the API key' );

$GLOBALS['http_log']   = array();
$GLOBALS['http_queue'] = array(
	array(
		'code' => 500,
		'body' => '',
	),
);
$again = WPFonts_Catalog::read( 1, '' );
$assert( array() === $GLOBALS['http_log'], 'snapshot hit requested the directory' );
$assert( ! empty( $again['ok'] ), 'snapshot hit failed' );
$assert( ! empty( $again['cached'] ), 'snapshot hit was not marked cached' );
$assert( 'wenfeng-zmxs' === $again['fonts'][0]['fontFamily'], 'snapshot hit lost fontFamily' );
$assert( false !== strpos( $again['fonts'][0]['name'], '志莽' ), 'snapshot hit dropped 志莽' );
$assert( 1 === count( $GLOBALS['http_queue'] ), 'snapshot hit consumed the HTTP queue' );

$filtered = WPFonts_Catalog::read( 1, '寒蝉' );
$assert( array() === $GLOBALS['http_log'], 'local search requested the directory' );
$assert( 1 === count( $filtered['fonts'] ), 'local search did not filter the snapshot' );
$assert( 'wenfeng-hcwjt' === $filtered['fonts'][0]['fontFamily'], 'local search returned the wrong family' );
$zhi_search = WPFonts_Catalog::read( 1, '志莽' );
$assert( 1 === count( $zhi_search['fonts'] ), '志莽 search missed the aliased family' );
$assert( 'wenfeng-zmxs' === $zhi_search['fonts'][0]['fontFamily'], '志莽 search returned the wrong family' );

$bytes                 = $raw;
$GLOBALS['transients'] = array();
$GLOBALS['http_log']   = array();
$GLOBALS['http_queue'] = array(
	array(
		'code' => 500,
		'body' => '',
	),
);
$stale = WPFonts_Catalog::refresh( true );
$assert( ! empty( $stale['ok'] ), 'failed refresh discarded the good snapshot' );
$assert( ! empty( $stale['stale'] ), 'failed refresh was not marked stale' );
$assert( 'wenfeng-zmxs' === $stale['fonts'][0]['fontFamily'], 'stale snapshot lost fontFamily' );
$assert( $bytes === (string) file_get_contents( WPFONTS_CATALOG_PATH ), 'failed refresh overwrote the good snapshot' );

$GLOBALS['transients']  = array();
$GLOBALS['http_queue']  = array(
	array(
		'code' => 200,
		'body' => $catalog_body( 1, 2, array( array( 'name' => '钟齐志莽行书', 'fontFamily' => 'wenfeng-zhi-mang-xing' ) ) ),
	),
	array(
		'code' => 500,
		'body' => '',
	),
);
$GLOBALS['http_log']    = array();
$partial                = WPFonts_Catalog::refresh( true );
$assert( ! empty( $partial['stale'] ), 'partial refresh should keep the previous snapshot' );
$assert( $bytes === (string) file_get_contents( WPFONTS_CATALOG_PATH ), 'partial refresh overwrote the good snapshot' );
$assert( 2 === count( $GLOBALS['http_log'] ), 'partial refresh stopped before the failing page' );

$reset();
$GLOBALS['http_queue'] = array( new WP_Error( 'http', 'down' ) );
$down                  = WPFonts_Catalog::refresh( true );
$assert( empty( $down['ok'] ), 'transport failure should not look successful' );
$assert( array() === $down['fonts'], 'transport failure should not invent fonts' );
$assert( ! is_file( WPFONTS_CATALOG_PATH ), 'transport failure wrote a snapshot' );

file_put_contents(
	WPFONTS_CATALOG_PATH,
	'{"updated_at":10,"fonts":[{"name":"钟齐志莽行书","fontFamily":"wenfeng-zhi-mang-xing"},{"name":"Comfortaa","fontFamily":"wenfeng-comfortaa"},{"name":"Cormorant","fontFamily":"wenfeng-cormorant"},{"name":"Cuprum","fontFamily":"wenfeng-cuprum"},{"name":"坏","fontFamily":"not-wenfeng"}]}'
);
$cleaned = WPFonts_Catalog::read( 1, '' );
$assert( 1 === count( $cleaned['fonts'] ), 'stored fake families were returned' );
$assert( 'wenfeng-zmxs' === $cleaned['fonts'][0]['fontFamily'], 'stored alias was not rewritten to zmxs' );
$assert( false !== strpos( $cleaned['fonts'][0]['name'], '志莽' ), 'stored 志莽 name was dropped' );
$cleaned_families = array();
foreach ( $cleaned['fonts'] as $font ) {
	$cleaned_families[] = $font['fontFamily'];
}
foreach ( array( 'wenfeng-comfortaa', 'wenfeng-cormorant', 'wenfeng-cuprum', 'wenfeng-zhi-mang-xing' ) as $fake_family ) {
	$assert( ! in_array( $fake_family, $cleaned_families, true ), $fake_family . ' survived a stored snapshot read' );
}

$GLOBALS['wpfonts_test_key'] = 'wf_catalog_key_123';
$reset();
$GLOBALS['http_queue']       = array(
	array(
		'code' => 401,
		'body' => '{"errorCode":"missing_api_key"}',
	),
	array(
		'code' => 200,
		'body' => $catalog_body(
			1,
			1,
			array(
				array(
					'name'       => '钟齐志莽行书',
					'fontFamily' => 'wenfeng-zhi-mang-xing',
				),
			)
		),
	),
);
$GLOBALS['http_log']         = array();
$authed                      = WPFonts_Catalog::refresh( true );
$assert( ! empty( $authed['ok'] ), '401 retry should accept the second body' );
$assert( 2 === count( $GLOBALS['http_log'] ), '401 should retry once' );
$assert( empty( $GLOBALS['http_log'][0]['args']['headers']['X-API-Key'] ), 'first catalog try should stay anonymous' );
$assert( isset( $GLOBALS['http_log'][1]['args']['headers']['X-API-Key'] ) && 'wf_catalog_key_123' === $GLOBALS['http_log'][1]['args']['headers']['X-API-Key'], 'retry did not send X-API-Key' );
$assert( false === strpos( $GLOBALS['http_log'][1]['url'], 'wf_catalog_key_123' ), 'API key leaked into the catalog URL' );
$assert( false === strpos( (string) file_get_contents( WPFONTS_CATALOG_PATH ), 'wf_catalog_key_123' ), 'API key was written into the snapshot' );

$GLOBALS['transients'][ WPFonts_Catalog::REFRESH_KEY ] = time();
$GLOBALS['http_log']                                   = array();
$GLOBALS['http_queue']                                 = array(
	array(
		'code' => 500,
		'body' => '',
	),
);
$cooled = WPFonts_Catalog::refresh( true );
$assert( array() === $GLOBALS['http_log'], 'manual refresh ignored the cooldown' );
$assert( ! empty( $cooled['cooling'] ), 'cooldown was not reported' );
$assert( 'wenfeng-zmxs' === $cooled['fonts'][0]['fontFamily'], 'cooled refresh dropped the snapshot family' );
$assert( false === strpos( (string) file_get_contents( WPFONTS_CATALOG_PATH ), 'wenfeng-zhi-mang-xing' ), 'cooled snapshot still stored zhi-mang-xing' );

$GLOBALS['wp_doing_cron'] = true;
$GLOBALS['http_log']      = array();
$GLOBALS['http_queue']    = array(
	array(
		'code' => 200,
		'body' => $catalog_body(
			1,
			1,
			array(
				array(
					'name'       => '寒蝉无机体',
					'fontFamily' => 'wenfeng-hcwjt',
				),
			)
		),
	),
);
$cron_write = WPFonts_Catalog::refresh( false );
$assert( ! empty( $cron_write['ok'] ), 'cron refresh should ignore the manual cooldown' );
$assert( 1 === count( $GLOBALS['http_log'] ), 'cron refresh did not call the directory' );
$assert( false !== strpos( (string) file_get_contents( WPFONTS_CATALOG_PATH ), 'wenfeng-hcwjt' ), 'cron refresh did not write fontFamily' );

$GLOBALS['wp_doing_cron'] = false;
$held                     = (string) file_get_contents( WPFONTS_CATALOG_PATH );
$GLOBALS['http_log']      = array();
$GLOBALS['http_queue']    = array(
	array(
		'code' => 200,
		'body' => $body,
	),
);
$blocked = WPFonts_Catalog::refresh( false );
$assert( empty( $blocked['ok'] ), 'refresh outside cron should not succeed' );
$assert( array() === $GLOBALS['http_log'], 'refresh outside cron called the directory' );
$assert( $held === (string) file_get_contents( WPFONTS_CATALOG_PATH ), 'refresh outside cron wrote the snapshot' );

$GLOBALS['is_admin'] = false;
$GLOBALS['http_log'] = array();
$front               = WPFonts_Catalog::read( 1, '' );
$assert( empty( $front['ok'] ), 'front read should fail closed' );
$assert( array() === $GLOBALS['http_log'], 'front read called the directory' );
$front_refresh = WPFonts_Catalog::refresh( true );
$assert( empty( $front_refresh['ok'] ), 'front refresh should fail closed' );
$assert( array() === $GLOBALS['http_log'], 'front refresh called the directory' );
$GLOBALS['is_admin'] = true;

$schedules = WPFonts_Catalog::cron_schedules( array() );
$assert( isset( $schedules['monthly']['interval'] ) && 2592000 === $schedules['monthly']['interval'], 'monthly schedule was not registered' );
$short = WPFonts_Catalog::cron_schedules(
	array(
		'monthly' => array(
			'interval' => 86400,
			'display'  => 'Daily',
		),
	)
);
$assert( 2592000 === $short['monthly']['interval'], 'a shorter monthly schedule was kept' );
$kept = WPFonts_Catalog::cron_schedules(
	array(
		'monthly' => array(
			'interval' => 2592000,
			'display'  => 'Already monthly',
		),
	)
);
$assert( 'Already monthly' === $kept['monthly']['display'], 'an existing monthly schedule was replaced' );

$GLOBALS['wpfonts_schedule_log'] = array();
WPFonts_Catalog::ensure_schedule();
WPFonts_Catalog::ensure_schedule();
$assert( 1 === count( $GLOBALS['wpfonts_schedule_log'] ), 'ensure_schedule registered more than one event' );
$assert( 'monthly' === $GLOBALS['wpfonts_schedule_log'][0][1], 'scheduled recurrence is not monthly' );
$assert( WPFonts_Catalog::CRON_HOOK === $GLOBALS['wpfonts_schedule_log'][0][2], 'scheduled hook drifted' );
$assert( abs( $GLOBALS['wpfonts_schedule_log'][0][0] - ( time() + 2592000 ) ) < 5, 'first cron run is sooner than a month' );
$assert( array() === $GLOBALS['http_log'], 'scheduling called the directory' );

foreach ( array( WPFONTS_CATALOG_PATH, WPFONTS_CATALOG_PATH . '.tmp' ) as $path ) {
	if ( is_file( $path ) ) {
		unlink( $path );
	}
}
$GLOBALS['wpfonts_cron_events']             = array();
$GLOBALS['wpfonts_schedule_log']            = array();
$GLOBALS['transients']                      = array();
$GLOBALS['http_log']                        = array();
$GLOBALS['http_queue']                      = array();
$GLOBALS['wp_doing_cron']                   = false;
WPFonts_Catalog::activate();
$assert( array() === $GLOBALS['http_log'], 'activation fetched the directory' );
$assert( ! is_file( WPFONTS_CATALOG_PATH ), 'activation wrote a snapshot' );
$boot_hooks = array();
foreach ( $GLOBALS['wpfonts_schedule_log'] as $entry ) {
	$boot_hooks[] = $entry[2];
}
$assert( in_array( WPFonts_Catalog::CRON_HOOK, $boot_hooks, true ), 'activation skipped the monthly event' );
$assert( in_array( WPFonts_Catalog::BOOTSTRAP_HOOK, $boot_hooks, true ), 'activation skipped the bootstrap event' );
$boot_count = 0;
foreach ( $GLOBALS['wpfonts_schedule_log'] as $entry ) {
	if ( WPFonts_Catalog::BOOTSTRAP_HOOK === $entry[2] ) {
		++$boot_count;
		$assert( 'single' === $entry[1], 'bootstrap event is recurring' );
	}
}
$assert( 1 === $boot_count, 'activation queued more than one bootstrap' );
WPFonts_Catalog::ensure_schedule();
$assert( 1 === $boot_count, 'a second ensure queued another bootstrap before the count was refreshed' );
$boot_count = 0;
foreach ( $GLOBALS['wpfonts_schedule_log'] as $entry ) {
	if ( WPFonts_Catalog::BOOTSTRAP_HOOK === $entry[2] ) {
		++$boot_count;
	}
}
$assert( 1 === $boot_count, 'ensure_schedule duplicated the bootstrap event' );

$GLOBALS['wp_doing_cron'] = true;
$GLOBALS['http_queue']    = array(
	array(
		'code' => 500,
		'body' => '',
	),
);
$failed_boot = WPFonts_Catalog::run_bootstrap();
unset( $failed_boot );
$assert( ! is_file( WPFONTS_CATALOG_PATH ), 'a failed bootstrap created a snapshot' );

$GLOBALS['http_log']   = array();
$GLOBALS['http_queue'] = array(
	array(
		'code' => 200,
		'body' => $catalog_body(
			1,
			1,
			array(
				array(
					'name'       => 'IBM Plex 无衬线简体中文',
					'fontFamily' => 'wenfeng-ibmps',
				),
			)
		),
	),
);
WPFonts_Catalog::run_bootstrap();
$assert( array() === $GLOBALS['http_log'], 'failed bootstrap did not honor 1h exponential backoff' );
$GLOBALS['wpfonts_test_now'] = time() + 3601;
WPFonts_Catalog::run_bootstrap();
unset( $GLOBALS['wpfonts_test_now'] );
$assert( is_file( WPFONTS_CATALOG_PATH ), 'bootstrap did not write a snapshot' );
$boot_saved = (string) file_get_contents( WPFONTS_CATALOG_PATH );
$assert( false !== strpos( $boot_saved, 'wenfeng-ibmps' ), 'bootstrap snapshot dropped fontFamily' );
$assert( false === strpos( $boot_saved, 'wenfeng-zhi-mang-xing' ), 'bootstrap sample used a family that 404s for zh-common' );
$GLOBALS['http_queue'] = array(
	array(
		'code' => 500,
		'body' => '',
	),
);
WPFonts_Catalog::run_bootstrap();
$assert( $boot_saved === (string) file_get_contents( WPFONTS_CATALOG_PATH ), 'bootstrap replaced a good snapshot' );
$GLOBALS['wp_doing_cron'] = false;

// Default SLIM_URL check without override: fetches single-file slim catalog first with gzip.
unset( $GLOBALS['wpfonts_slim_url_override'] );
$reset();
$GLOBALS['http_queue'] = array(
	array(
		'code'    => 200,
		'headers' => array( 'ETag' => '"slim-default-1"' ),
		'body'    => (string) json_encode(
			array(
				array(
					'name'   => 'IBM Plex 无衬线简体中文',
					'family' => 'wenfeng-ibmps',
				),
			)
		),
	),
);
$slim_default = WPFonts_Catalog::refresh( true );
$assert( ! empty( $slim_default['ok'] ) && 1 === count( $GLOBALS['http_log'] ), 'default refresh did not succeed via single-file SLIM_URL' );
$assert( WPFonts_Catalog::SLIM_URL === $GLOBALS['http_log'][0]['url'], 'default refresh did not request SLIM_URL first' );
$assert( 'gzip' === $GLOBALS['http_log'][0]['args']['headers']['Accept-Encoding'], 'default slim request omitted Accept-Encoding: gzip' );
