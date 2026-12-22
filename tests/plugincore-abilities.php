<?php
/**
 * Standalone offline unit tests for Wave 4C:
 * - WPFonts_Updater delegation to WenPai\PluginCore\Updater\UpdaterClient + wp_kses_post sanitization
 * - WPFonts_Ecosystem wiring to WenPai\PluginCore\Ecosystem\EcoServiceGuard (canonical IDs only)
 * - WordPress 6.9+ Core Ability `wpfonts/status` (WPFonts_Abilities)
 *
 * @package WPFonts
 */

if ( defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Run this file with PHP directly, not inside WordPress.\n" );
	exit( 1 );
}

define( 'ABSPATH', dirname( __DIR__ ) . '/' );
define( 'WP_PLUGIN_DIR', dirname( dirname( __DIR__ ) ) );
define( 'WPFONTS_VERSION', '2.0.0-rc.22' );
define( 'WPFONTS_BASENAME', 'wpfonts/wpfonts.php' );
define( 'WPFONTS_DIR_PATH', dirname( __DIR__ ) . '/' );

/**
 * Minimal WordPress WP_Error stub with get_error_data().
 */
class WP_Error {
	/** @var string */
	private $code;
	/** @var string */
	private $message;
	/** @var mixed */
	private $data;

	/**
	 * @param string $code    Error code.
	 * @param string $message Error message.
	 * @param mixed  $data    Optional error data.
	 */
	public function __construct( $code = '', $message = '', $data = '' ) {
		$this->code    = (string) $code;
		$this->message = (string) $message;
		$this->data    = $data;
	}

	/** @return string */
	public function get_error_code() {
		return $this->code;
	}

	/** @return string */
	public function get_error_message() {
		return $this->message;
	}

	/** @return mixed */
	public function get_error_data() {
		return $this->data;
	}
}

$GLOBALS['wpfonts_w4_filters']              = array();
$GLOBALS['wpfonts_w4_actions']              = array();
$GLOBALS['wpfonts_w4_options']              = array();
$GLOBALS['wpfonts_w4_transients']           = array();
$GLOBALS['wpfonts_w4_http_log']             = array();
$GLOBALS['wpfonts_w4_http_queue']           = array();
$GLOBALS['wpfonts_w4_can_manage']           = false;
$GLOBALS['wpfonts_w4_ability_categories']   = array();
$GLOBALS['wpfonts_w4_abilities']            = array();
$GLOBALS['wpfonts_w4_kses_calls']           = 0;

function is_wp_error( $thing ) {
	return ( $thing instanceof WP_Error );
}

function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
	unset( $args );
	$GLOBALS['wpfonts_w4_filters'][ $hook ][] = array(
		'callback' => $callback,
		'priority' => (int) $priority,
	);
}

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	unset( $args );
	$GLOBALS['wpfonts_w4_actions'][ $hook ][] = array(
		'callback' => $callback,
		'priority' => (int) $priority,
	);
}

function apply_filters( $hook, $value, ...$args ) {
	if ( empty( $GLOBALS['wpfonts_w4_filters'][ $hook ] ) ) {
		return $value;
	}
	foreach ( $GLOBALS['wpfonts_w4_filters'][ $hook ] as $entry ) {
		$value = call_user_func_array( $entry['callback'], array_merge( array( $value ), $args ) );
	}
	return $value;
}

function do_action( $hook, ...$args ) {
	if ( empty( $GLOBALS['wpfonts_w4_actions'][ $hook ] ) ) {
		return;
	}
	foreach ( $GLOBALS['wpfonts_w4_actions'][ $hook ] as $entry ) {
		call_user_func_array( $entry['callback'], $args );
	}
}

function get_option( $key, $default = false ) {
	return array_key_exists( $key, $GLOBALS['wpfonts_w4_options'] )
		? $GLOBALS['wpfonts_w4_options'][ $key ]
		: $default;
}

function update_option( $key, $value, $autoload = null ) {
	unset( $autoload );
	$GLOBALS['wpfonts_w4_options'][ $key ] = $value;
	return true;
}

function delete_option( $key ) {
	unset( $GLOBALS['wpfonts_w4_options'][ $key ] );
	return true;
}

function get_site_transient( $key ) {
	return array_key_exists( $key, $GLOBALS['wpfonts_w4_transients'] )
		? $GLOBALS['wpfonts_w4_transients'][ $key ]['value']
		: false;
}

function set_site_transient( $key, $value, $ttl = 0 ) {
	$GLOBALS['wpfonts_w4_transients'][ $key ] = array(
		'value' => $value,
		'ttl'   => (int) $ttl,
	);
	return true;
}

function delete_site_transient( $key ) {
	unset( $GLOBALS['wpfonts_w4_transients'][ $key ] );
	return true;
}

function get_transient( $key ) {
	return get_site_transient( $key );
}

function set_transient( $key, $value, $ttl = 0 ) {
	return set_site_transient( $key, $value, $ttl );
}

function delete_transient( $key ) {
	return delete_site_transient( $key );
}

function __( $text, $domain = 'default' ) {
	unset( $domain );
	return (string) $text;
}

function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

function esc_url_raw( $url, $protocols = null ) {
	unset( $protocols );
	$url = trim( (string) $url );
	if ( ! preg_match( '#^https?://#i', $url ) ) {
		return '';
	}
	return filter_var( $url, FILTER_SANITIZE_URL ) ?: '';
}

function wp_json_encode( $data ) {
	return json_encode( $data );
}

function wp_parse_url( $url, $component = -1 ) {
	return parse_url( $url, $component );
}

function sanitize_text_field( $text ) {
	return trim( strip_tags( (string) $text ) );
}

function wp_unslash( $value ) {
	return $value;
}

function is_admin() {
	return false;
}

function is_user_logged_in() {
	return false;
}

function current_user_can( $capability ) {
	return ( 'manage_options' === $capability ) && ! empty( $GLOBALS['wpfonts_w4_can_manage'] );
}

function wp_kses_post( $html ) {
	++$GLOBALS['wpfonts_w4_kses_calls'];
	$clean = (string) preg_replace( '#<(script|style|iframe|object|embed)\b[^>]*>.*?</\1>#is', '', (string) $html );
	$clean = (string) preg_replace( '/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $clean );
	return strip_tags( $clean, '<h2><h3><h4><p><ul><ol><li><strong><em><code><pre><a><br><blockquote>' );
}

function wp_remote_post( $url, $args = array() ) {
	$GLOBALS['wpfonts_w4_http_log'][] = array( 'method' => 'POST', 'url' => $url, 'args' => $args );
	if ( empty( $GLOBALS['wpfonts_w4_http_queue'] ) ) {
		return new WP_Error( 'http_request_failed', 'No queued mock HTTP response.' );
	}
	return array_shift( $GLOBALS['wpfonts_w4_http_queue'] );
}

function wp_remote_get( $url, $args = array() ) {
	$GLOBALS['wpfonts_w4_http_log'][] = array( 'method' => 'GET', 'url' => $url, 'args' => $args );
	if ( empty( $GLOBALS['wpfonts_w4_http_queue'] ) ) {
		return new WP_Error( 'http_request_failed', 'No queued mock HTTP response.' );
	}
	return array_shift( $GLOBALS['wpfonts_w4_http_queue'] );
}

function wp_safe_remote_get( $url, $args = array() ) {
	return wp_remote_get( $url, $args );
}

function wp_remote_retrieve_response_code( $response ) {
	return isset( $response['response']['code'] ) ? (int) $response['response']['code'] : 0;
}

function wp_remote_retrieve_body( $response ) {
	return isset( $response['body'] ) ? (string) $response['body'] : '';
}

function add_query_arg( $args, $url ) {
	$sep = ( false === strpos( $url, '?' ) ) ? '?' : '&';
	return $url . $sep . http_build_query( $args );
}

require_once WPFONTS_DIR_PATH . 'includes/class-wpfonts-ecosystem.php';
require_once WPFONTS_DIR_PATH . 'includes/class-wpfonts-link.php';
require_once WPFONTS_DIR_PATH . 'includes/class-wpfonts-health.php';
require_once WPFONTS_DIR_PATH . 'includes/class-wpfonts-settings.php';
require_once WPFONTS_DIR_PATH . 'includes/class-wpfonts-catalog.php';
require_once WPFONTS_DIR_PATH . 'includes/subset/class-wpfonts-precision-subset.php';
require_once WPFONTS_DIR_PATH . 'includes/class-wpfonts-embed.php';
require_once WPFONTS_DIR_PATH . 'includes/class-wpfonts-updater.php';
require_once WPFONTS_DIR_PATH . 'includes/class-wpfonts-abilities.php';

$failures = array();
$checks   = 0;
$assert   = static function ( $cond, $msg ) use ( &$failures, &$checks ) {
	++$checks;
	if ( ! $cond ) {
		$failures[] = $msg;
	}
};

// ---------------------------------------------------------------------------
// 1. Abilities API graceful no-op when WordPress < 6.9 (functions absent).
// ---------------------------------------------------------------------------
WPFonts_Abilities::register_category();
WPFonts_Abilities::register_abilities();
$assert( array() === $GLOBALS['wpfonts_w4_ability_categories'], 'register_category must no-op when wp_register_ability_category is absent.' );
$assert( array() === $GLOBALS['wpfonts_w4_abilities'], 'register_abilities must no-op when wp_register_ability is absent.' );

// Verify file line budget (<= 250 lines).
$abilities_lines = count( file( WPFONTS_DIR_PATH . 'includes/class-wpfonts-abilities.php' ) );
$assert( $abilities_lines <= 250, "includes/class-wpfonts-abilities.php exceeds 250 lines ({$abilities_lines}L)." );

// Define WordPress 6.9+ Core Abilities API stubs at runtime (non-hoisted) after verifying <6.9 no-op.
if ( ! function_exists( 'wp_register_ability' ) ) {
	function wp_has_ability_category( $slug ) {
		return isset( $GLOBALS['wpfonts_w4_ability_categories'][ $slug ] );
	}

	function wp_register_ability_category( $slug, array $args ) {
		$GLOBALS['wpfonts_w4_ability_categories'][ $slug ] = $args;
	}

	function wp_register_ability( $name, array $args ) {
		$GLOBALS['wpfonts_w4_abilities'][ $name ] = $args;
	}
}

// ---------------------------------------------------------------------------
// 2. EcoServiceGuard canonical IDs & runtime enforcement.
// ---------------------------------------------------------------------------
$declared  = WPFonts_Ecosystem::declared_services();
$canonical = \WenPai\PluginCore\Registry\EcosystemCatalog::ids();
$assert( array( 'wpbridge_updates', 'windfonts_cloud' ) === $declared, 'WPFonts_Ecosystem must declare only wpbridge_updates and windfonts_cloud.' );
foreach ( $declared as $sid ) {
	$assert( in_array( $sid, $canonical, true ), "Service ID {$sid} is not in EcosystemCatalog::ids()." );
}

$guard = WPFonts_Ecosystem::guard();
$assert( $guard instanceof \WenPai\PluginCore\Ecosystem\EcoServiceGuard, 'WPFonts_Ecosystem::guard() must return EcoServiceGuard.' );
$assert( true === WPFonts_Ecosystem::is_service_enabled( 'wpbridge_updates' ), 'wpbridge_updates must be enabled.' );
$assert( true === WPFonts_Ecosystem::is_service_enabled( 'windfonts_cloud' ), 'windfonts_cloud must default to enabled.' );

// Tier 0 wpbridge_updates cannot be disabled.
$tier0_err = $guard->set_service_enabled( 'wpbridge_updates', false );
$assert( is_wp_error( $tier0_err ) && 'wenpai_tier0_locked' === $tier0_err->get_error_code(), 'wpbridge_updates must stay locked as Tier 0.' );

// Disabling windfonts_cloud short-circuits all Windfonts outbound HTTP & front embeds.
$dis_res = $guard->set_service_enabled( 'windfonts_cloud', false );
$assert( is_array( $dis_res ) && false === $dis_res['enabled'], 'Disabling windfonts_cloud must succeed.' );
$assert( false === WPFonts_Ecosystem::is_service_enabled( 'windfonts_cloud' ), 'is_service_enabled(windfonts_cloud) must be false after disable.' );
$assert_err = WPFonts_Ecosystem::assert_service_enabled( 'windfonts_cloud' );
$assert( is_wp_error( $assert_err ) && 'wenpai_service_disabled' === $assert_err->get_error_code(), 'assert_service_enabled must return WP_Error when disabled.' );

$sample_settings = array_merge(
	WPFonts_Settings::defaults(),
	array(
		'cdn_enabled'      => 1,
		'region'           => 'hk',
		'family'           => 'wenfeng-syhtcn',
		'conditional_load' => 1,
		'precision_subset' => 1,
	)
);
$GLOBALS['wpfonts_w4_options'][ WPFonts_Settings::OPTION ]               = $sample_settings;
$GLOBALS['wpfonts_w4_options'][ WPFonts_Settings::KEY_OPTION ]           = 'wpfonts-local-key-placeholder';
$GLOBALS['wpfonts_w4_options'][ WPFonts_Settings::SUBSET_SECRET_OPTION ] = 'wpfonts-local-subset-placeholder';

$http_before = count( $GLOBALS['wpfonts_w4_http_log'] );
$health_off  = WPFonts_Health::query( 'wpfonts-local-key-placeholder' );
$probe_off   = WPFonts_Link::probe_stylesheet( $sample_settings );
$front_settings = array_merge( $sample_settings, array( 'conditional_load' => 0 ) );
$embed_off      = WPFonts_Embed::active_page_urls( $front_settings );
$cat_off     = WPFonts_Catalog::refresh( true );
$assert( 'unreachable' === $health_off, 'WPFonts_Health::query must return unreachable when windfonts_cloud is disabled.' );
$assert( 'unchecked' === ( $probe_off['status'] ?? '' ), 'WPFonts_Link::probe_stylesheet must return unchecked when windfonts_cloud is disabled.' );
$assert( array() === $embed_off, 'WPFonts_Embed::active_page_urls must return empty array when windfonts_cloud is disabled.' );
$assert( empty( $cat_off['ok'] ), 'WPFonts_Catalog::refresh must fail closed when windfonts_cloud is disabled.' );
$assert( $http_before === count( $GLOBALS['wpfonts_w4_http_log'] ), 'Zero outbound HTTP calls allowed while windfonts_cloud is disabled.' );

// Preset offline vs full_ecosystem.
$offline_preset = $guard->apply_preset( \WenPai\PluginCore\Ecosystem\EcoServiceGuard::PRESET_OFFLINE );
$assert( is_array( $offline_preset ) && true === $offline_preset['states']['wpbridge_updates'] && false === $offline_preset['states']['windfonts_cloud'], 'Offline preset must keep wpbridge_updates on and windfonts_cloud off.' );

$full_preset = $guard->apply_preset( \WenPai\PluginCore\Ecosystem\EcoServiceGuard::PRESET_FULL );
$assert( is_array( $full_preset ) && true === $full_preset['states']['windfonts_cloud'], 'Full preset must re-enable windfonts_cloud.' );
$embed_on = WPFonts_Embed::active_page_urls( $front_settings );
$assert( count( $embed_on ) >= 1, 'Re-enabling windfonts_cloud must restore front-end stylesheet resolution.' );

// ---------------------------------------------------------------------------
// 3. WordPress 6.9+ Core Ability `wpfonts/status` registration, auth, and redaction.
// ---------------------------------------------------------------------------
WPFonts_Abilities::init();
do_action( 'wp_abilities_api_categories_init' );
do_action( 'wp_abilities_api_init' );

$assert( isset( $GLOBALS['wpfonts_w4_ability_categories']['wenpai'] ), 'Category wenpai must be registered on wp_abilities_api_categories_init.' );
$assert( isset( $GLOBALS['wpfonts_w4_abilities']['wpfonts/status'] ), 'Ability wpfonts/status must be registered on wp_abilities_api_init.' );

$ability = $GLOBALS['wpfonts_w4_abilities']['wpfonts/status'];
$assert( 'wenpai' === ( $ability['category'] ?? '' ), 'wpfonts/status category must be wenpai.' );
$assert( true === ( $ability['meta']['annotations']['readonly'] ?? false ), 'wpfonts/status must be marked readonly.' );
$assert( false === ( $ability['meta']['annotations']['destructive'] ?? true ), 'wpfonts/status must be non-destructive.' );
$assert( true === ( $ability['meta']['annotations']['idempotent'] ?? false ), 'wpfonts/status must be idempotent.' );

// Permission callback enforcement.
$GLOBALS['wpfonts_w4_can_manage'] = false;
$assert( false === call_user_func( $ability['permission_callback'] ), 'permission_callback must deny users without manage_options.' );
$GLOBALS['wpfonts_w4_can_manage'] = true;
$assert( true === call_user_func( $ability['permission_callback'] ), 'permission_callback must allow manage_options administrators.' );

// Execute callback returns sanitized status and NEVER exposes secrets.
$status = call_user_func( $ability['execute_callback'], array() );
$assert( '2.0.0-rc.22' === ( $status['version'] ?? '' ), 'status.version mismatch.' );
$assert( 'wenfeng-syhtcn' === ( $status['active_font_family'] ?? '' ), 'status.active_font_family mismatch.' );
$assert( true === ( $status['cdn_enabled'] ?? false ), 'status.cdn_enabled mismatch.' );
$assert( 'hk' === ( $status['region'] ?? '' ), 'status.region mismatch.' );
$assert( true === ( $status['conditional_load'] ?? false ), 'status.conditional_load mismatch.' );
$assert( true === ( $status['precision_subset_enabled'] ?? false ), 'status.precision_subset_enabled mismatch.' );
$assert( true === ( $status['precision_subset_secret_configured'] ?? false ), 'status.precision_subset_secret_configured mismatch.' );
$assert( true === ( $status['eco_services']['services']['windfonts_cloud']['enabled'] ?? false ), 'status.eco_services must reflect enabled windfonts_cloud.' );
$assert( true === ( $status['eco_services']['services']['wpbridge_updates']['enabled'] ?? false ), 'status.eco_services must reflect enabled wpbridge_updates.' );

$encoded_status = (string) json_encode( $status );
$assert( false === strpos( $encoded_status, 'wpfonts-local-subset-placeholder' ), 'wpfonts/status MUST NEVER expose subset_secret value.' );
$assert( false === strpos( $encoded_status, 'wpfonts-local-key-placeholder' ), 'wpfonts/status MUST NEVER expose api_key value.' );
$assert( ! array_key_exists( 'subset_secret', $status ) && ! array_key_exists( 'api_key', $status ), 'wpfonts/status must not include subset_secret or api_key keys.' );

// Live reflection of EcoServiceGuard disable inside wpfonts/status.
$guard->set_service_enabled( 'windfonts_cloud', false );
$status_off = call_user_func( $ability['execute_callback'], array() );
$assert( false === ( $status_off['eco_services']['services']['windfonts_cloud']['enabled'] ?? true ), 'wpfonts/status must reflect disabled windfonts_cloud.' );
$guard->set_service_enabled( 'windfonts_cloud', true );

// ---------------------------------------------------------------------------
// 4. UpdaterClient delegation, integrity guard hooks, and wp_kses_post sanitization.
// ---------------------------------------------------------------------------
$GLOBALS['wpfonts_w4_filters']    = array();
$GLOBALS['wpfonts_w4_actions']    = array();
$GLOBALS['wpfonts_w4_transients'] = array();
$GLOBALS['wpfonts_w4_http_log']   = array();
$GLOBALS['wpfonts_w4_http_queue'] = array();

$updater = new WPFonts_Updater( 'wpfonts/wpfonts.php', '2.0.0-rc.22' );
$client  = $updater->get_core_client();
$assert( $client instanceof \WenPai\PluginCore\Updater\UpdaterClient, 'WPFonts_Updater must delegate to WenPai\\PluginCore\\Updater\\UpdaterClient.' );
$assert( ! empty( $GLOBALS['wpfonts_w4_filters']['upgrader_pre_download'] ) && count( $GLOBALS['wpfonts_w4_filters']['upgrader_pre_download'] ) >= 2, 'UpdaterClient integrity guard must register upgrader_pre_download hooks.' );

// Verify update-check carries SHA-256 metadata via UpdaterClient.
$zero_entropy_sha = str_repeat( 'a', 64 );
$GLOBALS['wpfonts_w4_http_queue'][] = array(
	'response' => array( 'code' => 200 ),
	'body'     => json_encode(
		array(
			'plugins' => array(
				'wpfonts/wpfonts.php' => array(
					'version' => '2.0.0',
					'package' => 'https://downloads.feicode.com/WenPai-org/wpfonts/releases/download/v2.0.0/wpfonts-2.0.0.zip',
					'sha256'  => $zero_entropy_sha,
					'icons'   => array(
						'1x'  => 'https://updates.wenpai.net/assets/wpfonts/icon-128x128.png',
						'svg' => 'https://updates.wenpai.net/assets/wpfonts/icon-256x256.svg',
					),
				),
			),
		)
	),
);
$update_obj = apply_filters( 'update_plugins_updates.wenpai.net', false, array( 'Version' => '2.0.0-rc.22' ), 'wpfonts/wpfonts.php', array( 'zh_CN' ) );
$assert( is_object( $update_obj ) && '2.0.0' === ( $update_obj->new_version ?? '' ), 'Delegated update-check must return newer version 2.0.0.' );
$assert( $zero_entropy_sha === ( $update_obj->sha256 ?? '' ), 'Delegated update-check must preserve sha256 from UpdaterClient.' );
$assert( ! isset( $update_obj->icons['svg'] ) && isset( $update_obj->icons['1x'] ), 'Delegated update-check must strip broken svg icon.' );

// Verify plugin_info sanitizes raw HTML sections via wp_kses_post().
$GLOBALS['wpfonts_w4_kses_calls']   = 0;
$GLOBALS['wpfonts_w4_http_queue'][] = array(
	'response' => array( 'code' => 200 ),
	'body'     => json_encode(
		array(
			'name'     => '文派字库',
			'slug'     => 'wpfonts',
			'version'  => '2.0.0',
			'sections' => array(
				'changelog' => '<div><script>alert(1)</script><p>Release notes</p><img src="https://example.test/x.png" onerror="alert(2)"></div>',
			),
		)
	),
);
$info_obj = apply_filters( 'plugins_api', false, 'plugin_information', (object) array( 'slug' => 'wpfonts' ) );
$assert( is_object( $info_obj ), 'Delegated plugins_api must return plugin info object.' );
$assert( $GLOBALS['wpfonts_w4_kses_calls'] >= 1, 'plugin_info must sanitize sections via wp_kses_post().' );
$changelog_html = isset( $info_obj->sections['changelog'] ) ? (string) $info_obj->sections['changelog'] : '';
$assert( false === stripos( $changelog_html, '<script' ) && false === stripos( $changelog_html, 'onerror' ), 'wp_kses_post must strip script tags and event handlers from plugin_info sections.' );
$assert( false !== strpos( $changelog_html, '<p>Release notes</p>' ), 'wp_kses_post must preserve safe HTML paragraphs.' );

// Verify clear_cache flushes UpdaterClient transients too.
$updater->clear_cache();
$assert( false === get_site_transient( WPFonts_Updater::UPDATE_CACHE_KEY ), 'clear_cache must purge WPFonts update cache.' );
$assert( false === get_site_transient( 'wenpai_upd_inf_' . md5( 'wpfonts/wpfonts.php' ) ), 'clear_cache must flush UpdaterClient info cache.' );

if ( array() !== $failures ) {
	fwrite( STDERR, implode( "\n", $failures ) . "\n" );
	exit( 1 );
}

printf(
	"PASS: Wave 4C PluginCore + Abilities verified (%d assertions: UpdaterClient delegation, wp_kses_post sanitization, EcoServiceGuard canonical IDs & gating, wpfonts/status readonly & secret-free).\n",
	$checks
);
