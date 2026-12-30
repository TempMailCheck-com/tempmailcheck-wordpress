<?php
/**
 * Plugin settings: defaults, reading and sanitizing.
 *
 * @package TempMailCheck
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads and sanitizes the plugin's settings, stored as one array option.
 */
class TempMailCheck_Settings {

	/**
	 * Option name for the settings array.
	 */
	const OPTION = 'tempmailcheck_settings';

	/**
	 * Settings group used by the Settings API (settings_fields()).
	 */
	const GROUP = 'tempmailcheck';

	/**
	 * Longest custom error message we keep, in characters.
	 */
	const MESSAGE_MAX_LENGTH = 300;

	/**
	 * Most domains we keep on the allowlist.
	 */
	const ALLOWLIST_MAX = 500;

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'api_key'             => '',
			'block_disposable'    => true,
			'block_undeliverable' => true,
			'block_invalid'       => true,
			'block_relay'         => false,
			'block_random'        => false,
			'block_risky'         => false,
			'integrations'        => array(
				'wp_registration'  => true,
				'woo_registration' => true,
				'woo_checkout'     => false,
				'comments'         => false,
				'cf7'              => false,
				'wpforms'          => false,
			),
			'message'             => '',
			'allowlist'           => array(),
		);
	}

	/**
	 * Names of the boolean "what to block" settings.
	 *
	 * @return string[]
	 */
	public static function block_keys() {
		return array( 'block_disposable', 'block_undeliverable', 'block_invalid', 'block_relay', 'block_random', 'block_risky' );
	}

	/**
	 * Integration IDs, in display order.
	 *
	 * @return string[]
	 */
	public static function integration_ids() {
		return array_keys( self::defaults()['integrations'] );
	}

	/**
	 * Current settings merged over the defaults.
	 *
	 * @return array
	 */
	public static function get() {
		$defaults = self::defaults();
		$saved    = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		$settings = array_merge( $defaults, array_intersect_key( $saved, $defaults ) );

		$integrations             = isset( $saved['integrations'] ) && is_array( $saved['integrations'] ) ? $saved['integrations'] : array();
		$settings['integrations'] = array();
		foreach ( $defaults['integrations'] as $id => $default ) {
			$settings['integrations'][ $id ] = isset( $integrations[ $id ] ) ? (bool) $integrations[ $id ] : $default;
		}

		foreach ( self::block_keys() as $key ) {
			$settings[ $key ] = (bool) $settings[ $key ];
		}
		$settings['api_key']   = is_string( $settings['api_key'] ) ? $settings['api_key'] : '';
		$settings['message']   = is_string( $settings['message'] ) ? $settings['message'] : '';
		$settings['allowlist'] = is_array( $settings['allowlist'] ) ? array_values( array_filter( $settings['allowlist'], 'is_string' ) ) : array();

		return $settings;
	}

	/**
	 * Whether the key comes from the TEMPMAILCHECK_API_KEY constant in wp-config.php.
	 *
	 * @return bool
	 */
	public static function key_from_constant() {
		return defined( 'TEMPMAILCHECK_API_KEY' ) && is_string( TEMPMAILCHECK_API_KEY ) && '' !== trim( TEMPMAILCHECK_API_KEY );
	}

	/**
	 * The API key to use: the wp-config.php constant if set, otherwise the saved option.
	 *
	 * @return string
	 */
	public static function api_key() {
		if ( self::key_from_constant() ) {
			return trim( TEMPMAILCHECK_API_KEY );
		}
		return self::get()['api_key'];
	}

	/**
	 * Whether a string has the shape of a TempMailCheck API key.
	 *
	 * @param string $key Candidate key.
	 * @return bool
	 */
	public static function is_valid_key_format( $key ) {
		return is_string( $key ) && 1 === preg_match( '/^[A-Za-z0-9]{32,64}$/', $key );
	}

	/**
	 * The default error message, translated. {reason} is replaced by the API's explanation.
	 *
	 * @return string
	 */
	public static function default_message() {
		/* translators: Shown when an email address is refused. Keep {reason} as is: it is replaced by the reason, e.g. "mailinator.com is a disposable (temporary) email provider." */
		return __( '{reason} Please use a different email address.', 'tempmailcheck' );
	}

	/**
	 * Whether the plugin or feature behind an integration is active on this site.
	 *
	 * @param string $id Integration ID.
	 * @return bool
	 */
	public static function is_available( $id ) {
		switch ( $id ) {
			case 'wp_registration':
			case 'comments':
				return true;
			case 'woo_registration':
			case 'woo_checkout':
				return class_exists( 'WooCommerce' );
			case 'cf7':
				return defined( 'WPCF7_VERSION' );
			case 'wpforms':
				return function_exists( 'wpforms' );
		}
		return false;
	}

	/**
	 * Labels and descriptions of the integrations, for the settings page.
	 *
	 * @return array[] Keyed by integration ID; each has 'label' and 'description'.
	 */
	public static function integrations() {
		return array(
			'wp_registration'  => array(
				'label'       => __( 'WordPress registration form', 'tempmailcheck' ),
				'description' => __( 'The wp-login.php registration form, and new user signups on multisite networks.', 'tempmailcheck' ),
				'plugin'      => '',
			),
			'woo_registration' => array(
				'label'       => __( 'WooCommerce account registration', 'tempmailcheck' ),
				'description' => __( 'The Register form on the My Account page, and accounts created during checkout.', 'tempmailcheck' ),
				'plugin'      => 'WooCommerce',
			),
			'woo_checkout'     => array(
				'label'       => __( 'WooCommerce checkout', 'tempmailcheck' ),
				'description' => __( 'The billing email on the classic checkout and on the Checkout block (WooCommerce 9.9 or later), including guest orders.', 'tempmailcheck' ),
				'plugin'      => 'WooCommerce',
			),
			'comments'         => array(
				'label'       => __( 'Comment form', 'tempmailcheck' ),
				'description' => __( 'Comments and product reviews from visitors who are not logged in.', 'tempmailcheck' ),
				'plugin'      => '',
			),
			'cf7'              => array(
				'label'       => __( 'Contact Form 7', 'tempmailcheck' ),
				'description' => __( 'Every email field in every form.', 'tempmailcheck' ),
				'plugin'      => 'Contact Form 7',
			),
			'wpforms'          => array(
				'label'       => __( 'WPForms', 'tempmailcheck' ),
				'description' => __( 'Every Email field in every form.', 'tempmailcheck' ),
				'plugin'      => 'WPForms',
			),
		);
	}

	/**
	 * Sanitize callback for register_setting().
	 *
	 * Must be idempotent: WordPress runs it twice when the option does not exist yet.
	 *
	 * @param mixed $input Submitted value (already unslashed by options.php).
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$old   = self::get();
		$clean = self::defaults();

		$clean['api_key'] = self::sanitize_api_key( $input, $old['api_key'] );

		foreach ( self::block_keys() as $key ) {
			$clean[ $key ] = ! empty( $input[ $key ] );
		}

		$submitted = isset( $input['integrations'] ) && is_array( $input['integrations'] ) ? $input['integrations'] : array();
		foreach ( self::integration_ids() as $id ) {
			// A disabled checkbox is not submitted: keep the saved value for plugins that are inactive right now.
			$clean['integrations'][ $id ] = self::is_available( $id ) ? ! empty( $submitted[ $id ] ) : $old['integrations'][ $id ];
		}

		$clean['message']   = self::sanitize_message( isset( $input['message'] ) ? $input['message'] : '' );
		$clean['allowlist'] = self::sanitize_allowlist( isset( $input['allowlist'] ) ? $input['allowlist'] : array() );

		return $clean;
	}

	/**
	 * Works out the API key to store.
	 *
	 * A blank field keeps the saved key, so the key never has to be printed back into the page.
	 *
	 * @param array  $input   Submitted settings.
	 * @param string $current Saved key.
	 * @return string
	 */
	private static function sanitize_api_key( array $input, $current ) {
		if ( ! empty( $input['api_key_remove'] ) ) {
			return '';
		}

		// Checked as typed, before any clean-up: stripping characters could turn junk into a key-shaped string.
		$key = isset( $input['api_key'] ) && is_string( $input['api_key'] ) ? trim( $input['api_key'] ) : '';
		if ( '' === $key ) {
			return $current;
		}

		// The format check only lets letters and digits through, so a key that passes is safe to store.
		if ( ! self::is_valid_key_format( $key ) ) {
			add_settings_error(
				self::OPTION,
				'tempmailcheck_invalid_key',
				__( 'That does not look like a TempMailCheck API key (32 to 64 letters and digits). The previous key was kept.', 'tempmailcheck' )
			);
			return $current;
		}

		return $key;
	}

	/**
	 * Sanitizes the custom error message: plain text, one line, limited length.
	 *
	 * An empty value, or the default text, is stored as '' so the translated default is used.
	 *
	 * @param mixed $message Submitted message.
	 * @return string
	 */
	public static function sanitize_message( $message ) {
		if ( ! is_string( $message ) ) {
			return '';
		}

		$message = sanitize_text_field( $message );
		if ( function_exists( 'mb_substr' ) ) {
			$message = mb_substr( $message, 0, self::MESSAGE_MAX_LENGTH );
		} else {
			$message = substr( $message, 0, self::MESSAGE_MAX_LENGTH );
		}
		$message = trim( $message );

		return self::default_message() === $message ? '' : $message;
	}

	/**
	 * Turns the allowlist textarea (or a saved array) into a list of lowercase domains.
	 *
	 * Accepts one domain per line or separated by commas or spaces. "@example.com", "*.example.com"
	 * and full addresses are reduced to the domain. Invalid entries are dropped with a notice.
	 *
	 * @param string|array $value Submitted allowlist.
	 * @return string[]
	 */
	public static function sanitize_allowlist( $value ) {
		if ( is_array( $value ) ) {
			$value = implode( "\n", array_filter( $value, 'is_string' ) );
		}
		if ( ! is_string( $value ) ) {
			return array();
		}

		$domains = array();
		$invalid = array();
		foreach ( preg_split( '/[\s,;]+/', strtolower( $value ), -1, PREG_SPLIT_NO_EMPTY ) as $entry ) {
			$domain = self::normalize_domain( $entry );
			if ( '' === $domain ) {
				$invalid[] = sanitize_text_field( $entry );
				continue;
			}
			$domains[ $domain ] = true;
		}

		if ( $invalid ) {
			add_settings_error(
				self::OPTION,
				'tempmailcheck_invalid_domains',
				sprintf(
					/* translators: %s: comma-separated list of the entries that were dropped. */
					__( 'These allowlist entries are not valid domains and were removed: %s', 'tempmailcheck' ),
					implode( ', ', array_slice( $invalid, 0, 20 ) )
				)
			);
		}

		return array_slice( array_keys( $domains ), 0, self::ALLOWLIST_MAX );
	}

	/**
	 * Reduces an allowlist entry to a bare lowercase domain, or '' if it is not a valid domain.
	 *
	 * @param string $entry One entry.
	 * @return string
	 */
	public static function normalize_domain( $entry ) {
		$entry = strtolower( trim( (string) $entry ) );
		$at    = strrpos( $entry, '@' );
		if ( false !== $at ) {
			$entry = substr( $entry, $at + 1 );
		}
		if ( 0 === strpos( $entry, '*.' ) ) {
			$entry = substr( $entry, 2 );
		}
		$entry = trim( $entry, '.' );

		if ( '' !== $entry && preg_match( '/[^\x20-\x7e]/', $entry ) && function_exists( 'idn_to_ascii' ) ) {
			$ascii = idn_to_ascii( $entry, 0, INTL_IDNA_VARIANT_UTS46 );
			$entry = is_string( $ascii ) ? $ascii : '';
		}

		$label = '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?';
		if ( strlen( $entry ) > 253 || ! preg_match( '/^(?:' . $label . '\.)+[a-z0-9-]{2,63}$/', $entry ) ) {
			return '';
		}

		return $entry;
	}

	/**
	 * Activation: store the defaults so the first save updates an existing option.
	 *
	 * @return void
	 */
	public static function activate() {
		if ( false === get_option( self::OPTION ) ) {
			add_option( self::OPTION, self::defaults() );
		}
	}
}
