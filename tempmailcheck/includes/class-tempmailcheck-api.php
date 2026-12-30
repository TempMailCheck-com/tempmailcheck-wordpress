<?php
/**
 * TempMailCheck API client.
 *
 * @package TempMailCheck
 */

defined( 'ABSPATH' ) || exit;

/**
 * Calls the TempMailCheck API with wp_remote_get() and caches answers.
 *
 * Any problem reaching the API comes back as a WP_Error, which callers treat as
 * "allow": an outage, a timeout or an exhausted quota must never block a real user.
 */
class TempMailCheck_API {

	/**
	 * API base URL.
	 */
	const BASE_URL = 'https://api.tempmailcheck.com/v1';

	/**
	 * Request timeout in seconds.
	 */
	const TIMEOUT = 3;

	/**
	 * How long an answer is cached, in seconds (10 minutes).
	 */
	const CACHE_TTL = 600;

	/**
	 * Transient name prefix for cached answers. uninstall.php deletes everything under it.
	 */
	const CACHE_PREFIX = 'tempmailcheck_r_';

	/**
	 * Verdicts the API returns.
	 */
	const VERDICTS = array( 'legit', 'risky', 'disposable', 'undeliverable', 'invalid' );

	/**
	 * API key.
	 *
	 * @var string
	 */
	private $api_key;

	/**
	 * Constructor.
	 *
	 * @param string $api_key TempMailCheck API key.
	 */
	public function __construct( $api_key ) {
		$this->api_key = trim( (string) $api_key );
	}

	/**
	 * Checks an email address.
	 *
	 * @param string $email Email address.
	 * @return array|WP_Error Normalized answer (see normalize()), or WP_Error when the API could not answer.
	 */
	public function check_email( $email ) {
		$email = strtolower( trim( (string) $email ) );
		if ( '' === $email ) {
			return new WP_Error( 'tempmailcheck_empty_email', __( 'No email address to check.', 'tempmailcheck' ) );
		}
		if ( '' === $this->api_key ) {
			return new WP_Error( 'tempmailcheck_no_key', __( 'No TempMailCheck API key is set.', 'tempmailcheck' ) );
		}

		$cache_key = self::cache_key( $email );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) && isset( $cached['verdict'] ) ) {
			return $cached;
		}

		$response = $this->get( '/check?email=' . rawurlencode( $email ) );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$data   = is_array( $data ) ? $data : array();

		if ( 200 === $status && isset( $data['verdict'] ) && is_string( $data['verdict'] ) ) {
			$result = self::normalize( $data );
		} elseif ( 422 === $status ) {
			// Invalid format. The answer usually carries the "invalid" verdict; make sure it does.
			$data['verdict']  = 'invalid';
			$data['is_legit'] = false;
			$result           = self::normalize( $data );
		} else {
			// 401 bad key, 402 limit reached, 429 rate limited, 5xx, or anything unexpected.
			return self::http_error( $status );
		}

		// Only real answers are cached, so a timeout is retried next time instead of being remembered.
		set_transient( $cache_key, $result, self::CACHE_TTL );

		return $result;
	}

	/**
	 * Fetches plan and usage for the key (GET /account). Does not use a check.
	 *
	 * @return array|WP_Error
	 */
	public function get_account() {
		if ( '' === $this->api_key ) {
			return new WP_Error( 'tempmailcheck_no_key', __( 'No TempMailCheck API key is set.', 'tempmailcheck' ) );
		}

		$response = $this->get( '/account' );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $status || ! is_array( $data ) ) {
			return self::http_error( $status );
		}

		return array(
			'plan'              => isset( $data['plan'] ) && is_string( $data['plan'] ) ? sanitize_key( $data['plan'] ) : '',
			'credits_remaining' => isset( $data['credits_remaining'] ) ? (int) $data['credits_remaining'] : null,
			'daily_limit'       => isset( $data['daily_limit'] ) ? (int) $data['daily_limit'] : null,
			'monthly_limit'     => isset( $data['monthly_limit'] ) ? (int) $data['monthly_limit'] : null,
			'requests_today'    => isset( $data['requests_today'] ) ? (int) $data['requests_today'] : null,
			'requests_month'    => isset( $data['requests_month'] ) ? (int) $data['requests_month'] : null,
		);
	}

	/**
	 * Sends a GET request to the API.
	 *
	 * @param string $path Path and query string, starting with '/'.
	 * @return array|WP_Error wp_remote_get() result.
	 */
	private function get( $path ) {
		$response = wp_remote_get(
			self::BASE_URL . $path,
			array(
				'timeout'     => self::TIMEOUT,
				'redirection' => 0,
				'user-agent'  => 'TempMailCheck-WordPress/' . TEMPMAILCHECK_VERSION,
				'headers'     => array(
					'X-API-Key' => $this->api_key,
					'Accept'    => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'tempmailcheck_unreachable',
				sprintf(
					/* translators: %s: error message from WordPress, e.g. "cURL error 28: Operation timed out". */
					__( 'Could not reach TempMailCheck: %s', 'tempmailcheck' ),
					$response->get_error_message()
				)
			);
		}

		return $response;
	}

	/**
	 * Turns an unusable HTTP status into a WP_Error with a message for the admin.
	 *
	 * @param int $status HTTP status code.
	 * @return WP_Error
	 */
	public static function http_error( $status ) {
		$status = (int) $status;
		switch ( true ) {
			case 401 === $status:
				$message = __( 'TempMailCheck rejected the API key (HTTP 401). Check the key in Settings > TempMailCheck.', 'tempmailcheck' );
				break;
			case 402 === $status:
				$message = __( 'The daily or monthly limit of your TempMailCheck plan is reached (HTTP 402).', 'tempmailcheck' );
				break;
			case 429 === $status:
				$message = __( 'Too many requests per second for your TempMailCheck plan (HTTP 429).', 'tempmailcheck' );
				break;
			case $status >= 500:
				/* translators: %d: HTTP status code. */
				$message = sprintf( __( 'TempMailCheck had a server error (HTTP %d).', 'tempmailcheck' ), $status );
				break;
			default:
				/* translators: %d: HTTP status code. */
				$message = sprintf( __( 'Unexpected answer from TempMailCheck (HTTP %d).', 'tempmailcheck' ), $status );
		}

		return new WP_Error( 'tempmailcheck_http_' . $status, $message, array( 'status' => $status ) );
	}

	/**
	 * Keeps the fields the plugin uses, with known types.
	 *
	 * @param array $data Decoded API answer.
	 * @return array
	 */
	public static function normalize( array $data ) {
		$verdict = isset( $data['verdict'] ) && is_string( $data['verdict'] ) ? strtolower( $data['verdict'] ) : '';

		$flags = array();
		if ( isset( $data['flags'] ) && is_array( $data['flags'] ) ) {
			foreach ( $data['flags'] as $flag ) {
				if ( is_string( $flag ) ) {
					$flags[] = sanitize_key( $flag );
				}
			}
		}

		$reason = isset( $data['reason'] ) && is_string( $data['reason'] ) ? trim( wp_strip_all_tags( $data['reason'] ) ) : '';
		if ( strlen( $reason ) > 500 ) {
			$reason = substr( $reason, 0, 500 );
		}

		return array(
			'verdict'        => in_array( $verdict, self::VERDICTS, true ) ? $verdict : 'unknown',
			'is_legit'       => isset( $data['is_legit'] ) ? (bool) $data['is_legit'] : null,
			'reason'         => $reason,
			'flags'          => $flags,
			'valid_syntax'   => isset( $data['valid_syntax'] ) ? (bool) $data['valid_syntax'] : null,
			'disposable'     => ! empty( $data['disposable'] ),
			'has_mx'         => isset( $data['has_mx'] ) ? (bool) $data['has_mx'] : null,
			'privacy_relay'  => ! empty( $data['privacy_relay'] ),
			'relay_service'  => isset( $data['relay_service'] ) && is_string( $data['relay_service'] ) ? sanitize_text_field( $data['relay_service'] ) : '',
			'random_address' => ! empty( $data['random_address'] ),
			'did_you_mean'   => isset( $data['did_you_mean'] ) && is_string( $data['did_you_mean'] ) ? sanitize_text_field( $data['did_you_mean'] ) : '',
		);
	}

	/**
	 * Transient name for an address. Hashed, so the address itself is not stored.
	 *
	 * @param string $email Lowercased email address.
	 * @return string
	 */
	public static function cache_key( $email ) {
		return self::CACHE_PREFIX . md5( $email );
	}
}
