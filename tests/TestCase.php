<?php
/**
 * Base test case.
 *
 * @package TempMailCheck\Tests
 */

// phpcs:ignoreFile

/**
 * Resets the stubs before every test and offers helpers.
 */
abstract class TempMailCheck_TestCase extends PHPUnit\Framework\TestCase {

	const KEY = 'a1b2c3d4e5f6a7b8c9d0a1b2c3d4e5f6a7b8c9d0a1b2c3d4';

	protected function setUp(): void {
		parent::setUp();
		WP_Stub::reset();
	}

	/** Loads the WooCommerce, CF7 and WPForms stand-ins (they then count as active). */
	protected function load_plugin_stubs() {
		require_once __DIR__ . '/stubs/plugins.php';
		WPForms_Stub::$process       = new WPForms_Process_Stub();
		WPCF7_Submission::$instance = null;
	}

	/** Saves settings over the defaults, with an API key unless one is given. */
	protected function set_settings( array $overrides = array() ) {
		$settings = array_replace_recursive(
			TempMailCheck_Settings::defaults(),
			array( 'api_key' => self::KEY ),
			$overrides
		);
		WP_Stub::$options[ TempMailCheck_Settings::OPTION ] = $settings;
		return $settings;
	}

	/** Turns every integration on. */
	protected function enable_all_integrations( array $overrides = array() ) {
		return $this->set_settings(
			array_replace_recursive(
				array( 'integrations' => array_fill_keys( TempMailCheck_Settings::integration_ids(), true ) ),
				$overrides
			)
		);
	}

	/** An API answer for a disposable address. */
	protected static function disposable_answer( $domain = 'mailinator.com' ) {
		return array(
			'status'       => 200,
			'email'        => 'jane@' . $domain,
			'domain'       => $domain,
			'is_legit'     => false,
			'verdict'      => 'disposable',
			'reason'       => $domain . ' is a disposable (temporary) email provider.',
			'valid_syntax' => true,
			'disposable'   => true,
			'has_mx'       => true,
			'flags'        => array( 'disposable_domain' ),
		);
	}

	/** An API answer for a legit address. */
	protected static function legit_answer( $domain = 'gmail.com' ) {
		return array(
			'status'       => 200,
			'is_legit'     => true,
			'verdict'      => 'legit',
			'reason'       => $domain . ' accepts email and is not a disposable provider.',
			'valid_syntax' => true,
			'disposable'   => false,
			'has_mx'       => true,
			'flags'        => array( 'free_provider' ),
		);
	}

	/** Number of HTTP requests made. */
	protected function http_count() {
		return count( WP_Stub::$http_log );
	}

	/** Runs a callable and returns what it echoed. */
	protected function capture( callable $callback ) {
		ob_start();
		try {
			$callback();
		} finally {
			$output = ob_get_clean();
		}
		return $output;
	}
}
