<?php
/**
 * Each integration's hook and validation path.
 *
 * @package TempMailCheck\Tests
 */

// phpcs:ignoreFile

class IntegrationsTest extends TempMailCheck_TestCase {

	protected function setUp(): void {
		parent::setUp();
		$this->load_plugin_stubs();
	}

	private static function cb( $method ) {
		return array( 'TempMailCheck_Integrations', $method );
	}

	// Registration of hooks.

	public function test_default_settings_hook_only_registration_forms() {
		$this->set_settings();
		TempMailCheck_Integrations::register();

		$this->assertSame( 20, has_filter( 'registration_errors', self::cb( 'wp_registration' ) ) );
		$this->assertSame( 3, hook_accepted_args( 'registration_errors', self::cb( 'wp_registration' ) ) );
		$this->assertSame( 20, has_filter( 'wpmu_validate_user_signup', self::cb( 'wpmu_signup' ) ) );
		$this->assertSame( 20, has_filter( 'woocommerce_registration_errors', self::cb( 'woo_registration' ) ) );
		$this->assertSame( 3, hook_accepted_args( 'woocommerce_registration_errors', self::cb( 'woo_registration' ) ) );

		foreach ( array( 'woocommerce_after_checkout_validation', 'woocommerce_checkout_validate_order_before_payment', 'pre_comment_approved', 'wpcf7_validate_email', 'wpcf7_validate_email*', 'wpforms_process_validate_email' ) as $hook ) {
			$this->assertFalse( has_filter( $hook ), $hook . ' should not be hooked by default.' );
		}
	}

	public function test_all_integrations_hook_their_filters() {
		$this->enable_all_integrations();
		TempMailCheck_Integrations::register();

		$expected = array(
			'registration_errors'                                => array( 'wp_registration', 3 ),
			'wpmu_validate_user_signup'                          => array( 'wpmu_signup', 1 ),
			'woocommerce_registration_errors'                    => array( 'woo_registration', 3 ),
			'woocommerce_after_checkout_validation'              => array( 'woo_classic_checkout', 2 ),
			'woocommerce_checkout_validate_order_before_payment' => array( 'woo_block_checkout', 2 ),
			'pre_comment_approved'                               => array( 'comment', 2 ),
			'wpcf7_validate_email'                               => array( 'cf7', 2 ),
			'wpcf7_validate_email*'                              => array( 'cf7', 2 ),
			'wpforms_process_validate_email'                     => array( 'wpforms', 3 ),
		);
		foreach ( $expected as $hook => $callback ) {
			$this->assertSame( 20, has_filter( $hook, self::cb( $callback[0] ) ), $hook );
			$this->assertSame( $callback[1], hook_accepted_args( $hook, self::cb( $callback[0] ) ), $hook );
		}
	}

	public function test_nothing_hooked_when_all_off() {
		$this->set_settings( array( 'integrations' => array_fill_keys( TempMailCheck_Settings::integration_ids(), false ) ) );
		TempMailCheck_Integrations::register();
		$this->assertSame( array(), WP_Stub::$filters );
	}

	// WordPress registration.

	public function test_wp_registration_refuses_disposable_through_the_filter() {
		$this->set_settings( array( 'message' => 'Use a real address: {reason} <Thanks & bye>' ) );
		TempMailCheck_Integrations::register();
		WP_Stub::queue_response( 200, self::disposable_answer() );

		$errors = apply_filters( 'registration_errors', new WP_Error(), 'jane', 'jane@mailinator.com' );

		$this->assertSame( array( 'tempmailcheck_blocked' ), $errors->get_error_codes() );
		$this->assertSame(
			'<strong>Error:</strong> Use a real address: mailinator.com is a disposable (temporary) email provider. &lt;Thanks &amp; bye&gt;',
			$errors->get_error_message()
		);
	}

	public function test_wp_registration_accepts_legit() {
		$this->set_settings();
		WP_Stub::queue_response( 200, self::legit_answer() );
		$errors = TempMailCheck_Integrations::wp_registration( new WP_Error(), 'jane', 'jane@gmail.com' );
		$this->assertFalse( $errors->has_errors() );
	}

	public function test_wp_registration_skips_api_when_other_errors_exist() {
		$this->set_settings();
		$errors = TempMailCheck_Integrations::wp_registration( new WP_Error( 'username_exists', 'Taken' ), 'jane', 'jane@mailinator.com' );
		$this->assertSame( array( 'username_exists' ), $errors->get_error_codes() );
		$this->assertSame( 0, $this->http_count() );
	}

	public function test_wp_registration_fails_open() {
		$this->set_settings();
		WP_Stub::queue_response( 503, array( 'status' => 503 ) );
		$errors = TempMailCheck_Integrations::wp_registration( new WP_Error(), 'jane', 'jane@mailinator.com' );
		$this->assertFalse( $errors->has_errors() );
	}

	public function test_multisite_signup() {
		$this->set_settings();
		WP_Stub::queue_response( 200, self::disposable_answer() );
		$result = TempMailCheck_Integrations::wpmu_signup( array( 'user_name' => 'jane', 'user_email' => 'jane@mailinator.com', 'errors' => new WP_Error() ) );
		$this->assertStringContainsString( 'disposable', $result['errors']->get_error_message( 'user_email' ) );

		// An existing email error is left alone, without a request.
		$existing = new WP_Error( 'user_email', 'Sorry, that email address is already used!' );
		$result   = TempMailCheck_Integrations::wpmu_signup( array( 'user_email' => 'jane@mailinator.com', 'errors' => $existing ) );
		$this->assertCount( 1, $result['errors']->get_error_messages( 'user_email' ) );
		$this->assertSame( 1, $this->http_count() );
	}

	public function test_admin_adding_a_user_on_multisite_is_not_checked() {
		$this->set_settings();
		WP_Stub::login( array( 'create_users', 'promote_users' ) );
		$result = TempMailCheck_Integrations::wpmu_signup( array( 'user_email' => 'jane@mailinator.com', 'errors' => new WP_Error() ) );
		$this->assertFalse( $result['errors']->has_errors() );
		$this->assertSame( 0, $this->http_count() );
	}

	// WooCommerce registration.

	public function test_woo_registration_html_context_is_escaped() {
		$this->set_settings( array( 'message' => "Don't use {reason}" ) );
		WP_Stub::queue_response( 200, self::disposable_answer() );
		$errors = TempMailCheck_Integrations::woo_registration( new WP_Error(), 'jane', 'jane@mailinator.com' );
		$this->assertSame( 'Don&#039;t use mailinator.com is a disposable (temporary) email provider.', $errors->get_error_message() );
	}

	public function test_woo_registration_store_api_context_is_plain() {
		// The Store API escapes RouteException messages itself.
		$this->set_settings( array( 'message' => "Don't use {reason}" ) );
		WP_Stub::$rest = true;
		WP_Stub::queue_response( 200, self::disposable_answer() );
		$errors = TempMailCheck_Integrations::woo_registration( new WP_Error(), 'jane', 'jane@mailinator.com' );
		$this->assertSame( "Don't use mailinator.com is a disposable (temporary) email provider.", $errors->get_error_message() );
	}

	public function test_woo_registration_disabled_integration_does_nothing() {
		$this->set_settings( array( 'integrations' => array( 'woo_registration' => false ) ) );
		$errors = TempMailCheck_Integrations::woo_registration( new WP_Error(), 'jane', 'jane@mailinator.com' );
		$this->assertFalse( $errors->has_errors() );
		$this->assertSame( 0, $this->http_count() );
	}

	// WooCommerce checkout.

	public function test_classic_checkout_adds_field_error() {
		$this->enable_all_integrations();
		TempMailCheck_Integrations::register();
		WP_Stub::queue_response( 200, self::disposable_answer() );

		$errors = new WP_Error();
		do_action( 'woocommerce_after_checkout_validation', array( 'billing_email' => 'jane@mailinator.com' ), $errors );

		$this->assertSame( array( 'billing_email_tempmailcheck' ), $errors->get_error_codes() );
		$this->assertSame( array( 'id' => 'billing_email' ), $errors->get_error_data() );
		$this->assertStringContainsString( 'mailinator.com is a disposable', $errors->get_error_message() );
		$this->assertSame( array( 'woo_checkout' => 1 ), TempMailCheck_Stats::get()['contexts'] );
	}

	public function test_classic_checkout_skips_without_email_or_with_errors() {
		$this->enable_all_integrations();
		$errors = new WP_Error();
		TempMailCheck_Integrations::woo_classic_checkout( array( 'billing_email' => '' ), $errors );
		$this->assertFalse( $errors->has_errors() );

		$errors = new WP_Error( 'billing_first_name_required', 'First name is required.' );
		TempMailCheck_Integrations::woo_classic_checkout( array( 'billing_email' => 'jane@mailinator.com' ), $errors );
		$this->assertSame( array( 'billing_first_name_required' ), $errors->get_error_codes() );
		$this->assertSame( 0, $this->http_count() );
	}

	public function test_block_checkout_adds_plain_error() {
		$this->enable_all_integrations( array( 'message' => "We don't accept {reason}" ) );
		TempMailCheck_Integrations::register();
		WP_Stub::$rest = true;
		WP_Stub::queue_response( 200, self::disposable_answer() );

		$errors = new WP_Error();
		do_action( 'woocommerce_checkout_validate_order_before_payment', new WC_Order_Stub( 'jane@mailinator.com' ), $errors );

		$this->assertTrue( $errors->has_errors() );
		// WooCommerce wraps this in esc_html() when it throws the RouteException, so it must not be escaped here.
		$this->assertSame( "We don't accept mailinator.com is a disposable (temporary) email provider.", $errors->get_error_message() );
	}

	public function test_block_checkout_accepts_legit_and_fails_open() {
		$this->enable_all_integrations();
		WP_Stub::queue_response( 200, self::legit_answer() );
		$errors = new WP_Error();
		TempMailCheck_Integrations::woo_block_checkout( new WC_Order_Stub( 'jane@gmail.com' ), $errors );
		$this->assertFalse( $errors->has_errors() );

		WP_Stub::queue_response( 402, array( 'status' => 402 ) );
		TempMailCheck_Integrations::woo_block_checkout( new WC_Order_Stub( 'jane@mailinator.com' ), $errors );
		$this->assertFalse( $errors->has_errors() );
	}

	public function test_block_checkout_skips_paying_for_admin_orders() {
		$this->enable_all_integrations();
		$errors = new WP_Error();
		TempMailCheck_Integrations::woo_block_checkout( new WC_Order_Stub( 'jane@mailinator.com', 'admin' ), $errors );
		$this->assertFalse( $errors->has_errors() );
		$this->assertSame( 0, $this->http_count() );
	}

	public function test_block_checkout_classic_created_order_and_existing_errors() {
		$this->enable_all_integrations();
		$errors = new WP_Error( 'other_plugin', 'Other problem' );
		TempMailCheck_Integrations::woo_block_checkout( new WC_Order_Stub( 'jane@mailinator.com', 'checkout' ), $errors );
		$this->assertSame( array( 'other_plugin' ), $errors->get_error_codes() );
		$this->assertSame( 0, $this->http_count() );
	}

	// Comments.

	public function test_comment_from_visitor_is_refused_with_http_403() {
		$this->enable_all_integrations( array( 'message' => '{reason} <b>bye</b>' ) );
		TempMailCheck_Integrations::register();
		WP_Stub::queue_response( 200, self::disposable_answer() );

		$result = apply_filters( 'pre_comment_approved', 1, array( 'comment_author_email' => 'jane@mailinator.com', 'comment_type' => 'comment', 'user_id' => 0 ) );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 403, $result->get_error_data(), 'wp-comments-post.php reads the HTTP status as an int.' );
		$this->assertStringEndsWith( '&lt;b&gt;bye&lt;/b&gt;', $result->get_error_message(), 'wp_die() prints the message as HTML.' );
	}

	public function test_comment_over_rest_api_uses_status_array_and_plain_text() {
		$this->enable_all_integrations();
		WP_Stub::$rest = true;
		WP_Stub::queue_response( 200, self::disposable_answer() );

		$result = TempMailCheck_Integrations::comment( 0, array( 'comment_author_email' => 'jane@mailinator.com', 'comment_type' => 'comment' ) );
		$this->assertSame( array( 'status' => 403 ), $result->get_error_data() );
	}

	public function test_comment_cases_left_alone() {
		$this->enable_all_integrations();

		$this->assertSame( 'spam', TempMailCheck_Integrations::comment( 'spam', array( 'comment_author_email' => 'jane@mailinator.com' ) ) );
		$this->assertSame( 1, TempMailCheck_Integrations::comment( 1, array( 'comment_author_email' => 'jane@mailinator.com', 'user_id' => 5 ) ) );
		$this->assertSame( 1, TempMailCheck_Integrations::comment( 1, array( 'comment_author_email' => '', 'comment_type' => 'pingback' ) ) );
		$this->assertSame( 0, TempMailCheck_Integrations::comment( 0, array( 'comment_author_email' => '', 'comment_type' => 'comment' ) ) );
		$previous = new WP_Error( 'comment_flood', 'Slow down', 429 );
		$this->assertSame( $previous, TempMailCheck_Integrations::comment( $previous, array( 'comment_author_email' => 'jane@mailinator.com' ) ) );

		WP_Stub::login( array( 'read' ) );
		$this->assertSame( 1, TempMailCheck_Integrations::comment( 1, array( 'comment_author_email' => 'jane@mailinator.com' ) ) );

		$this->assertSame( 0, $this->http_count() );
	}

	public function test_product_review_is_checked_and_legit_comment_keeps_status() {
		$this->enable_all_integrations();
		WP_Stub::queue_response( 200, self::disposable_answer() );
		$this->assertInstanceOf( WP_Error::class, TempMailCheck_Integrations::comment( 1, array( 'comment_author_email' => 'jane@mailinator.com', 'comment_type' => 'review' ) ) );

		WP_Stub::queue_response( 200, self::legit_answer() );
		$this->assertSame( 0, TempMailCheck_Integrations::comment( 0, array( 'comment_author_email' => 'jane@gmail.com', 'comment_type' => 'comment' ) ) );
	}

	// Contact Form 7.

	private function cf7_submission( array $posted ) {
		WPCF7_Submission::$instance              = new WPCF7_Submission();
		WPCF7_Submission::$instance->posted_data = $posted;
	}

	public function test_cf7_invalidates_disposable_with_plain_message() {
		$this->enable_all_integrations( array( 'message' => "Don't: {reason}" ) );
		TempMailCheck_Integrations::register();
		$this->cf7_submission( array( 'your-email' => 'jane@mailinator.com' ) );
		WP_Stub::queue_response( 200, self::disposable_answer() );

		$result = apply_filters( 'wpcf7_validate_email*', new WPCF7_Validation(), new WPCF7_FormTag( 'your-email', 'email*' ) );

		$this->assertFalse( $result->is_valid( 'your-email' ) );
		// Contact Form 7 escapes the message when it prints it.
		$this->assertSame( "Don't: mailinator.com is a disposable (temporary) email provider.", $result->invalid_fields['your-email'] );
	}

	public function test_cf7_optional_field_and_legit() {
		$this->enable_all_integrations();
		TempMailCheck_Integrations::register();
		$this->cf7_submission( array( 'cc' => 'jane@gmail.com' ) );
		WP_Stub::queue_response( 200, self::legit_answer() );

		$result = apply_filters( 'wpcf7_validate_email', new WPCF7_Validation(), new WPCF7_FormTag( 'cc', 'email' ) );
		$this->assertTrue( $result->is_valid() );
	}

	public function test_cf7_skips_empty_and_already_invalid_fields() {
		$this->enable_all_integrations();
		$this->cf7_submission( array( 'your-email' => 'not-an-email', 'cc' => '' ) );

		$result = new WPCF7_Validation();
		$result->invalidate( new WPCF7_FormTag( 'your-email' ), 'Please enter an email address.' );
		$result = TempMailCheck_Integrations::cf7( $result, new WPCF7_FormTag( 'your-email' ) );
		$this->assertSame( 'Please enter an email address.', $result->invalid_fields['your-email'] );

		$result = TempMailCheck_Integrations::cf7( new WPCF7_Validation(), new WPCF7_FormTag( 'cc', 'email' ) );
		$this->assertTrue( $result->is_valid() );

		WPCF7_Submission::$instance = null;
		$result = TempMailCheck_Integrations::cf7( new WPCF7_Validation(), new WPCF7_FormTag( 'your-email' ) );
		$this->assertTrue( $result->is_valid() );

		$this->assertSame( 0, $this->http_count() );
	}

	// WPForms.

	public function test_wpforms_sets_escaped_field_error() {
		$this->enable_all_integrations( array( 'message' => "Don't: {reason}" ) );
		TempMailCheck_Integrations::register();
		WP_Stub::queue_response( 200, self::disposable_answer() );

		do_action( 'wpforms_process_validate_email', '3', 'jane@mailinator.com', array( 'id' => '42' ) );

		$this->assertSame(
			'Don&#039;t: mailinator.com is a disposable (temporary) email provider.',
			WPForms_Stub::$process->errors[42]['3']
		);
	}

	public function test_wpforms_confirmation_field_uses_primary() {
		$this->enable_all_integrations();
		WP_Stub::queue_response( 200, self::disposable_answer() );

		TempMailCheck_Integrations::wpforms( 1, array( 'primary' => 'jane@mailinator.com', 'secondary' => 'jane@mailinator.com' ), array( 'id' => 7 ) );

		$this->assertArrayHasKey( 1, WPForms_Stub::$process->errors[7] );
		$this->assertStringContainsString( 'mailinator.com', WP_Stub::$http_log[0]['url'] );
	}

	public function test_wpforms_keeps_existing_error_and_accepts_legit() {
		$this->enable_all_integrations();
		WPForms_Stub::$process->errors[7][1] = 'The provided email is not valid.';
		TempMailCheck_Integrations::wpforms( 1, 'nope', array( 'id' => 7 ) );
		$this->assertSame( 'The provided email is not valid.', WPForms_Stub::$process->errors[7][1] );
		$this->assertSame( 0, $this->http_count() );

		WP_Stub::queue_response( 200, self::legit_answer() );
		TempMailCheck_Integrations::wpforms( 2, 'jane@gmail.com', array( 'id' => 7 ) );
		$this->assertArrayNotHasKey( 2, WPForms_Stub::$process->errors[7] );
	}

	// Admins.

	public function test_admin_submissions_pass_every_integration() {
		$this->enable_all_integrations();
		WP_Stub::login( array( 'manage_options', 'create_users', 'edit_users', 'promote_users' ) );

		$this->assertFalse( TempMailCheck_Integrations::wp_registration( new WP_Error(), 'jane', 'jane@mailinator.com' )->has_errors() );
		$this->assertFalse( TempMailCheck_Integrations::woo_registration( new WP_Error(), 'jane', 'jane@mailinator.com' )->has_errors() );
		$errors = new WP_Error();
		TempMailCheck_Integrations::woo_classic_checkout( array( 'billing_email' => 'jane@mailinator.com' ), $errors );
		TempMailCheck_Integrations::woo_block_checkout( new WC_Order_Stub( 'jane@mailinator.com' ), $errors );
		$this->assertFalse( $errors->has_errors() );
		$this->assertSame( 0, $this->http_count() );
	}
}
