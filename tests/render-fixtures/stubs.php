<?php
/**
 * WordPress stubs for render-fixtures.php.
 */

$GLOBALS['fixture_options'] = array();

/**
 * @param string $hook Hook.
 * @param mixed  $callback Callback.
 * @param int    $priority Priority.
 * @param int    $accepted_args Accepted args.
 * @return void
 */
function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
	unset( $hook, $callback, $priority, $accepted_args );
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
 * @return string
 */
function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

/**
 * @param string $text Text.
 * @return string
 */
function esc_attr( $text ) {
	return esc_html( $text );
}

/**
 * Fixture stand-in for WordPress esc_js().
 *
 * @param string $text Text.
 * @return string
 */
function esc_js( $text ) {
	return str_replace(
		array( '\\', "'", '"', "\n", "\r" ),
		array( '\\\\', "\\'", '\\"', '\\n', '\\r' ),
		(string) $text
	);
}

/**
 * @param string $url URL.
 * @return string
 */
function esc_url( $url ) {
	$url = trim( (string) $url );
	if ( preg_match( '#^(https?:|/)#i', $url ) ) {
		return esc_attr( $url );
	}
	return '';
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
 * @param string $text Text.
 * @param string $domain Domain.
 * @return string
 */
function esc_html__( $text, $domain = 'default' ) {
	return esc_html( __( $text, $domain ) );
}

/**
 * @param string $text Text.
 * @param string $domain Domain.
 * @return string
 */
function esc_attr__( $text, $domain = 'default' ) {
	return esc_attr( __( $text, $domain ) );
}

/**
 * @param string $text Text.
 * @param string $domain Domain.
 * @return void
 */
function esc_html_e( $text, $domain = 'default' ) {
	echo esc_html__( $text, $domain );
}

/**
 * @param mixed  $helper Helper.
 * @param mixed  $current Current.
 * @param bool   $display Echo or return.
 * @param string $type Attribute name.
 * @return string
 */
function wpfonts_checked_selected_helper( $helper, $current, $display, $type ) {
	$result = ( (string) $helper === (string) $current ) ? " $type='$type'" : '';
	if ( $display ) {
		echo $result; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixture helper, fixed attribute.
	}
	return $result;
}

/**
 * @param mixed $checked Checked.
 * @param mixed $current Current.
 * @param bool  $display Echo or return.
 * @return string
 */
function checked( $checked, $current = true, $display = true ) {
	return wpfonts_checked_selected_helper( $checked, $current, $display, 'checked' );
}

/**
 * @param mixed $selected Selected.
 * @param mixed $current Current.
 * @param bool  $display Echo or return.
 * @return string
 */
function selected( $selected, $current = true, $display = true ) {
	return wpfonts_checked_selected_helper( $selected, $current, $display, 'selected' );
}

/**
 * @param mixed $disabled Disabled.
 * @param mixed $current Current.
 * @param bool  $display Echo or return.
 * @return string
 */
function disabled( $disabled, $current = true, $display = true ) {
	return wpfonts_checked_selected_helper( $disabled, $current, $display, 'disabled' );
}

/**
 * @param mixed $args Args.
 * @param array $defaults Defaults.
 * @return array
 */
function wp_parse_args( $args, $defaults = array() ) {
	if ( is_object( $args ) ) {
		$args = get_object_vars( $args );
	}
	if ( ! is_array( $args ) ) {
		$args = array();
	}
	return array_merge( $defaults, $args );
}

/**
 * @param string $key Key.
 * @return string
 */
function sanitize_key( $key ) {
	$key = strtolower( (string) $key );
	return (string) preg_replace( '/[^a-z0-9_\-]/', '', $key );
}

/**
 * @param string $text Text.
 * @return string
 */
function sanitize_text_field( $text ) {
	return trim( (string) $text );
}

/**
 * @param string $class Class name.
 * @return string
 */
function sanitize_html_class( $class ) {
	return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $class );
}

/**
 * @param string $context Context.
 * @return array<string, array<string, bool>>
 */
function wp_kses_allowed_html( $context = '' ) {
	return array();
}

/**
 * Fixture stub: keeps the tag allowlist, skips attribute filtering.
 *
 * @param string $html    HTML.
 * @param array  $allowed Allowed tags.
 * @return string
 */
function wp_kses( $html, $allowed ) {
	return strip_tags( (string) $html, '<' . implode( '><', array_keys( (array) $allowed ) ) . '>' );
}

/**
 * @param mixed $value Value.
 * @return mixed
 */
function wp_unslash( $value ) {
	return $value;
}

/**
 * Fixture stand-in for wp_json_encode().
 *
 * @param mixed $data Data.
 * @param int   $options Options.
 * @param int   $depth Depth.
 * @return string|false
 */
function wp_json_encode( $data, $options = 0, $depth = 512 ) {
	return json_encode( $data, $options | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT, $depth );
}

/**
 * @param string $path Path.
 * @return string
 */
function admin_url( $path = '' ) {
	return 'https://example.test/wp-admin/' . ltrim( (string) $path, '/' );
}

/**
 * @param string $path Path.
 * @return string
 */
function home_url( $path = '' ) {
	return 'https://example.test/' . ltrim( (string) $path, '/' );
}

/**
 * @param array  $args Query args.
 * @param string $url Base URL.
 * @return string
 */
function add_query_arg( $args, $url ) {
	return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args );
}

/**
 * @param string $cap Capability.
 * @return bool
 */
function current_user_can( $cap ) {
	unset( $cap );
	return true;
}

/**
 * @param string $message Message.
 * @return void
 */
function wp_die( $message = '' ) {
	fwrite( STDERR, $message . "\n" );
	exit( 1 );
}

/**
 * @param string $group Settings group.
 * @return void
 */
function settings_fields( $group ) {
	echo '<input type="hidden" name="option_page" value="' . esc_attr( $group ) . '">';
}

/**
 * @param string $action Action.
 * @return void
 */
function wp_nonce_field( $action ) {
	echo '<input type="hidden" name="_wpnonce" value="fixture">';
	echo '<input type="hidden" name="_wp_http_referer" value="' . esc_attr( $action ) . '">';
}

/**
 * @param int $number Number.
 * @return string
 */
function number_format_i18n( $number ) {
	return (string) $number;
}

/**
 * @param string $name Option name.
 * @param mixed  $default Default.
 * @return mixed
 */
function get_option( $name, $default = false ) {
	if ( array_key_exists( $name, $GLOBALS['fixture_options'] ) ) {
		return $GLOBALS['fixture_options'][ $name ];
	}
	return $default;
}
