<?php
/**
 * Settings page, AJAX connection test and counter reset: nonces, capabilities, escaping.
 *
 * @package TempMailCheck\Tests
 */

// phpcs:ignoreFile

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

class AdminTest extends TempMailCheck_TestCase {

	const ADMIN = array( 'manage_options', 'create_users', 'edit_users', 'promote_users' );

	private function ajax( array $post ) {
		$_POST    = $post;
		$_REQUEST = $post;
		try {
			TempMailCheck_Admin::ajax_test_connection();
		} catch ( JsonResponseException $response ) {
			return $response;
		}
		$this->fail( 'The handler did not send a JSON response.' );
	}

	private static function account_answer() {
		return array( 'status' => 200, 'plan' => 'pro', 'requests_today' => 10, 'requests_month' => 100, 'daily_limit' => 2500, 'monthly_limit' => 25000, 'rate_limit_per_second' => 5, 'credits_remaining' => 2490 );
	}

	// AJAX "Test connection".

	public function test_ajax_without_valid_nonce_dies_before_anything_else() {
		WP_Stub::login( self::ADMIN );
		foreach ( array( array(), array( 'nonce' => 'nonce-wrong_action' ) ) as $post ) {
			$_POST    = $post + array( 'action' => TempMailCheck_Admin::AJAX_ACTION, 'api_key' => self::KEY );
			$_REQUEST = $_POST;
			try {
				TempMailCheck_Admin::ajax_test_connection();
				$this->fail( 'Expected wp_die().' );
			} catch ( WPDieException $e ) {
				$this->assertSame( 403, $e->status );
				$this->assertSame( '-1', $e->getMessage() );
			}
		}
		$this->assertSame( 0, $this->http_count() );
	}

	public function test_ajax_requires_manage_options() {
		WP_Stub::login( array( 'edit_posts' ) );
		$response = $this->ajax( array( 'nonce' => wp_create_nonce( TempMailCheck_Admin::AJAX_ACTION ), 'api_key' => self::KEY ) );

		$this->assertFalse( $response->success );
		$this->assertSame( 403, $response->status );
		$this->assertSame( 0, $this->http_count() );
	}

	public function test_ajax_logged_out_is_refused() {
		$response = $this->ajax( array( 'nonce' => wp_create_nonce( TempMailCheck_Admin::AJAX_ACTION ) ) );
		$this->assertSame( 403, $response->status );
	}

	public function test_ajax_tests_the_typed_key() {
		$this->set_settings();
		WP_Stub::login( self::ADMIN );
		WP_Stub::queue_response( 200, self::account_answer() );

		$typed    = str_repeat( 'c', 48 );
		$response = $this->ajax( array( 'nonce' => wp_create_nonce( TempMailCheck_Admin::AJAX_ACTION ), 'api_key' => ' ' . $typed . ' ' ) );

		$this->assertTrue( $response->success );
		$this->assertSame( 'Connected. Plan: Pro. Checks left: 2,490.', $response->data['message'] );
		$this->assertSame( 'https://api.tempmailcheck.com/v1/account', WP_Stub::$http_log[0]['url'] );
		$this->assertSame( $typed, WP_Stub::$http_log[0]['args']['headers']['X-API-Key'] );
		$this->assertSame( self::KEY, TempMailCheck_Settings::get()['api_key'], 'Testing does not save the key.' );
	}

	public function test_ajax_falls_back_to_the_saved_key() {
		$this->set_settings();
		WP_Stub::login( self::ADMIN );
		WP_Stub::queue_response( 200, self::account_answer() );

		$response = $this->ajax( array( 'nonce' => wp_create_nonce( TempMailCheck_Admin::AJAX_ACTION ), 'api_key' => '' ) );

		$this->assertTrue( $response->success );
		$this->assertSame( self::KEY, WP_Stub::$http_log[0]['args']['headers']['X-API-Key'] );
		$this->assertStringNotContainsString( self::KEY, json_encode( $response->data ), 'The response never contains the key.' );
	}

	public function test_ajax_without_any_key() {
		$this->set_settings( array( 'api_key' => '' ) );
		WP_Stub::login( self::ADMIN );
		$response = $this->ajax( array( 'nonce' => wp_create_nonce( TempMailCheck_Admin::AJAX_ACTION ) ) );

		$this->assertFalse( $response->success );
		$this->assertSame( 400, $response->status );
		$this->assertSame( 0, $this->http_count() );
	}

	public function test_ajax_malformed_key_is_not_sent() {
		WP_Stub::login( self::ADMIN );
		$response = $this->ajax( array( 'nonce' => wp_create_nonce( TempMailCheck_Admin::AJAX_ACTION ), 'api_key' => 'abc<script>' ) );

		$this->assertFalse( $response->success );
		$this->assertSame( 400, $response->status );
		$this->assertSame( 0, $this->http_count() );
	}

	public function test_ajax_reports_api_errors() {
		$this->set_settings();
		WP_Stub::login( self::ADMIN );
		WP_Stub::queue_response( 401, array( 'status' => 401, 'error' => 'Invalid API key.' ) );

		$response = $this->ajax( array( 'nonce' => wp_create_nonce( TempMailCheck_Admin::AJAX_ACTION ) ) );
		$this->assertFalse( $response->success );
		$this->assertStringContainsString( 'rejected the API key', $response->data['message'] );

		WP_Stub::queue_response( new WP_Error( 'http_request_failed', 'cURL error 28: timed out' ) );
		$response = $this->ajax( array( 'nonce' => wp_create_nonce( TempMailCheck_Admin::AJAX_ACTION ) ) );
		$this->assertStringContainsString( 'Could not reach TempMailCheck', $response->data['message'] );
	}

	// Counter reset.

	public function test_reset_requires_manage_options() {
		TempMailCheck_Stats::record_block( 'cf7' );
		WP_Stub::login( array( 'edit_posts' ) );
		$_REQUEST = array( 'tempmailcheck_reset_nonce' => wp_create_nonce( TempMailCheck_Admin::RESET_ACTION ) );

		try {
			TempMailCheck_Admin::handle_reset_stats();
			$this->fail( 'Expected wp_die().' );
		} catch ( WPDieException $e ) {
			$this->assertSame( 403, $e->status );
		}
		$this->assertSame( 1, TempMailCheck_Stats::get()['blocked'] );
	}

	public function test_reset_requires_a_valid_nonce() {
		TempMailCheck_Stats::record_block( 'cf7' );
		WP_Stub::login( self::ADMIN );
		$_REQUEST = array( 'tempmailcheck_reset_nonce' => 'nonce-something_else', '_wpnonce' => 'nonce-tempmailcheck_reset_stats' );

		try {
			TempMailCheck_Admin::handle_reset_stats();
			$this->fail( 'Expected wp_die().' );
		} catch ( WPDieException $e ) {
			$this->assertSame( 403, $e->status );
		}
		$this->assertSame( 1, TempMailCheck_Stats::get()['blocked'] );
	}

	public function test_reset_clears_counters_and_redirects() {
		TempMailCheck_Stats::record_block( 'cf7' );
		WP_Stub::login( self::ADMIN );
		$_REQUEST = array( 'tempmailcheck_reset_nonce' => wp_create_nonce( TempMailCheck_Admin::RESET_ACTION ) );

		try {
			TempMailCheck_Admin::handle_reset_stats();
			$this->fail( 'Expected a redirect.' );
		} catch ( RedirectException $redirect ) {
			$this->assertSame( 'https://example.test/wp-admin/options-general.php?page=tempmailcheck&tempmailcheck-reset=1', $redirect->location );
		}
		$this->assertArrayNotHasKey( TempMailCheck_Stats::OPTION, WP_Stub::$options );
	}

	// Settings page.

	public function test_hooks_and_setting_registration() {
		TempMailCheck_Admin::init();
		$this->assertSame( 10, has_filter( 'wp_ajax_tempmailcheck_test_connection', array( 'TempMailCheck_Admin', 'ajax_test_connection' ) ) );
		$this->assertFalse( has_filter( 'wp_ajax_nopriv_tempmailcheck_test_connection' ), 'No logged-out AJAX endpoint.' );
		$this->assertSame( 10, has_filter( 'admin_post_tempmailcheck_reset_stats', array( 'TempMailCheck_Admin', 'handle_reset_stats' ) ) );
		$this->assertFalse( has_filter( 'admin_post_nopriv_tempmailcheck_reset_stats' ) );

		TempMailCheck_Admin::register_setting();
		$registered = WP_Stub::$registered_settings[ TempMailCheck_Settings::OPTION ];
		$this->assertSame( 'tempmailcheck', $registered['group'] );
		$this->assertSame( array( 'TempMailCheck_Settings', 'sanitize' ), $registered['sanitize_callback'] );
		$this->assertFalse( $registered['show_in_rest'] );

		TempMailCheck_Admin::add_menu();
		$this->assertSame( 'manage_options', WP_Stub::$options['__menu'][0]['capability'] );
		$this->assertSame( 'tempmailcheck', WP_Stub::$options['__menu'][0]['slug'] );
	}

	public function test_page_requires_manage_options() {
		$this->set_settings();
		WP_Stub::login( array( 'edit_posts' ) );
		$this->assertSame( '', $this->capture( array( 'TempMailCheck_Admin', 'render_page' ) ) );
	}

	public function test_page_never_prints_the_key_and_has_nonce() {
		$this->set_settings();
		WP_Stub::login( self::ADMIN );
		$html = $this->capture( array( 'TempMailCheck_Admin', 'render_page' ) );

		$this->assertStringNotContainsString( self::KEY, $html );
		$this->assertStringNotContainsString( substr( self::KEY, 0, 12 ), $html );
		$this->assertStringContainsString( '••••••••' . substr( self::KEY, -4 ), $html );
		$this->assertMatchesRegularExpression( '/<input type="password"[^>]*name="tempmailcheck_settings\[api_key\]"[^>]*value=""/', $html );
		$this->assertStringContainsString( 'name="option_page" value="tempmailcheck"', $html );
		$this->assertStringContainsString( 'name="_wpnonce" value="nonce-tempmailcheck-options"', $html );
		$this->assertStringContainsString( 'action="https://example.test/wp-admin/options.php"', $html );
		$this->assertStringContainsString( 'name="tempmailcheck_settings[api_key_remove]"', $html );
		$this->assertStringContainsString( 'https://tempmailcheck.com/privacy', $html );
		$this->assertStringContainsString( 'https://tempmailcheck.com/terms', $html );
	}

	public function test_page_escapes_saved_values() {
		$this->set_settings(
			array(
				'message'   => '"><script>alert(1)</script>',
				'allowlist' => array( '</textarea><script>alert(2)</script>' ),
			)
		);
		WP_Stub::login( self::ADMIN );
		$html = $this->capture( array( 'TempMailCheck_Admin', 'render_page' ) );

		$this->assertStringNotContainsString( '<script>alert', $html );
		$this->assertStringContainsString( 'value="&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;"', $html );
		$this->assertStringContainsString( '&lt;/textarea&gt;&lt;script&gt;alert(2)&lt;/script&gt;', $html );
	}

	public function test_page_shows_counters_and_reset_form_with_nonce() {
		$this->set_settings();
		WP_Stub::login( self::ADMIN );
		TempMailCheck_Stats::record_block( 'wp_registration' );
		TempMailCheck_Stats::record_block( 'woo_checkout' );
		TempMailCheck_Stats::record_block( 'woo_checkout' );
		TempMailCheck_Stats::record_skip( TempMailCheck_API::http_error( 402 ) );

		$html = $this->capture( array( 'TempMailCheck_Admin', 'render_page' ) );

		$this->assertStringContainsString( '<span class="tempmailcheck-count">3</span>', $html );
		$this->assertStringContainsString( 'WooCommerce checkout: 2', $html );
		$this->assertStringContainsString( 'Let through because TempMailCheck could not answer: 1', $html );
		$this->assertStringContainsString( 'HTTP 402', $html );
		$this->assertStringContainsString( 'name="action" value="tempmailcheck_reset_stats"', $html );
		$this->assertStringContainsString( 'name="tempmailcheck_reset_nonce" value="nonce-tempmailcheck_reset_stats"', $html );
		$this->assertSame( 1, substr_count( $html, 'name="_wpnonce"' ), 'Only the settings form uses _wpnonce.' );
	}

	public function test_active_integrations_are_enabled() {
		$this->load_plugin_stubs();
		$this->enable_all_integrations();
		WP_Stub::login( self::ADMIN );
		$html = $this->capture( array( 'TempMailCheck_Admin', 'render_page' ) );

		foreach ( TempMailCheck_Settings::integration_ids() as $id ) {
			$this->assertMatchesRegularExpression( '/id="tempmailcheck-integration-' . $id . '"[^>]*checked/', $html, $id );
			$this->assertDoesNotMatchRegularExpression( '/id="tempmailcheck-integration-' . $id . '"[^>]*disabled/', $html, $id );
		}
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_inactive_integrations_are_shown_disabled() {
		$this->enable_all_integrations();
		WP_Stub::login( self::ADMIN );
		WP_Stub::$options['users_can_register'] = '1';
		$html = $this->capture( array( 'TempMailCheck_Admin', 'render_page' ) );

		foreach ( array( 'woo_registration', 'woo_checkout', 'cf7', 'wpforms' ) as $id ) {
			$this->assertMatchesRegularExpression( '/id="tempmailcheck-integration-' . $id . '"[^>]*disabled=\'disabled\'/', $html, $id );
		}
		foreach ( array( 'wp_registration', 'comments' ) as $id ) {
			$this->assertDoesNotMatchRegularExpression( '/id="tempmailcheck-integration-' . $id . '"[^>]*disabled/', $html, $id );
		}
		$this->assertStringContainsString( 'Not available: WooCommerce is not active.', $html );
		$this->assertStringContainsString( 'Not available: Contact Form 7 is not active.', $html );
		$this->assertStringContainsString( 'Not available: WPForms is not active.', $html );
	}

	public function test_closed_registration_note() {
		$this->set_settings();
		WP_Stub::login( self::ADMIN );
		WP_Stub::$options['users_can_register'] = '0';
		$this->assertStringContainsString( 'Registration is currently closed', $this->capture( array( 'TempMailCheck_Admin', 'render_page' ) ) );
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_key_from_constant_disables_the_field() {
		define( 'TEMPMAILCHECK_API_KEY', 'dddddddddddddddddddddddddddddddddddd9999' );
		$this->set_settings( array( 'api_key' => '' ) );
		WP_Stub::login( self::ADMIN );
		$html = $this->capture( array( 'TempMailCheck_Admin', 'render_page' ) );

		$this->assertStringNotContainsString( 'dddddddddddd', $html );
		$this->assertStringContainsString( 'Set in wp-config.php (••••••••9999)', $html );
		$this->assertMatchesRegularExpression( '/id="tempmailcheck-api-key"[^>]*disabled=\'disabled\'/', $html );
		$this->assertStringNotContainsString( 'api_key_remove', $html );
	}

	public function test_assets_only_on_the_settings_page() {
		TempMailCheck_Admin::enqueue( 'index.php' );
		$this->assertSame( array(), WP_Stub::$enqueued );

		TempMailCheck_Admin::enqueue( 'settings_page_tempmailcheck' );
		$this->assertSame( 'https://example.test/wp-content/plugins/tempmailcheck/assets/admin.css', WP_Stub::$enqueued['tempmailcheck-admin'] );
		$this->assertSame( 'https://example.test/wp-content/plugins/tempmailcheck/assets/admin.js', WP_Stub::$enqueued['tempmailcheck-admin.js'] );
		$this->assertSame( 'nonce-tempmailcheck_test_connection', WP_Stub::$localized['tempmailcheckAdmin']['nonce'] );
		$this->assertSame( 'tempmailcheck_test_connection', WP_Stub::$localized['tempmailcheckAdmin']['action'] );
	}

	public function test_missing_key_notice_only_on_plugins_screen_for_admins() {
		WP_Stub::login( self::ADMIN );
		WP_Stub::$screen = (object) array( 'id' => 'dashboard' );
		$this->assertSame( '', $this->capture( array( 'TempMailCheck_Admin', 'missing_key_notice' ) ) );

		WP_Stub::$screen = (object) array( 'id' => 'plugins' );
		$this->assertStringContainsString( 'no API key yet', $this->capture( array( 'TempMailCheck_Admin', 'missing_key_notice' ) ) );

		$this->set_settings();
		$this->assertSame( '', $this->capture( array( 'TempMailCheck_Admin', 'missing_key_notice' ) ) );

		$this->set_settings( array( 'api_key' => '' ) );
		WP_Stub::login( array( 'edit_posts' ) );
		$this->assertSame( '', $this->capture( array( 'TempMailCheck_Admin', 'missing_key_notice' ) ) );
	}

	public function test_action_link_and_privacy_text() {
		$links = TempMailCheck_Admin::action_links( array( 'deactivate' => '<a>Deactivate</a>' ) );
		$this->assertSame( '<a href="https://example.test/wp-admin/options-general.php?page=tempmailcheck">Settings</a>', $links[0] );

		TempMailCheck_Admin::add_privacy_policy_content();
		$this->assertStringContainsString( '90 days', WP_Stub::$privacy_content['TempMailCheck'] );
		$this->assertStringContainsString( 'https://tempmailcheck.com/privacy', WP_Stub::$privacy_content['TempMailCheck'] );
	}

	public function test_mask_key() {
		$this->assertSame( '••••••••wxyz', TempMailCheck_Admin::mask_key( str_repeat( 'a', 44 ) . 'wxyz' ) );
		$this->assertSame( '••••••••', TempMailCheck_Admin::mask_key( 'short' ) );
	}
}
