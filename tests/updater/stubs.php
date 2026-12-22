<?php
/**
 * WordPress stubs for updater.php.
 */

/**
 * Minimal WP_Error stub.
 */
class WP_Error {
	/**
	 * Error code.
	 *
	 * @var string
	 */
	private $code;

	/**
	 * Error message.
	 *
	 * @var string
	 */
	private $message;

	/**
	 * Error data.
	 *
	 * @var mixed
	 */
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

	/**
	 * @return string
	 */
	public function get_error_code() {
		return $this->code;
	}

	/**
	 * @return string
	 */
	public function get_error_message() {
		return $this->message;
	}

	/**
	 * @return mixed
	 */
	public function get_error_data() {
		return $this->data;
	}
}

$GLOBALS['wpfonts_test_filters']    = array();
$GLOBALS['wpfonts_test_actions']    = array();
$GLOBALS['wpfonts_test_transients'] = array();
$GLOBALS['wpfonts_test_http_log']   = array();
$GLOBALS['wpfonts_test_http_queue'] = array();

/**
 * @param mixed $thing Candidate value.
 * @return bool
 */
function is_wp_error( $thing ) {
	return ( $thing instanceof WP_Error );
}

/**
 * @param string   $hook     Hook name.
 * @param callable $callback Callback.
 * @param int      $priority Priority.
 * @param int      $args     Accepted args.
 * @return void
 */
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
	unset( $priority, $args );
	$GLOBALS['wpfonts_test_filters'][ $hook ][] = $callback;
}

/**
 * @param string   $hook     Hook name.
 * @param callable $callback Callback.
 * @param int      $priority Priority.
 * @param int      $args     Accepted args.
 * @return void
 */
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	unset( $priority, $args );
	$GLOBALS['wpfonts_test_actions'][ $hook ][] = $callback;
}

/**
 * @param string $hook  Hook name.
 * @param mixed  $value Value.
 * @param mixed  ...$args Extra args.
 * @return mixed
 */
function apply_filters( $hook, $value, ...$args ) {
	if ( empty( $GLOBALS['wpfonts_test_filters'][ $hook ] ) ) {
		return $value;
	}
	foreach ( $GLOBALS['wpfonts_test_filters'][ $hook ] as $cb ) {
		$value = call_user_func_array( $cb, array_merge( array( $value ), $args ) );
	}
	return $value;
}

/**
 * @param string $hook Hook name.
 * @param mixed  ...$args Action args.
 * @return void
 */
function do_action( $hook, ...$args ) {
	if ( empty( $GLOBALS['wpfonts_test_actions'][ $hook ] ) ) {
		return;
	}
	foreach ( $GLOBALS['wpfonts_test_actions'][ $hook ] as $cb ) {
		call_user_func_array( $cb, $args );
	}
}

/**
 * @param string $key Transient key.
 * @return mixed
 */
function get_site_transient( $key ) {
	return array_key_exists( $key, $GLOBALS['wpfonts_test_transients'] )
		? $GLOBALS['wpfonts_test_transients'][ $key ]['value']
		: false;
}

/**
 * @param string $key   Transient key.
 * @param mixed  $value Value.
 * @param int    $ttl   Expiration seconds.
 * @return bool
 */
function set_site_transient( $key, $value, $ttl = 0 ) {
	$GLOBALS['wpfonts_test_transients'][ $key ] = array(
		'value' => $value,
		'ttl'   => (int) $ttl,
	);
	return true;
}

/**
 * @param string $key Transient key.
 * @return bool
 */
function delete_site_transient( $key ) {
	unset( $GLOBALS['wpfonts_test_transients'][ $key ] );
	return true;
}

/**
 * @param mixed $data Data to encode.
 * @return string|false
 */
function wp_json_encode( $data ) {
	return json_encode( $data );
}

/**
 * @param string   $url       URL.
 * @param int|null $component Component.
 * @return mixed
 */
function wp_parse_url( $url, $component = -1 ) {
	return parse_url( $url, $component );
}

/**
 * @param string $url       URL.
 * @param array  $protocols Allowed protocols.
 * @return string
 */
function esc_url_raw( $url, $protocols = null ) {
	unset( $protocols );
	$url = trim( (string) $url );
	if ( ! preg_match( '#^https?://#i', $url ) ) {
		return '';
	}
	return filter_var( $url, FILTER_SANITIZE_URL ) ?: '';
}

/**
 * @param string $text Raw text.
 * @return string
 */
function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

/**
 * @param string $url  URL.
 * @param array  $args Request args.
 * @return array|WP_Error
 */
function wp_remote_post( $url, $args = array() ) {
	$GLOBALS['wpfonts_test_http_log'][] = array(
		'method' => 'POST',
		'url'    => $url,
		'args'   => $args,
	);
	if ( empty( $GLOBALS['wpfonts_test_http_queue'] ) ) {
		return new WP_Error( 'http_request_failed', 'No queued mock HTTP response.' );
	}
	return array_shift( $GLOBALS['wpfonts_test_http_queue'] );
}

/**
 * @param string $url  URL.
 * @param array  $args Request args.
 * @return array|WP_Error
 */
function wp_remote_get( $url, $args = array() ) {
	$GLOBALS['wpfonts_test_http_log'][] = array(
		'method' => 'GET',
		'url'    => $url,
		'args'   => $args,
	);
	if ( empty( $GLOBALS['wpfonts_test_http_queue'] ) ) {
		return new WP_Error( 'http_request_failed', 'No queued mock HTTP response.' );
	}
	return array_shift( $GLOBALS['wpfonts_test_http_queue'] );
}

/**
 * @param array $response HTTP response.
 * @return int
 */
function wp_remote_retrieve_response_code( $response ) {
	return isset( $response['response']['code'] ) ? (int) $response['response']['code'] : 0;
}

/**
 * @param array $response HTTP response.
 * @return string
 */
function wp_remote_retrieve_body( $response ) {
	return isset( $response['body'] ) ? (string) $response['body'] : '';
}

/**
 * Minimal get_plugin_data stub for local fallback test.
 *
 * @param string $plugin_file File path.
 * @param bool   $markup      Markup flag.
 * @param bool   $translate   Translate flag.
 * @return array
 */
function get_plugin_data( $plugin_file, $markup = true, $translate = true ) {
	unset( $markup, $translate );
	$raw    = is_readable( $plugin_file ) ? (string) file_get_contents( $plugin_file ) : '';
	$fields = array(
		'Name'        => 'Plugin Name',
		'PluginURI'   => 'Plugin URI',
		'Version'     => 'Version',
		'Description' => 'Description',
		'AuthorName'  => 'Author',
		'RequiresWP'  => 'Requires at least',
		'RequiresPHP' => 'Requires PHP',
	);
	$out    = array();
	foreach ( $fields as $key => $header ) {
		if ( preg_match( '/^ \* ' . preg_quote( $header, '/' ) . ':\s*(.+)$/m', $raw, $m ) ) {
			$out[ $key ] = trim( $m[1] );
		} else {
			$out[ $key ] = '';
		}
	}
	return $out;
}
