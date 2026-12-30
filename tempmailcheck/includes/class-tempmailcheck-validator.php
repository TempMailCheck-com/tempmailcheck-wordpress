<?php
/**
 * Decides whether an email address is accepted.
 *
 * @package TempMailCheck
 */

defined( 'ABSPATH' ) || exit;

/**
 * Applies the settings to an API answer and returns a verdict for a form.
 */
class TempMailCheck_Validator {

	/**
	 * Checks an address submitted through one of the integrations.
	 *
	 * Fails open: without a key, for allowlisted domains, for admins, or when the API
	 * cannot answer, the address is accepted.
	 *
	 * @param string $email   Email address as submitted.
	 * @param string $context Integration ID, e.g. 'wp_registration'.
	 * @return true|WP_Error True to accept the address; a WP_Error with a plain-text message to refuse it.
	 */
	public static function validate( $email, $context ) {
		$email = is_string( $email ) ? trim( $email ) : '';
		if ( '' === $email ) {
			return true;
		}

		$settings = TempMailCheck_Settings::get();
		if ( empty( $settings['integrations'][ $context ] ) ) {
			return true;
		}

		$api_key = TempMailCheck_Settings::api_key();
		if ( '' === $api_key ) {
			return true;
		}

		if ( self::skip_current_user() ) {
			return true;
		}

		if ( self::is_allowlisted( $email, $settings['allowlist'] ) ) {
			return true;
		}

		$api    = new TempMailCheck_API( $api_key );
		$result = $api->check_email( $email );
		if ( is_wp_error( $result ) ) {
			TempMailCheck_Stats::record_skip( $result );
			return true;
		}

		$block = self::should_block( $result, $settings );

		/**
		 * Filters whether an address is refused.
		 *
		 * @since 1.0.0
		 *
		 * @param bool   $block   Whether to refuse the address.
		 * @param array  $result  Normalized API answer.
		 * @param string $email   The address.
		 * @param string $context Integration ID.
		 */
		$block = (bool) apply_filters( 'tempmailcheck_should_block', $block, $result, $email, $context );
		if ( ! $block ) {
			return true;
		}

		TempMailCheck_Stats::record_block( $context );

		return new WP_Error(
			'tempmailcheck_blocked',
			self::message( $result, $settings ),
			array( 'verdict' => $result['verdict'] )
		);
	}

	/**
	 * Whether the settings say to refuse an address with this API answer.
	 *
	 * Each problem is matched by its verdict and by its field or flag, so an address with two
	 * problems (say, disposable and no mail server) is refused if either one is switched on.
	 *
	 * @param array $result   Normalized API answer.
	 * @param array $settings Settings.
	 * @return bool
	 */
	public static function should_block( array $result, array $settings ) {
		$verdict = isset( $result['verdict'] ) ? $result['verdict'] : '';
		$flags   = isset( $result['flags'] ) && is_array( $result['flags'] ) ? $result['flags'] : array();

		if ( 'invalid' === $verdict || false === self::field( $result, 'valid_syntax' ) || in_array( 'invalid_syntax', $flags, true ) ) {
			return ! empty( $settings['block_invalid'] );
		}

		$disposable = 'disposable' === $verdict || true === self::field( $result, 'disposable' ) || in_array( 'disposable_domain', $flags, true );
		if ( $disposable && ! empty( $settings['block_disposable'] ) ) {
			return true;
		}

		$undeliverable = 'undeliverable' === $verdict || false === self::field( $result, 'has_mx' ) || in_array( 'no_mx_records', $flags, true );
		if ( $undeliverable && ! empty( $settings['block_undeliverable'] ) ) {
			return true;
		}

		// Privacy relays reach a real person's inbox. Only their own setting decides.
		if ( true === self::field( $result, 'privacy_relay' ) || in_array( 'privacy_relay', $flags, true ) ) {
			return ! empty( $settings['block_relay'] );
		}

		$random = true === self::field( $result, 'random_address' ) || in_array( 'random_address', $flags, true );
		if ( $random && ( ! empty( $settings['block_random'] ) || ! empty( $settings['block_risky'] ) ) ) {
			return true;
		}

		if ( 'risky' === $verdict && ! empty( $settings['block_risky'] ) ) {
			return true;
		}

		// Legit, or a verdict this version does not know: accept.
		return false;
	}

	/**
	 * The message shown when an address is refused, as plain text.
	 *
	 * @param array $result   Normalized API answer.
	 * @param array $settings Settings.
	 * @return string
	 */
	public static function message( array $result, array $settings ) {
		$template = isset( $settings['message'] ) && '' !== $settings['message'] ? $settings['message'] : TempMailCheck_Settings::default_message();
		$reason   = isset( $result['reason'] ) && '' !== $result['reason'] ? $result['reason'] : self::fallback_reason( $result );

		$message = str_replace( '{reason}', $reason, $template );
		$message = trim( preg_replace( '/\s+/', ' ', $message ) );

		/**
		 * Filters the message shown when an address is refused. Plain text; it is escaped where it is shown.
		 *
		 * @since 1.0.0
		 *
		 * @param string $message Message.
		 * @param array  $result  Normalized API answer.
		 */
		return (string) apply_filters( 'tempmailcheck_block_message', $message, $result );
	}

	/**
	 * A reason to show when the API answer has none.
	 *
	 * @param array $result Normalized API answer.
	 * @return string
	 */
	private static function fallback_reason( array $result ) {
		$verdict = isset( $result['verdict'] ) ? $result['verdict'] : '';
		if ( true === self::field( $result, 'privacy_relay' ) ) {
			return __( 'Email forwarding (privacy relay) addresses are not accepted.', 'tempmailcheck' );
		}
		switch ( $verdict ) {
			case 'invalid':
				return __( 'This is not a valid email address.', 'tempmailcheck' );
			case 'disposable':
				return __( 'Disposable (temporary) email addresses are not accepted.', 'tempmailcheck' );
			case 'undeliverable':
				return __( 'This email domain cannot receive email.', 'tempmailcheck' );
		}
		return __( 'This email address is not accepted.', 'tempmailcheck' );
	}

	/**
	 * Whether the address's domain, or a parent domain, is on the allowlist.
	 *
	 * @param string   $email     Email address.
	 * @param string[] $allowlist Lowercase domains.
	 * @return bool
	 */
	public static function is_allowlisted( $email, array $allowlist ) {
		$at = strrpos( (string) $email, '@' );
		if ( false === $at || ! $allowlist ) {
			return false;
		}

		$domain = strtolower( trim( substr( $email, $at + 1 ), " \t\n\r\0\x0B." ) );
		foreach ( $allowlist as $allowed ) {
			if ( $domain === $allowed || substr( $domain, -strlen( '.' . $allowed ) ) === '.' . $allowed ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Admins and other users who can manage users are never checked, so they can always
	 * create and edit accounts.
	 *
	 * @return bool
	 */
	public static function skip_current_user() {
		$skip = is_user_logged_in()
			&& ( current_user_can( 'create_users' ) || current_user_can( 'edit_users' ) || current_user_can( 'promote_users' ) );

		/**
		 * Filters whether the current user's submissions skip the check.
		 *
		 * @since 1.0.0
		 *
		 * @param bool $skip True for users who can create, edit or promote users.
		 */
		return (bool) apply_filters( 'tempmailcheck_skip_current_user', $skip );
	}

	/**
	 * Whether the current request is a REST API request (output is JSON, not HTML).
	 *
	 * @return bool
	 */
	public static function is_rest_request() {
		if ( function_exists( 'wp_is_serving_rest_request' ) ) {
			return wp_is_serving_rest_request();
		}
		return defined( 'REST_REQUEST' ) && REST_REQUEST;
	}

	/**
	 * Reads a field from the answer, or null if it is not there.
	 *
	 * @param array  $result Normalized API answer.
	 * @param string $name   Field name.
	 * @return mixed
	 */
	private static function field( array $result, $name ) {
		return array_key_exists( $name, $result ) ? $result[ $name ] : null;
	}
}
