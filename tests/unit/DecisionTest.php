<?php
/**
 * Block/allow decisions for each setting and API answer, the message, and the allowlist.
 *
 * @package TempMailCheck\Tests
 */

// phpcs:ignoreFile

use PHPUnit\Framework\Attributes\DataProvider;

class DecisionTest extends TempMailCheck_TestCase {

	/** Normalized answer with the given overrides. */
	private static function answer( array $data ) {
		return TempMailCheck_API::normalize( $data );
	}

	private static function settings( array $overrides = array() ) {
		return array_merge( TempMailCheck_Settings::defaults(), $overrides );
	}

	public static function decisions() {
		$off = array(
			'block_disposable'    => false,
			'block_undeliverable' => false,
			'block_invalid'       => false,
			'block_relay'         => false,
			'block_random'        => false,
			'block_risky'         => false,
		);

		$legit         = array( 'verdict' => 'legit', 'is_legit' => true, 'has_mx' => true, 'flags' => array( 'free_provider' ) );
		$disposable    = array( 'verdict' => 'disposable', 'is_legit' => false, 'disposable' => true, 'has_mx' => true, 'flags' => array( 'disposable_domain' ) );
		$disposable_mx = array( 'verdict' => 'disposable', 'is_legit' => false, 'disposable' => true, 'has_mx' => true, 'flags' => array( 'disposable_domain', 'disposable_mail_server' ) );
		$undeliverable = array( 'verdict' => 'undeliverable', 'is_legit' => false, 'has_mx' => false, 'flags' => array( 'no_mx_records' ) );
		$disp_no_mx    = array( 'verdict' => 'disposable', 'is_legit' => false, 'disposable' => true, 'has_mx' => false, 'flags' => array( 'disposable_domain', 'no_mx_records' ) );
		$invalid       = array( 'verdict' => 'invalid', 'is_legit' => false, 'valid_syntax' => false, 'flags' => array( 'invalid_syntax' ) );
		$relay         = array( 'verdict' => 'risky', 'is_legit' => true, 'has_mx' => true, 'privacy_relay' => true, 'relay_service' => 'Apple Hide My Email', 'flags' => array( 'privacy_relay' ) );
		$relay_flag    = array( 'verdict' => 'risky', 'is_legit' => true, 'has_mx' => true, 'flags' => array( 'privacy_relay' ) );
		$random        = array( 'verdict' => 'risky', 'is_legit' => true, 'has_mx' => true, 'random_address' => true, 'flags' => array( 'random_address' ) );
		$role          = array( 'verdict' => 'risky', 'is_legit' => true, 'has_mx' => true, 'flags' => array( 'role_account' ) );
		$unconfirmed   = array( 'verdict' => 'legit', 'is_legit' => true, 'has_mx' => true, 'flags' => array( 'mx_unconfirmed' ) );
		$unknown       = array( 'verdict' => 'something_new', 'is_legit' => false );

		return array(
			'legit, defaults'                                  => array( $legit, array(), false ),
			'legit, everything on'                             => array( $legit, array( 'block_relay' => true, 'block_random' => true, 'block_risky' => true ), false ),
			'mx unconfirmed is not undeliverable'              => array( $unconfirmed, array(), false ),
			'disposable, defaults'                             => array( $disposable, array(), true ),
			'disposable via mail server, defaults'             => array( $disposable_mx, array(), true ),
			'disposable, setting off'                          => array( $disposable, array( 'block_disposable' => false ), false ),
			'undeliverable, defaults'                          => array( $undeliverable, array(), true ),
			'undeliverable, setting off'                       => array( $undeliverable, array( 'block_undeliverable' => false ), false ),
			'disposable + no MX, only undeliverable on'        => array( $disp_no_mx, array( 'block_disposable' => false ), true ),
			'disposable + no MX, both off'                     => array( $disp_no_mx, $off, false ),
			'invalid, defaults'                                => array( $invalid, array(), true ),
			'invalid, setting off'                             => array( $invalid, array( 'block_invalid' => false ), false ),
			'relay, defaults (allowed)'                        => array( $relay, array(), false ),
			'relay, relay setting on'                          => array( $relay, array( 'block_relay' => true ), true ),
			'relay flag only, relay setting on'                => array( $relay_flag, array( 'block_relay' => true ), true ),
			'relay, risky on but relay off (still allowed)'    => array( $relay, array( 'block_risky' => true, 'block_random' => true ), false ),
			'random, defaults'                                 => array( $random, array(), false ),
			'random, random on'                                => array( $random, array( 'block_random' => true ), true ),
			'random, risky on'                                 => array( $random, array( 'block_risky' => true ), true ),
			'role account, random on only'                     => array( $role, array( 'block_random' => true ), false ),
			'role account, risky on'                           => array( $role, array( 'block_risky' => true ), true ),
			'role account, defaults'                           => array( $role, array(), false ),
			'unknown verdict is accepted'                      => array( $unknown, array(), false ),
			'everything off, disposable accepted'              => array( $disposable, $off, false ),
		);
	}

	#[DataProvider( 'decisions' )]
	public function test_should_block( array $data, array $settings, bool $expected ) {
		$this->assertSame( $expected, TempMailCheck_Validator::should_block( self::answer( $data ), self::settings( $settings ) ) );
	}

	public function test_message_replaces_reason_in_default() {
		$result = self::answer( array( 'verdict' => 'disposable', 'reason' => 'mailinator.com is a disposable (temporary) email provider.' ) );
		$this->assertSame(
			'mailinator.com is a disposable (temporary) email provider. Please use a different email address.',
			TempMailCheck_Validator::message( $result, self::settings() )
		);
	}

	public function test_message_uses_custom_template() {
		$result = self::answer( array( 'verdict' => 'disposable', 'reason' => 'Temp inbox.' ) );
		$this->assertSame( 'Sorry: Temp inbox. Try again.', TempMailCheck_Validator::message( $result, self::settings( array( 'message' => 'Sorry: {reason} Try again.' ) ) ) );
		$this->assertSame( 'No temp mail please.', TempMailCheck_Validator::message( $result, self::settings( array( 'message' => 'No temp mail please.' ) ) ) );
	}

	public function test_message_falls_back_when_api_gives_no_reason() {
		$this->assertStringContainsString( 'not a valid email address', TempMailCheck_Validator::message( self::answer( array( 'verdict' => 'invalid' ) ), self::settings() ) );
		$this->assertStringContainsString( 'Disposable', TempMailCheck_Validator::message( self::answer( array( 'verdict' => 'disposable' ) ), self::settings() ) );
		$this->assertStringContainsString( 'cannot receive email', TempMailCheck_Validator::message( self::answer( array( 'verdict' => 'undeliverable' ) ), self::settings() ) );
		$this->assertStringContainsString( 'privacy relay', TempMailCheck_Validator::message( self::answer( array( 'verdict' => 'risky', 'privacy_relay' => true ) ), self::settings() ) );
	}

	public function test_message_filter() {
		add_filter( 'tempmailcheck_block_message', function ( $message ) {
			return 'Filtered: ' . $message;
		} );
		$this->assertStringStartsWith( 'Filtered: ', TempMailCheck_Validator::message( self::answer( array( 'verdict' => 'disposable', 'reason' => 'x' ) ), self::settings() ) );
	}

	public function test_reason_html_is_stripped_when_normalized() {
		$result = self::answer( array( 'verdict' => 'disposable', 'reason' => '<b>bad</b> <script>alert(1)</script>domain' ) );
		$this->assertSame( 'bad domain', $result['reason'] );
	}

	public static function allowlist_cases() {
		return array(
			'exact'                 => array( 'jane@example.com', array( 'example.com' ), true ),
			'subdomain'             => array( 'jane@mail.example.com', array( 'example.com' ), true ),
			'uppercase address'     => array( 'Jane@EXAMPLE.com', array( 'example.com' ), true ),
			'suffix is not a match' => array( 'jane@notexample.com', array( 'example.com' ), false ),
			'other domain'          => array( 'jane@mailinator.com', array( 'example.com' ), false ),
			'empty list'            => array( 'jane@example.com', array(), false ),
			'no @'                  => array( 'example.com', array( 'example.com' ), false ),
		);
	}

	#[DataProvider( 'allowlist_cases' )]
	public function test_is_allowlisted( string $email, array $allowlist, bool $expected ) {
		$this->assertSame( $expected, TempMailCheck_Validator::is_allowlisted( $email, $allowlist ) );
	}
}
