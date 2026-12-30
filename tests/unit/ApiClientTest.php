<?php
/**
 * HTTP request, caching and error handling of the API client.
 *
 * @package TempMailCheck\Tests
 */

// phpcs:ignoreFile

use PHPUnit\Framework\Attributes\DataProvider;

class ApiClientTest extends TempMailCheck_TestCase {

	public function test_request_uses_header_timeout_and_encoded_email() {
		WP_Stub::queue_response( 200, self::legit_answer() );

		( new TempMailCheck_API( self::KEY ) )->check_email( ' Jane+News@Gmail.com ' );

		$this->assertSame( 1, $this->http_count() );
		$request = WP_Stub::$http_log[0];
		$this->assertSame( 'https://api.tempmailcheck.com/v1/check?email=jane%2Bnews%40gmail.com', $request['url'] );
		$this->assertSame( 3, $request['args']['timeout'] );
		$this->assertSame( self::KEY, $request['args']['headers']['X-API-Key'] );
		$this->assertSame( 0, $request['args']['redirection'] );
		$this->assertSame( 'TempMailCheck-WordPress/' . TEMPMAILCHECK_VERSION, $request['args']['user-agent'] );
		$this->assertStringNotContainsString( self::KEY, $request['url'], 'The key goes in a header, not the URL.' );
	}

	public function test_answer_is_normalized_and_cached_for_ten_minutes() {
		WP_Stub::queue_response( 200, self::disposable_answer() );
		$api = new TempMailCheck_API( self::KEY );

		$first = $api->check_email( 'jane@mailinator.com' );
		$this->assertSame( 'disposable', $first['verdict'] );
		$this->assertFalse( $first['is_legit'] );
		$this->assertSame( array( 'disposable_domain' ), $first['flags'] );

		$key = TempMailCheck_API::cache_key( 'jane@mailinator.com' );
		$this->assertSame( 600, WP_Stub::$transients[ $key ]['ttl'] );
		$this->assertStringStartsWith( 'tempmailcheck_r_', $key );
		$this->assertStringNotContainsString( 'mailinator', $key, 'The transient name does not contain the address.' );

		// Same address, any case: served from the cache.
		$this->assertSame( $first, $api->check_email( 'JANE@mailinator.com' ) );
		$this->assertSame( 1, $this->http_count() );

		// After 10 minutes the cache has expired.
		WP_Stub::$now += 601;
		WP_Stub::queue_response( 200, self::disposable_answer() );
		$api->check_email( 'jane@mailinator.com' );
		$this->assertSame( 2, $this->http_count() );
	}

	public function test_cache_is_per_address() {
		WP_Stub::queue_response( 200, self::legit_answer() );
		WP_Stub::queue_response( 200, self::disposable_answer() );
		$api = new TempMailCheck_API( self::KEY );

		$this->assertSame( 'legit', $api->check_email( 'a@gmail.com' )['verdict'] );
		$this->assertSame( 'disposable', $api->check_email( 'b@mailinator.com' )['verdict'] );
		$this->assertSame( 2, $this->http_count() );
	}

	public function test_422_is_an_invalid_verdict_and_cached() {
		WP_Stub::queue_response(
			422,
			array(
				'status'       => 422,
				'error'        => 'Invalid email format.',
				'valid_syntax' => false,
				'is_legit'     => false,
				'verdict'      => 'invalid',
				'reason'       => 'Not a valid email address format.',
				'flags'        => array( 'invalid_syntax' ),
			)
		);
		$result = ( new TempMailCheck_API( self::KEY ) )->check_email( 'jane@@example' );

		$this->assertSame( 'invalid', $result['verdict'] );
		$this->assertSame( 'Not a valid email address format.', $result['reason'] );
		$this->assertArrayHasKey( TempMailCheck_API::cache_key( 'jane@@example' ), WP_Stub::$transients );
	}

	public function test_422_without_verdict_is_still_invalid() {
		// The API answers "Email address too long." with a bare 422.
		WP_Stub::queue_response( 422, array( 'status' => 422, 'error' => 'Email address too long.' ) );
		$result = ( new TempMailCheck_API( self::KEY ) )->check_email( str_repeat( 'a', 250 ) . '@example.com' );

		$this->assertSame( 'invalid', $result['verdict'] );
		$this->assertFalse( $result['is_legit'] );
	}

	public static function failures() {
		return array(
			'timeout'       => array( new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 3001 milliseconds' ), 'tempmailcheck_unreachable' ),
			'network error' => array( new WP_Error( 'http_request_failed', 'cURL error 6: Could not resolve host' ), 'tempmailcheck_unreachable' ),
			'401 bad key'   => array( 401, 'tempmailcheck_http_401' ),
			'402 limit'     => array( 402, 'tempmailcheck_http_402' ),
			'429 rate'      => array( 429, 'tempmailcheck_http_429' ),
			'500'           => array( 500, 'tempmailcheck_http_500' ),
			'502'           => array( 502, 'tempmailcheck_http_502' ),
			'503'           => array( 503, 'tempmailcheck_http_503' ),
			'400'           => array( 400, 'tempmailcheck_http_400' ),
		);
	}

	#[DataProvider( 'failures' )]
	public function test_failures_return_error_and_are_not_cached( $failure, string $code ) {
		WP_Stub::queue_response( $failure, array( 'status' => is_int( $failure ) ? $failure : 0, 'error' => 'Nope' ) );
		$api    = new TempMailCheck_API( self::KEY );
		$result = $api->check_email( 'jane@example.com' );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( $code, $result->get_error_code() );
		$this->assertNotSame( '', $result->get_error_message() );
		$this->assertSame( array(), WP_Stub::$transients, 'Failures are not cached.' );

		// The next attempt asks the API again.
		WP_Stub::queue_response( 200, self::legit_answer() );
		$this->assertSame( 'legit', $api->check_email( 'jane@example.com' )['verdict'] );
		$this->assertSame( 2, $this->http_count() );
	}

	public function test_error_messages_explain_the_status() {
		$this->assertStringContainsString( 'rejected the API key', TempMailCheck_API::http_error( 401 )->get_error_message() );
		$this->assertStringContainsString( 'limit', TempMailCheck_API::http_error( 402 )->get_error_message() );
		$this->assertStringContainsString( 'Too many requests', TempMailCheck_API::http_error( 429 )->get_error_message() );
		$this->assertStringContainsString( 'server error (HTTP 503)', TempMailCheck_API::http_error( 503 )->get_error_message() );
		$this->assertSame( array( 'status' => 402 ), TempMailCheck_API::http_error( 402 )->get_error_data() );
	}

	public function test_malformed_200_fails_open() {
		WP_Stub::queue_response( 200, '<html>Bad gateway page</html>' );
		$result = ( new TempMailCheck_API( self::KEY ) )->check_email( 'jane@example.com' );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( array(), WP_Stub::$transients );
	}

	public function test_no_key_or_empty_email_makes_no_request() {
		$this->assertSame( 'tempmailcheck_no_key', ( new TempMailCheck_API( '' ) )->check_email( 'jane@example.com' )->get_error_code() );
		$this->assertSame( 'tempmailcheck_empty_email', ( new TempMailCheck_API( self::KEY ) )->check_email( '  ' )->get_error_code() );
		$this->assertSame( 0, $this->http_count() );
	}

	public function test_normalize_keeps_relay_and_random_fields() {
		$result = TempMailCheck_API::normalize(
			array(
				'verdict'        => 'RISKY',
				'is_legit'       => true,
				'privacy_relay'  => true,
				'relay_service'  => 'Firefox Relay',
				'random_address' => false,
				'flags'          => array( 'privacy_relay', 42, 'Free_Provider' ),
				'did_you_mean'   => 'jane@gmail.com',
			)
		);

		$this->assertSame( 'risky', $result['verdict'] );
		$this->assertTrue( $result['privacy_relay'] );
		$this->assertSame( 'Firefox Relay', $result['relay_service'] );
		$this->assertFalse( $result['random_address'] );
		$this->assertSame( array( 'privacy_relay', 'free_provider' ), $result['flags'] );
		$this->assertSame( 'jane@gmail.com', $result['did_you_mean'] );
		$this->assertSame( 'unknown', TempMailCheck_API::normalize( array( 'verdict' => 'catch_all' ) )['verdict'] );
	}

	public function test_account_success() {
		WP_Stub::queue_response(
			200,
			array(
				'status'            => 200,
				'plan'              => 'free',
				'requests_today'    => 50,
				'requests_month'    => 350,
				'daily_limit'       => 100,
				'monthly_limit'     => 1000,
				'credits_remaining' => 50,
			)
		);
		$account = ( new TempMailCheck_API( self::KEY ) )->get_account();

		$this->assertSame( 'https://api.tempmailcheck.com/v1/account', WP_Stub::$http_log[0]['url'] );
		$this->assertSame( self::KEY, WP_Stub::$http_log[0]['args']['headers']['X-API-Key'] );
		$this->assertSame( 3, WP_Stub::$http_log[0]['args']['timeout'] );
		$this->assertSame( 'free', $account['plan'] );
		$this->assertSame( 50, $account['credits_remaining'] );
	}

	public function test_account_errors() {
		WP_Stub::queue_response( 401, array( 'status' => 401, 'error' => 'Invalid API key.' ) );
		$this->assertSame( 'tempmailcheck_http_401', ( new TempMailCheck_API( self::KEY ) )->get_account()->get_error_code() );

		WP_Stub::queue_response( new WP_Error( 'http_request_failed', 'timed out' ) );
		$error = ( new TempMailCheck_API( self::KEY ) )->get_account();
		$this->assertSame( 'tempmailcheck_unreachable', $error->get_error_code() );
		$this->assertStringContainsString( 'timed out', $error->get_error_message() );
	}
}
