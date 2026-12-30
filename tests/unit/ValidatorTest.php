<?php
/**
 * TempMailCheck_Validator::validate(): when the API is called, fail-open, admin skip, allowlist, counters.
 *
 * @package TempMailCheck\Tests
 */

// phpcs:ignoreFile

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

class ValidatorTest extends TempMailCheck_TestCase {

	public function test_disposable_is_refused_and_counted() {
		$this->set_settings();
		WP_Stub::queue_response( 200, self::disposable_answer() );

		$result = TempMailCheck_Validator::validate( 'jane@mailinator.com', 'wp_registration' );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'tempmailcheck_blocked', $result->get_error_code() );
		$this->assertSame( 'mailinator.com is a disposable (temporary) email provider. Please use a different email address.', $result->get_error_message() );
		$this->assertSame( array( 'verdict' => 'disposable' ), $result->get_error_data() );

		$stats = TempMailCheck_Stats::get();
		$this->assertSame( 1, $stats['blocked'] );
		$this->assertSame( array( 'wp_registration' => 1 ), $stats['contexts'] );
		$this->assertGreaterThan( 0, $stats['since'] );
	}

	public function test_legit_is_accepted_and_not_counted() {
		$this->set_settings();
		WP_Stub::queue_response( 200, self::legit_answer() );

		$this->assertTrue( TempMailCheck_Validator::validate( 'jane@gmail.com', 'wp_registration' ) );
		$this->assertSame( 0, TempMailCheck_Stats::get()['blocked'] );
	}

	public function test_relay_is_accepted_by_default_and_refused_when_enabled() {
		$relay = array( 'status' => 200, 'is_legit' => true, 'verdict' => 'risky', 'reason' => 'privaterelay.appleid.com is a privacy relay (Apple Hide My Email).', 'privacy_relay' => true, 'relay_service' => 'Apple Hide My Email', 'has_mx' => true, 'flags' => array( 'privacy_relay' ) );

		$this->set_settings();
		WP_Stub::queue_response( 200, $relay );
		$this->assertTrue( TempMailCheck_Validator::validate( 'x1@privaterelay.appleid.com', 'wp_registration' ) );

		$this->set_settings( array( 'block_relay' => true ) );
		WP_Stub::queue_response( 200, $relay );
		$this->assertInstanceOf( WP_Error::class, TempMailCheck_Validator::validate( 'x2@privaterelay.appleid.com', 'wp_registration' ) );
	}

	public static function outages() {
		return array(
			'timeout' => array( new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' ), 'Could not reach TempMailCheck' ),
			'network' => array( new WP_Error( 'http_request_failed', 'cURL error 7: Failed to connect' ), 'Could not reach TempMailCheck' ),
			'401'     => array( 401, 'HTTP 401' ),
			'402'     => array( 402, 'HTTP 402' ),
			'429'     => array( 429, 'HTTP 429' ),
			'500'     => array( 500, 'HTTP 500' ),
			'503'     => array( 503, 'HTTP 503' ),
		);
	}

	#[DataProvider( 'outages' )]
	public function test_fails_open_and_records_the_problem( $failure, string $message_part ) {
		$this->enable_all_integrations( array( 'block_relay' => true, 'block_risky' => true ) );
		WP_Stub::queue_response( $failure, array( 'status' => is_int( $failure ) ? $failure : 0, 'error' => 'x' ) );

		$this->assertTrue( TempMailCheck_Validator::validate( 'jane@mailinator.com', 'woo_checkout' ) );

		$stats = TempMailCheck_Stats::get();
		$this->assertSame( 0, $stats['blocked'] );
		$this->assertSame( 1, $stats['skipped'] );
		$this->assertStringContainsString( $message_part, $stats['last_error']['message'] );
		$this->assertGreaterThan( 0, $stats['last_error']['time'] );
		$this->assertSame( 1, $this->http_count() );
	}

	public function test_no_api_key_accepts_without_request() {
		$this->set_settings( array( 'api_key' => '' ) );
		$this->assertTrue( TempMailCheck_Validator::validate( 'jane@mailinator.com', 'wp_registration' ) );
		$this->assertSame( 0, $this->http_count() );
	}

	public function test_disabled_integration_accepts_without_request() {
		$this->set_settings( array( 'integrations' => array( 'comments' => false ) ) );
		$this->assertTrue( TempMailCheck_Validator::validate( 'jane@mailinator.com', 'comments' ) );
		$this->assertTrue( TempMailCheck_Validator::validate( 'jane@mailinator.com', 'no_such_integration' ) );
		$this->assertSame( 0, $this->http_count() );
	}

	public function test_empty_or_non_string_email_accepts_without_request() {
		$this->set_settings();
		$this->assertTrue( TempMailCheck_Validator::validate( '', 'wp_registration' ) );
		$this->assertTrue( TempMailCheck_Validator::validate( array( 'jane@mailinator.com' ), 'wp_registration' ) );
		$this->assertSame( 0, $this->http_count() );
	}

	public static function admin_caps() {
		return array(
			'create_users'  => array( array( 'create_users' ) ),
			'edit_users'    => array( array( 'edit_users' ) ),
			'promote_users' => array( array( 'promote_users' ) ),
			'administrator' => array( array( 'manage_options', 'create_users', 'edit_users', 'promote_users' ) ),
		);
	}

	#[DataProvider( 'admin_caps' )]
	public function test_admins_are_never_checked( array $caps ) {
		$this->set_settings();
		WP_Stub::login( $caps );

		$this->assertTrue( TempMailCheck_Validator::validate( 'jane@mailinator.com', 'wp_registration' ) );
		$this->assertSame( 0, $this->http_count() );
	}

	public function test_logged_in_customer_is_checked() {
		$this->set_settings();
		WP_Stub::login( array( 'read' ) );
		WP_Stub::queue_response( 200, self::disposable_answer() );

		$this->assertInstanceOf( WP_Error::class, TempMailCheck_Validator::validate( 'jane@mailinator.com', 'woo_registration' ) );
	}

	public function test_skip_filter() {
		$this->set_settings();
		add_filter( 'tempmailcheck_skip_current_user', '__return_true_stub' );
		$this->assertTrue( TempMailCheck_Validator::validate( 'jane@mailinator.com', 'wp_registration' ) );
		$this->assertSame( 0, $this->http_count() );
	}

	public function test_allowlisted_domain_accepts_without_request() {
		$this->set_settings( array( 'allowlist' => array( 'mailinator.com' ) ) );
		$this->assertTrue( TempMailCheck_Validator::validate( 'jane@mailinator.com', 'wp_registration' ) );
		$this->assertTrue( TempMailCheck_Validator::validate( 'jane@team.mailinator.com', 'wp_registration' ) );
		$this->assertSame( 0, $this->http_count() );
	}

	public function test_should_block_filter_can_override() {
		$this->set_settings();
		WP_Stub::queue_response( 200, self::disposable_answer() );
		add_filter(
			'tempmailcheck_should_block',
			function ( $block, $result, $email, $context ) {
				return 'cf7' === $context ? false : $block;
			},
			10,
			4
		);

		$this->assertTrue( TempMailCheck_Validator::validate( 'jane@mailinator.com', 'cf7' ) );
		$this->assertSame( 0, TempMailCheck_Stats::get()['blocked'] );
	}

	public function test_repeat_submissions_use_one_request() {
		$this->set_settings();
		WP_Stub::queue_response( 200, self::disposable_answer() );

		TempMailCheck_Validator::validate( 'jane@mailinator.com', 'wp_registration' );
		TempMailCheck_Validator::validate( 'jane@mailinator.com', 'wp_registration' );

		$this->assertSame( 1, $this->http_count() );
		$this->assertSame( 2, TempMailCheck_Stats::get()['blocked'] );
	}

	public function test_settings_change_applies_to_cached_answer() {
		$this->set_settings();
		WP_Stub::queue_response( 200, self::disposable_answer() );
		$this->assertInstanceOf( WP_Error::class, TempMailCheck_Validator::validate( 'jane@mailinator.com', 'wp_registration' ) );

		$this->set_settings( array( 'block_disposable' => false ) );
		$this->assertTrue( TempMailCheck_Validator::validate( 'jane@mailinator.com', 'wp_registration' ) );
		$this->assertSame( 1, $this->http_count() );
	}

	public function test_stats_reset() {
		$this->set_settings();
		TempMailCheck_Stats::record_block( 'cf7' );
		TempMailCheck_Stats::record_skip( new WP_Error( 'x', 'down' ) );
		TempMailCheck_Stats::reset();

		$this->assertSame( array( 'blocked' => 0, 'contexts' => array(), 'skipped' => 0, 'since' => 0, 'last_error' => null ), TempMailCheck_Stats::get() );
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_key_from_wp_config_constant_wins() {
		define( 'TEMPMAILCHECK_API_KEY', 'ffffffffffffffffffffffffffffffffffffffffffffffff' );
		$this->set_settings( array( 'api_key' => '' ) );
		WP_Stub::queue_response( 200, self::disposable_answer() );

		$this->assertTrue( TempMailCheck_Settings::key_from_constant() );
		$this->assertInstanceOf( WP_Error::class, TempMailCheck_Validator::validate( 'jane@mailinator.com', 'wp_registration' ) );
		$this->assertSame( TEMPMAILCHECK_API_KEY, WP_Stub::$http_log[0]['args']['headers']['X-API-Key'] );
	}
}

function __return_true_stub() {
	return true;
}
