<?php
/**
 * Settings defaults and sanitization.
 *
 * @package TempMailCheck\Tests
 */

// phpcs:ignoreFile

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

class SettingsTest extends TempMailCheck_TestCase {

	const NEW_KEY = 'B1B2B3B4B5B6B7B8B9B0B1B2B3B4B5B6';

	public function test_defaults() {
		$settings = TempMailCheck_Settings::get();

		$this->assertSame( '', $settings['api_key'] );
		$this->assertTrue( $settings['block_disposable'] );
		$this->assertTrue( $settings['block_undeliverable'] );
		$this->assertTrue( $settings['block_invalid'] );
		$this->assertFalse( $settings['block_relay'], 'Relays are real people: off by default.' );
		$this->assertFalse( $settings['block_random'] );
		$this->assertFalse( $settings['block_risky'] );
		$this->assertSame( '', $settings['message'] );
		$this->assertSame( array(), $settings['allowlist'] );
	}

	public function test_get_survives_a_corrupted_option() {
		WP_Stub::$options[ TempMailCheck_Settings::OPTION ] = 'garbage';
		$this->assertSame( TempMailCheck_Settings::defaults(), TempMailCheck_Settings::get() );

		WP_Stub::$options[ TempMailCheck_Settings::OPTION ] = array( 'block_relay' => '1', 'integrations' => 'x', 'allowlist' => array( 'a.com', 5 ), 'unknown' => 1 );
		$settings = TempMailCheck_Settings::get();
		$this->assertTrue( $settings['block_relay'] );
		$this->assertSame( TempMailCheck_Settings::defaults()['integrations'], $settings['integrations'] );
		$this->assertSame( array( 'a.com' ), $settings['allowlist'] );
		$this->assertArrayNotHasKey( 'unknown', $settings );
	}

	public function test_activate_stores_defaults_once() {
		TempMailCheck_Settings::activate();
		$this->assertSame( TempMailCheck_Settings::defaults(), WP_Stub::$options[ TempMailCheck_Settings::OPTION ] );

		$this->set_settings( array( 'block_relay' => true ) );
		TempMailCheck_Settings::activate();
		$this->assertTrue( WP_Stub::$options[ TempMailCheck_Settings::OPTION ]['block_relay'] );
	}

	// API key.

	public function test_new_valid_key_is_saved_and_trimmed() {
		$this->set_settings();
		$clean = TempMailCheck_Settings::sanitize( array( 'api_key' => '  ' . self::NEW_KEY . "\n" ) );
		$this->assertSame( self::NEW_KEY, $clean['api_key'] );
	}

	public function test_blank_key_keeps_the_saved_one() {
		$this->set_settings();
		$this->assertSame( self::KEY, TempMailCheck_Settings::sanitize( array( 'api_key' => '' ) )['api_key'] );
		$this->assertSame( self::KEY, TempMailCheck_Settings::sanitize( array() )['api_key'] );
	}

	public function test_malformed_key_keeps_the_saved_one_with_a_notice() {
		$this->set_settings();
		foreach ( array( 'short', 'has spaces in it but is long enough 1234567890', '<script>alert(1)</script>aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', str_repeat( 'a', 65 ) ) as $bad ) {
			$this->assertSame( self::KEY, TempMailCheck_Settings::sanitize( array( 'api_key' => $bad ) )['api_key'], $bad );
		}
		$this->assertSame( 'tempmailcheck_invalid_key', WP_Stub::$settings_errors[0]['code'] );
	}

	public function test_remove_key() {
		$this->set_settings();
		$this->assertSame( '', TempMailCheck_Settings::sanitize( array( 'api_key' => '', 'api_key_remove' => '1' ) )['api_key'] );
	}

	public function test_key_format() {
		$this->assertTrue( TempMailCheck_Settings::is_valid_key_format( str_repeat( 'a', 32 ) ) );
		$this->assertTrue( TempMailCheck_Settings::is_valid_key_format( self::KEY ) );
		$this->assertFalse( TempMailCheck_Settings::is_valid_key_format( str_repeat( 'a', 31 ) ) );
		$this->assertFalse( TempMailCheck_Settings::is_valid_key_format( str_repeat( 'a', 31 ) . '-' ) );
		$this->assertFalse( TempMailCheck_Settings::is_valid_key_format( null ) );
	}

	// Checkboxes.

	public function test_checkboxes_follow_the_submitted_form() {
		$this->set_settings();
		$this->load_plugin_stubs();

		$clean = TempMailCheck_Settings::sanitize(
			array(
				'block_disposable' => '1',
				'block_relay'      => '1',
				'block_random'     => '0',
				'integrations'     => array( 'comments' => '1', 'wpforms' => '1', 'bogus' => '1' ),
			)
		);

		$this->assertTrue( $clean['block_disposable'] );
		$this->assertFalse( $clean['block_undeliverable'], 'Unchecked boxes are not submitted.' );
		$this->assertFalse( $clean['block_invalid'] );
		$this->assertTrue( $clean['block_relay'] );
		$this->assertFalse( $clean['block_random'] );
		$this->assertFalse( $clean['block_risky'] );
		$this->assertSame(
			array( 'wp_registration' => false, 'woo_registration' => false, 'woo_checkout' => false, 'comments' => true, 'cf7' => false, 'wpforms' => true ),
			$clean['integrations']
		);
		$this->assertArrayNotHasKey( 'api_key_remove', $clean );
	}

	public function test_garbage_input_gives_safe_defaults() {
		$this->set_settings();
		$clean = TempMailCheck_Settings::sanitize( 'not an array' );
		$this->assertSame( self::KEY, $clean['api_key'] );
		$this->assertFalse( $clean['block_disposable'] );
		$this->assertSame( array(), $clean['allowlist'] );

		$clean = TempMailCheck_Settings::sanitize( array( 'integrations' => 'x', 'message' => array( 'x' ), 'allowlist' => 5, 'api_key' => array( 'x' ) ) );
		$this->assertSame( '', $clean['message'] );
		$this->assertSame( array(), $clean['allowlist'] );
		$this->assertSame( self::KEY, $clean['api_key'] );
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_inactive_plugins_keep_their_saved_setting() {
		// WooCommerce, Contact Form 7 and WPForms are not loaded in this process.
		$this->assertFalse( TempMailCheck_Settings::is_available( 'woo_checkout' ) );
		$this->assertFalse( TempMailCheck_Settings::is_available( 'cf7' ) );
		$this->assertFalse( TempMailCheck_Settings::is_available( 'wpforms' ) );
		$this->assertTrue( TempMailCheck_Settings::is_available( 'comments' ) );

		$this->set_settings( array( 'integrations' => array( 'woo_checkout' => true, 'cf7' => true, 'wpforms' => false ) ) );
		$clean = TempMailCheck_Settings::sanitize( array( 'integrations' => array( 'wpforms' => '1', 'comments' => '1' ) ) );

		$this->assertTrue( $clean['integrations']['woo_checkout'], 'Disabled checkbox was not submitted; keep the saved value.' );
		$this->assertTrue( $clean['integrations']['cf7'] );
		$this->assertFalse( $clean['integrations']['wpforms'], 'Cannot switch on an inactive plugin.' );
		$this->assertTrue( $clean['integrations']['comments'] );
		$this->assertFalse( $clean['integrations']['wp_registration'] );
	}

	// Message.

	public function test_message_is_plain_text_on_one_line() {
		$this->assertSame( 'No temp mail: {reason} please', TempMailCheck_Settings::sanitize_message( "<b>No</b> temp mail:\n{reason}\t please<script>x</script>" ) );
	}

	public function test_message_length_is_limited() {
		$this->assertSame( TempMailCheck_Settings::MESSAGE_MAX_LENGTH, mb_strlen( TempMailCheck_Settings::sanitize_message( str_repeat( 'é', 400 ) ) ) );
	}

	public function test_default_or_empty_message_is_stored_empty() {
		$this->assertSame( '', TempMailCheck_Settings::sanitize_message( TempMailCheck_Settings::default_message() ) );
		$this->assertSame( '', TempMailCheck_Settings::sanitize_message( '   ' ) );
		$this->assertSame( '', TempMailCheck_Settings::sanitize_message( null ) );
	}

	// Allowlist.

	public function test_allowlist_parsing() {
		$clean = TempMailCheck_Settings::sanitize_allowlist( "Example.com\n@company.co.uk, *.corp.example.org\r\nceo@partner.io  example.com\n\n" );
		$this->assertSame( array( 'example.com', 'company.co.uk', 'corp.example.org', 'partner.io' ), $clean );
		$this->assertSame( array(), WP_Stub::$settings_errors );
	}

	public function test_allowlist_drops_invalid_entries_with_notice() {
		$clean = TempMailCheck_Settings::sanitize_allowlist( "good.com\nlocalhost\n-bad-.com\nexa_mple.com\n<script>.com\nhttp://x.com/path" );
		$this->assertSame( array( 'good.com' ), $clean );
		$this->assertSame( 'tempmailcheck_invalid_domains', WP_Stub::$settings_errors[0]['code'] );
		$this->assertStringNotContainsString( '<script>', WP_Stub::$settings_errors[0]['message'] );
	}

	public function test_allowlist_accepts_saved_array_and_idn() {
		$this->assertSame( array( 'a.com', 'b.org' ), TempMailCheck_Settings::sanitize_allowlist( array( 'a.com', 'B.org', 7 ) ) );
		if ( function_exists( 'idn_to_ascii' ) ) {
			$this->assertSame( array( 'xn--mnchen-3ya.de' ), TempMailCheck_Settings::sanitize_allowlist( 'münchen.de' ) );
		}
	}

	public function test_allowlist_is_capped() {
		$many = array();
		for ( $i = 0; $i < 600; $i++ ) {
			$many[] = "d{$i}.com";
		}
		$this->assertCount( TempMailCheck_Settings::ALLOWLIST_MAX, TempMailCheck_Settings::sanitize_allowlist( implode( "\n", $many ) ) );
	}

	public function test_sanitize_is_idempotent() {
		// WordPress runs the sanitize callback twice when the option does not exist yet.
		$this->load_plugin_stubs();
		$input = array(
			'api_key'          => self::NEW_KEY,
			'block_disposable' => '1',
			'block_relay'      => '1',
			'integrations'     => array( 'wp_registration' => '1', 'cf7' => '1' ),
			'message'          => 'Nope: {reason}',
			'allowlist'        => "example.com\n@foo.org",
		);

		$once  = TempMailCheck_Settings::sanitize( $input );
		$twice = TempMailCheck_Settings::sanitize( $once );
		$this->assertSame( $once, $twice );

		// Same when the key is being removed.
		$this->set_settings();
		$removed = TempMailCheck_Settings::sanitize( array( 'api_key_remove' => '1' ) );
		unset( WP_Stub::$options[ TempMailCheck_Settings::OPTION ] );
		$this->assertSame( '', TempMailCheck_Settings::sanitize( $removed )['api_key'] );
	}

	public function test_integration_metadata_covers_every_integration() {
		$this->assertSame( TempMailCheck_Settings::integration_ids(), array_keys( TempMailCheck_Settings::integrations() ) );
	}
}
