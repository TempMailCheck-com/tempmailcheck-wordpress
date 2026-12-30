<?php
/**
 * Minimal stand-ins for the WordPress functions the plugin uses.
 *
 * They behave like WordPress where it matters to the plugin (hooks with priorities and
 * accepted_args, options, transients with TTLs, nonces, escaping, JSON responses that stop
 * execution) and record what happened so tests can assert on it.
 *
 * @package TempMailCheck\Tests
 */

// phpcs:ignoreFile -- Test stubs mirror WordPress signatures.

/** Thrown by wp_die(). */
class WPDieException extends Exception {
	public $status;
	public function __construct( $message, $status ) {
		parent::__construct( (string) $message );
		$this->status = $status;
	}
}

/** Thrown by wp_send_json_success() / wp_send_json_error(). */
class JsonResponseException extends Exception {
	public $success;
	public $data;
	public $status;
	public function __construct( $success, $data, $status ) {
		parent::__construct( 'json' );
		$this->success = $success;
		$this->data    = $data;
		$this->status  = $status;
	}
}

/** Thrown by wp_safe_redirect() so the `exit` after it is never reached. */
class RedirectException extends Exception {
	public $location;
	public function __construct( $location ) {
		parent::__construct( 'redirect' );
		$this->location = $location;
	}
}

/** Global state shared by the stubs. */
class WP_Stub {
	public static $options;
	public static $transients;
	public static $filters;
	public static $http_queue;
	public static $http_log;
	public static $caps;
	public static $logged_in;
	public static $settings_errors;
	public static $rest;
	public static $multisite;
	public static $sites;
	public static $switched;
	public static $screen;
	public static $enqueued;
	public static $localized;
	public static $privacy_content;
	public static $registered_settings;
	public static $activation_hooks = array();
	public static $now;

	public static function reset() {
		self::$options             = array( 'date_format' => 'F j, Y', 'time_format' => 'g:i a' );
		self::$transients          = array();
		self::$filters             = array();
		self::$http_queue          = array();
		self::$http_log            = array();
		self::$caps                = array();
		self::$logged_in           = false;
		self::$settings_errors     = array();
		self::$rest                = false;
		self::$multisite           = false;
		self::$sites               = array( 1 );
		self::$switched            = array();
		self::$screen              = null;
		self::$enqueued            = array();
		self::$localized           = array();
		self::$privacy_content     = array();
		self::$registered_settings = array();
		self::$now                 = 1767225600;
		$_POST                     = array();
		$_GET                      = array();
		$_REQUEST                  = array();
	}

	/** Queue an HTTP answer for the next wp_remote_get(): array( status, body ) or a WP_Error. */
	public static function queue_response( $status_or_error, $body = null ) {
		if ( $status_or_error instanceof WP_Error ) {
			self::$http_queue[] = $status_or_error;
			return;
		}
		self::$http_queue[] = array(
			'response' => array( 'code' => $status_or_error, 'message' => '' ),
			'body'     => is_string( $body ) ? $body : json_encode( $body ),
			'headers'  => array(),
		);
	}

	/** Become a logged-in user with these capabilities. */
	public static function login( array $caps = array() ) {
		self::$logged_in = true;
		self::$caps      = $caps;
	}
}
WP_Stub::reset();

class WP_Error {
	public $errors     = array();
	public $error_data = array();

	public function __construct( $code = '', $message = '', $data = '' ) {
		if ( '' === $code ) {
			return;
		}
		$this->add( $code, $message, $data );
	}

	public function add( $code, $message, $data = '' ) {
		$this->errors[ $code ][] = $message;
		if ( '' !== $data && null !== $data ) {
			$this->error_data[ $code ] = $data;
		}
	}

	public function has_errors() {
		return ! empty( $this->errors );
	}

	public function get_error_codes() {
		return array_keys( $this->errors );
	}

	public function get_error_code() {
		$codes = $this->get_error_codes();
		return $codes ? $codes[0] : '';
	}

	public function get_error_messages( $code = '' ) {
		if ( '' === $code ) {
			$all = array();
			foreach ( $this->errors as $messages ) {
				$all = array_merge( $all, $messages );
			}
			return $all;
		}
		return isset( $this->errors[ $code ] ) ? $this->errors[ $code ] : array();
	}

	public function get_error_message( $code = '' ) {
		if ( '' === $code ) {
			$code = $this->get_error_code();
		}
		$messages = $this->get_error_messages( $code );
		return $messages ? $messages[0] : '';
	}

	public function get_error_data( $code = '' ) {
		if ( '' === $code ) {
			$code = $this->get_error_code();
		}
		return isset( $this->error_data[ $code ] ) ? $this->error_data[ $code ] : null;
	}
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

// Hooks.
function add_filter( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
	WP_Stub::$filters[ $hook ][ $priority ][] = array( $callback, $accepted_args );
	return true;
}
function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
	return add_filter( $hook, $callback, $priority, $accepted_args );
}
function has_filter( $hook, $callback = false ) {
	if ( empty( WP_Stub::$filters[ $hook ] ) ) {
		return false;
	}
	if ( false === $callback ) {
		return true;
	}
	foreach ( WP_Stub::$filters[ $hook ] as $priority => $callbacks ) {
		foreach ( $callbacks as $entry ) {
			if ( $entry[0] === $callback ) {
				return $priority;
			}
		}
	}
	return false;
}
function hook_accepted_args( $hook, $callback ) {
	foreach ( WP_Stub::$filters[ $hook ] ?? array() as $callbacks ) {
		foreach ( $callbacks as $entry ) {
			if ( $entry[0] === $callback ) {
				return $entry[1];
			}
		}
	}
	return null;
}
function apply_filters( $hook, $value, ...$args ) {
	if ( empty( WP_Stub::$filters[ $hook ] ) ) {
		return $value;
	}
	$hooks = WP_Stub::$filters[ $hook ];
	ksort( $hooks );
	foreach ( $hooks as $callbacks ) {
		foreach ( $callbacks as $entry ) {
			$all   = array_merge( array( $value ), $args );
			$value = call_user_func_array( $entry[0], array_slice( $all, 0, $entry[1] ) );
		}
	}
	return $value;
}
function do_action( $hook, ...$args ) {
	if ( empty( WP_Stub::$filters[ $hook ] ) ) {
		return;
	}
	$hooks = WP_Stub::$filters[ $hook ];
	ksort( $hooks );
	foreach ( $hooks as $callbacks ) {
		foreach ( $callbacks as $entry ) {
			call_user_func_array( $entry[0], array_slice( $args, 0, $entry[1] ) );
		}
	}
}
function register_activation_hook( $file, $callback ) {
	WP_Stub::$activation_hooks[] = array( $file, $callback );
}

// Options and transients.
function get_option( $name, $default = false ) {
	return array_key_exists( $name, WP_Stub::$options ) ? WP_Stub::$options[ $name ] : $default;
}
function add_option( $name, $value = '', $deprecated = '', $autoload = null ) {
	if ( array_key_exists( $name, WP_Stub::$options ) ) {
		return false;
	}
	WP_Stub::$options[ $name ] = $value;
	return true;
}
function update_option( $name, $value, $autoload = null ) {
	WP_Stub::$options[ $name ] = $value;
	return true;
}
function delete_option( $name ) {
	unset( WP_Stub::$options[ $name ] );
	return true;
}
function get_transient( $name ) {
	if ( ! isset( WP_Stub::$transients[ $name ] ) ) {
		return false;
	}
	$entry = WP_Stub::$transients[ $name ];
	if ( $entry['ttl'] && WP_Stub::$now >= $entry['set_at'] + $entry['ttl'] ) {
		unset( WP_Stub::$transients[ $name ] );
		return false;
	}
	return $entry['value'];
}
function set_transient( $name, $value, $ttl = 0 ) {
	WP_Stub::$transients[ $name ] = array(
		'value'  => $value,
		'ttl'    => (int) $ttl,
		'set_at' => WP_Stub::$now,
	);
	return true;
}

// HTTP.
function wp_remote_get( $url, $args = array() ) {
	WP_Stub::$http_log[] = array( 'url' => $url, 'args' => $args );
	if ( ! WP_Stub::$http_queue ) {
		throw new RuntimeException( 'Unexpected HTTP request to ' . $url );
	}
	return array_shift( WP_Stub::$http_queue );
}
function wp_remote_retrieve_response_code( $response ) {
	return is_array( $response ) && isset( $response['response']['code'] ) ? $response['response']['code'] : '';
}
function wp_remote_retrieve_body( $response ) {
	return is_array( $response ) && isset( $response['body'] ) ? $response['body'] : '';
}

// i18n and escaping.
function __( $text, $domain = 'default' ) {
	return $text;
}
function esc_html__( $text, $domain = 'default' ) {
	return esc_html( $text );
}
function esc_html_e( $text, $domain = 'default' ) {
	echo esc_html( $text );
}
function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8', false );
}
function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8', false );
}
function esc_textarea( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}
function esc_url( $url ) {
	$url = (string) $url;
	if ( preg_match( '/^\s*javascript:/i', $url ) ) {
		return '';
	}
	return str_replace( array( '"', "'", '<', '>' ), array( '%22', '%27', '%3C', '%3E' ), $url );
}
function wp_kses_post( $html ) {
	return preg_replace( '#<script\b[^>]*>.*?</script>#is', '', (string) $html );
}
function wp_strip_all_tags( $text ) {
	$text = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $text );
	return trim( strip_tags( $text ) );
}
function sanitize_text_field( $text ) {
	$text = (string) $text;
	if ( strpos( $text, '<' ) !== false ) {
		$text = wp_strip_all_tags( $text );
	}
	$text = preg_replace( '/[\r\n\t ]+/', ' ', $text );
	$text = preg_replace( '/%[a-f0-9]{2}/i', '', $text );
	return trim( $text );
}
function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}
function absint( $value ) {
	return abs( (int) $value );
}
function wp_unslash( $value ) {
	return is_array( $value ) ? array_map( 'wp_unslash', $value ) : stripslashes( (string) $value );
}
function number_format_i18n( $number, $decimals = 0 ) {
	return number_format( (float) $number, $decimals );
}
function wp_date( $format, $timestamp = null ) {
	return gmdate( $format, null === $timestamp ? WP_Stub::$now : $timestamp );
}

// Users and requests.
function is_user_logged_in() {
	return WP_Stub::$logged_in;
}
function current_user_can( $cap ) {
	return WP_Stub::$logged_in && in_array( $cap, WP_Stub::$caps, true );
}
function wp_is_serving_rest_request() {
	return WP_Stub::$rest;
}
function is_admin() {
	return true;
}
function is_multisite() {
	return WP_Stub::$multisite;
}
function get_sites( $args = array() ) {
	return WP_Stub::$sites;
}
function switch_to_blog( $id ) {
	WP_Stub::$switched[] = $id;
}
function restore_current_blog() {
	return true;
}

// Nonces. A valid nonce is "nonce-<action>".
function wp_create_nonce( $action = -1 ) {
	return 'nonce-' . $action;
}
function wp_verify_nonce( $nonce, $action = -1 ) {
	return 'nonce-' . $action === $nonce ? 1 : false;
}
function check_ajax_referer( $action = -1, $query_arg = false, $stop = true ) {
	$nonce  = $query_arg && isset( $_REQUEST[ $query_arg ] ) ? $_REQUEST[ $query_arg ] : '';
	$result = wp_verify_nonce( $nonce, $action );
	if ( $stop && false === $result ) {
		wp_die( -1, 403 );
	}
	return $result;
}
function check_admin_referer( $action = -1, $query_arg = '_wpnonce' ) {
	$nonce  = isset( $_REQUEST[ $query_arg ] ) ? $_REQUEST[ $query_arg ] : '';
	$result = wp_verify_nonce( $nonce, $action );
	if ( ! $result ) {
		wp_die( 'The link you followed has expired.', 403 );
	}
	return $result;
}
function wp_nonce_field( $action = -1, $name = '_wpnonce' ) {
	echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( wp_create_nonce( $action ) ) . '">';
}

// Responses.
function wp_die( $message = '', $title = '', $args = array() ) {
	$status = 500;
	if ( is_int( $title ) ) {
		$status = $title;
	} elseif ( is_array( $args ) && isset( $args['response'] ) ) {
		$status = $args['response'];
	}
	throw new WPDieException( $message, $status );
}
function wp_send_json_success( $data = null, $status = null ) {
	throw new JsonResponseException( true, $data, $status );
}
function wp_send_json_error( $data = null, $status = null ) {
	throw new JsonResponseException( false, $data, $status );
}
function wp_safe_redirect( $location, $status = 302 ) {
	throw new RedirectException( $location );
}

// URLs and admin UI.
function admin_url( $path = '' ) {
	return 'https://example.test/wp-admin/' . ltrim( $path, '/' );
}
function plugins_url( $path = '', $plugin = '' ) {
	return 'https://example.test/wp-content/plugins/tempmailcheck/' . ltrim( $path, '/' );
}
function plugin_basename( $file ) {
	return 'tempmailcheck/' . basename( $file );
}
function add_query_arg( $key, $value, $url ) {
	return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . rawurlencode( $key ) . '=' . rawurlencode( $value );
}
function add_options_page( $page_title, $menu_title, $capability, $slug, $callback ) {
	WP_Stub::$options['__menu'][] = compact( 'page_title', 'menu_title', 'capability', 'slug', 'callback' );
	return 'settings_page_' . $slug;
}
function register_setting( $group, $name, $args = array() ) {
	WP_Stub::$registered_settings[ $name ] = array( 'group' => $group ) + $args;
}
function settings_fields( $group ) {
	echo '<input type="hidden" name="option_page" value="' . esc_attr( $group ) . '">';
	echo '<input type="hidden" name="action" value="update">';
	wp_nonce_field( $group . '-options' );
}
function submit_button( $text = null, $type = 'primary', $name = 'submit', $wrap = true ) {
	echo '<input type="submit" name="' . esc_attr( $name ) . '" class="button button-' . esc_attr( $type ) . '" value="' . esc_attr( $text ? $text : 'Save Changes' ) . '">';
}
function checked( $checked, $current = true, $display = true ) {
	$result = (string) $checked === (string) $current ? " checked='checked'" : '';
	if ( $display ) {
		echo $result;
	}
	return $result;
}
function disabled( $disabled, $current = true, $display = true ) {
	$result = (string) $disabled === (string) $current ? " disabled='disabled'" : '';
	if ( $display ) {
		echo $result;
	}
	return $result;
}
function add_settings_error( $setting, $code, $message, $type = 'error' ) {
	WP_Stub::$settings_errors[] = compact( 'setting', 'code', 'message', 'type' );
}
function get_current_screen() {
	return WP_Stub::$screen;
}
function wp_enqueue_style( $handle, $src = '', $deps = array(), $ver = false ) {
	WP_Stub::$enqueued[ $handle ] = $src;
}
function wp_enqueue_script( $handle, $src = '', $deps = array(), $ver = false, $in_footer = false ) {
	WP_Stub::$enqueued[ $handle . '.js' ] = $src;
}
function wp_localize_script( $handle, $name, $data ) {
	WP_Stub::$localized[ $name ] = $data;
	return true;
}
function wp_add_privacy_policy_content( $plugin_name, $policy_text ) {
	WP_Stub::$privacy_content[ $plugin_name ] = $policy_text;
}

/** Minimal $wpdb that records queries. */
class WPDB_Stub {
	public $options = 'wp_options';
	public $queries = array();
	public function esc_like( $text ) {
		return addcslashes( $text, '_%\\' );
	}
	public function prepare( $query, ...$args ) {
		foreach ( $args as $arg ) {
			$query = preg_replace( '/%s/', "'" . addslashes( $arg ) . "'", $query, 1 );
		}
		return $query;
	}
	public function query( $query ) {
		$this->queries[] = $query;
		return 0;
	}
}
