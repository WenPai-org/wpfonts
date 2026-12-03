<?php
/**
 * WordPress and WP_Theme_JSON_Resolver stubs for global-styles.php.
 */

$catalog_dir = sys_get_temp_dir() . '/wpfonts-gs-' . getmypid();
if ( ! is_dir( $catalog_dir ) && ! mkdir( $catalog_dir, 0777, true ) && ! is_dir( $catalog_dir ) ) {
	fwrite( STDERR, "Could not create temp dir.\n" );
	exit( 1 );
}
define( 'WPFONTS_CATALOG_PATH', $catalog_dir . '/catalog.json' );

$GLOBALS['wpfonts_actions']  = array();
$GLOBALS['wpfonts_options']  = array();
$GLOBALS['wpfonts_updates']  = array();
$GLOBALS['wpfonts_inserts']  = array();
$GLOBALS['wpfonts_terms']    = array();
$GLOBALS['wpfonts_gs_post']  = null;
$GLOBALS['wpfonts_can_edit'] = false;
$GLOBALS['wpfonts_cron']     = false;
$GLOBALS['wpfonts_cleaned']  = 0;

/**
 * @param string $hook Hook.
 * @param mixed  $callback Callback.
 * @param int    $priority Priority.
 * @param int    $accepted_args Accepted args.
 * @return void
 */
function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['wpfonts_actions'][] = array( $hook, $callback, $priority, $accepted_args );
}

/**
 * @param string $hook Hook.
 * @param mixed  $callback Callback.
 * @param int    $priority Priority.
 * @param int    $accepted_args Accepted args.
 * @return void
 */
function add_filter( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
	unset( $hook, $callback, $priority, $accepted_args );
}

/**
 * @param string $text Text.
 * @param string $domain Domain.
 * @return string
 */
function __( $text, $domain = 'default' ) {
	unset( $domain );
	return $text;
}

/**
 * @param mixed $thing Thing.
 * @return bool
 */
function is_wp_error( $thing ) {
	unset( $thing );
	return false;
}

/**
 * @param string $name Option name.
 * @param mixed  $default Default.
 * @return mixed
 */
function get_option( $name, $default = false ) {
	if ( isset( $GLOBALS['wpfonts_options'][ $name ] ) ) {
		return $GLOBALS['wpfonts_options'][ $name ];
	}
	return $default;
}

/**
 * @param string $name Option name.
 * @param mixed  $value Value.
 * @param mixed  $autoload Autoload.
 * @return bool
 */
function update_option( $name, $value, $autoload = null ) {
	unset( $autoload );
	$GLOBALS['wpfonts_options'][ $name ] = $value;
	$GLOBALS['wpfonts_option_writes'][]  = $name;
	return true;
}

/**
 * @param mixed $data Data.
 * @param int   $options Options.
 * @param int   $depth Depth.
 * @return string|false
 */
function wp_json_encode( $data, $options = 0, $depth = 512 ) {
	return json_encode( $data, $options, $depth );
}

/**
 * @param string $value Value.
 * @return string
 */
function wp_slash( $value ) {
	return addslashes( (string) $value );
}

/**
 * @param string $value Value.
 * @return string
 */
function wp_unslash( $value ) {
	return stripslashes( (string) $value );
}

/**
 * @return string
 */
function get_stylesheet() {
	return 'fixture-theme';
}

/**
 * @param int $post_id Post id.
 * @return object|null
 */
function get_post( $post_id ) {
	unset( $post_id );
	return $GLOBALS['wpfonts_gs_post'];
}

/**
 * @param array $post Post fields.
 * @param bool  $wp_error Return an error object.
 * @return int
 */
function wp_update_post( $post, $wp_error = false ) {
	unset( $wp_error );
	$GLOBALS['wpfonts_updates'][] = $post;
	if ( is_object( $GLOBALS['wpfonts_gs_post'] ) ) {
		$GLOBALS['wpfonts_gs_post']->post_content = wp_unslash( $post['post_content'] );
	}
	return (int) $post['ID'];
}

/**
 * @param array $post Post fields.
 * @param bool  $wp_error Return an error object.
 * @return int
 */
function wp_insert_post( $post, $wp_error = false ) {
	unset( $wp_error );
	$GLOBALS['wpfonts_inserts'][] = $post;
	$GLOBALS['wpfonts_gs_post']   = (object) array(
		'ID'           => 8,
		'post_content' => wp_unslash( $post['post_content'] ),
	);
	return 8;
}

/**
 * @param int          $post_id Post id.
 * @param string|array $terms Terms.
 * @param string       $taxonomy Taxonomy.
 * @return array
 */
function wp_set_object_terms( $post_id, $terms, $taxonomy ) {
	$GLOBALS['wpfonts_terms'][] = array( $post_id, $terms, $taxonomy );
	return array( 1 );
}

/**
 * @param string $capability Capability.
 * @return bool
 */
function current_user_can( $capability ) {
	unset( $capability );
	return ! empty( $GLOBALS['wpfonts_can_edit'] );
}

/**
 * @return bool
 */
function wp_doing_cron() {
	return ! empty( $GLOBALS['wpfonts_cron'] );
}

/**
 * Stand-in for the user global styles lookup.
 */
class WP_Theme_JSON_Resolver {

	/**
	 * @return int
	 */
	public static function get_user_global_styles_post_id() {
		if ( is_object( $GLOBALS['wpfonts_gs_post'] ) && ! empty( $GLOBALS['wpfonts_gs_post']->ID ) ) {
			return (int) $GLOBALS['wpfonts_gs_post']->ID;
		}
		return 0;
	}

	/**
	 * @return void
	 */
	public static function clean_cached_data() {
		++$GLOBALS['wpfonts_cleaned'];
	}
}
