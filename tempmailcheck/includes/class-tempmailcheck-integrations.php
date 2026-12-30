<?php
/**
 * Hooks into registration, checkout, comment and contact forms.
 *
 * @package TempMailCheck
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers a validation callback for each enabled integration.
 *
 * Each callback runs after the form's own checks, and only calls the API when the
 * address passed them.
 */
class TempMailCheck_Integrations {

	/**
	 * Adds the hooks for the integrations switched on in the settings.
	 *
	 * @return void
	 */
	public static function register() {
		$enabled = TempMailCheck_Settings::get()['integrations'];

		if ( ! empty( $enabled['wp_registration'] ) ) {
			add_filter( 'registration_errors', array( __CLASS__, 'wp_registration' ), 20, 3 );
			add_filter( 'wpmu_validate_user_signup', array( __CLASS__, 'wpmu_signup' ), 20 );
		}

		if ( ! empty( $enabled['woo_registration'] ) ) {
			add_filter( 'woocommerce_registration_errors', array( __CLASS__, 'woo_registration' ), 20, 3 );
		}

		if ( ! empty( $enabled['woo_checkout'] ) ) {
			// Classic checkout ([woocommerce_checkout] shortcode).
			add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'woo_classic_checkout' ), 20, 2 );
			// Checkout block (Store API). The classic hook above does not run there. WooCommerce 9.9+.
			add_action( 'woocommerce_checkout_validate_order_before_payment', array( __CLASS__, 'woo_block_checkout' ), 20, 2 );
		}

		if ( ! empty( $enabled['comments'] ) ) {
			add_filter( 'pre_comment_approved', array( __CLASS__, 'comment' ), 20, 2 );
		}

		if ( ! empty( $enabled['cf7'] ) ) {
			// Priority 20 runs after Contact Form 7's own format check.
			add_filter( 'wpcf7_validate_email', array( __CLASS__, 'cf7' ), 20, 2 );
			add_filter( 'wpcf7_validate_email*', array( __CLASS__, 'cf7' ), 20, 2 );
		}

		if ( ! empty( $enabled['wpforms'] ) ) {
			// Priority 20 runs after WPForms' own email validation (priority 10).
			add_action( 'wpforms_process_validate_email', array( __CLASS__, 'wpforms' ), 20, 3 );
		}
	}

	/**
	 * WordPress registration form (wp-login.php?action=register).
	 *
	 * @param WP_Error $errors               Errors found so far.
	 * @param string   $sanitized_user_login Username.
	 * @param string   $user_email           Email address.
	 * @return WP_Error
	 */
	public static function wp_registration( $errors, $sanitized_user_login, $user_email ) {
		if ( ! is_wp_error( $errors ) || $errors->has_errors() ) {
			return $errors; // Let the user fix the other problems first.
		}

		$check = TempMailCheck_Validator::validate( $user_email, 'wp_registration' );
		if ( is_wp_error( $check ) ) {
			$errors->add( 'tempmailcheck_blocked', self::login_error_html( $check ) );
		}

		return $errors;
	}

	/**
	 * Multisite signups (wp-signup.php). Network admins adding users are skipped by the validator.
	 *
	 * @param array $result Signup data with 'user_email' and 'errors'.
	 * @return array
	 */
	public static function wpmu_signup( $result ) {
		if ( ! is_array( $result ) || empty( $result['user_email'] ) || ! isset( $result['errors'] ) || ! is_wp_error( $result['errors'] ) ) {
			return $result;
		}
		if ( $result['errors']->get_error_messages( 'user_email' ) ) {
			return $result;
		}

		$check = TempMailCheck_Validator::validate( $result['user_email'], 'wp_registration' );
		if ( is_wp_error( $check ) ) {
			$result['errors']->add( 'user_email', esc_html( $check->get_error_message() ) );
		}

		return $result;
	}

	/**
	 * WooCommerce account registration: My Account form, and accounts created at checkout.
	 *
	 * @param WP_Error $errors   Errors found so far.
	 * @param string   $username Username.
	 * @param string   $email    Email address.
	 * @return WP_Error
	 */
	public static function woo_registration( $errors, $username, $email ) {
		if ( ! is_wp_error( $errors ) || $errors->has_errors() ) {
			return $errors;
		}

		$check = TempMailCheck_Validator::validate( $email, 'woo_registration' );
		if ( is_wp_error( $check ) ) {
			$errors->add( 'tempmailcheck_blocked', self::notice_text( $check ) );
		}

		return $errors;
	}

	/**
	 * WooCommerce classic checkout. Covers guest orders, which create no account.
	 *
	 * @param array    $data   Posted checkout data.
	 * @param WP_Error $errors Validation errors.
	 * @return void
	 */
	public static function woo_classic_checkout( $data, $errors ) {
		if ( ! is_array( $data ) || empty( $data['billing_email'] ) || ! is_wp_error( $errors ) || $errors->has_errors() ) {
			return;
		}

		$check = TempMailCheck_Validator::validate( $data['billing_email'], 'woo_checkout' );
		if ( is_wp_error( $check ) ) {
			$errors->add( 'billing_email_tempmailcheck', esc_html( $check->get_error_message() ), array( 'id' => 'billing_email' ) );
		}
	}

	/**
	 * WooCommerce Checkout block (Store API), through woocommerce_checkout_validate_order_before_payment.
	 *
	 * WooCommerce turns these errors into a RouteException and escapes the message itself,
	 * so the message is added as plain text.
	 *
	 * @param WC_Order $order  Order being placed.
	 * @param WP_Error $errors Validation errors.
	 * @return void
	 */
	public static function woo_block_checkout( $order, $errors ) {
		if ( ! is_object( $order ) || ! method_exists( $order, 'get_billing_email' ) || ! is_wp_error( $errors ) || $errors->has_errors() ) {
			return;
		}

		// The same hook runs when paying for an existing order, e.g. one made in the admin. Only check new checkouts.
		if ( method_exists( $order, 'get_created_via' ) && ! in_array( (string) $order->get_created_via(), array( '', 'checkout', 'store-api' ), true ) ) {
			return;
		}

		$check = TempMailCheck_Validator::validate( $order->get_billing_email(), 'woo_checkout' );
		if ( is_wp_error( $check ) ) {
			$errors->add( 'tempmailcheck_blocked', $check->get_error_message() );
		}
	}

	/**
	 * Comment form (wp-comments-post.php and the REST API), for visitors who are not logged in.
	 *
	 * @param int|string|WP_Error $approved    Approval status so far.
	 * @param array               $commentdata Comment data.
	 * @return int|string|WP_Error
	 */
	public static function comment( $approved, $commentdata ) {
		if ( is_wp_error( $approved ) || 'spam' === $approved || 'trash' === $approved || ! is_array( $commentdata ) ) {
			return $approved;
		}
		if ( ! empty( $commentdata['user_id'] ) || is_user_logged_in() ) {
			return $approved;
		}

		$type = isset( $commentdata['comment_type'] ) ? (string) $commentdata['comment_type'] : '';
		if ( ! in_array( $type, array( '', 'comment', 'review' ), true ) ) {
			return $approved; // Pingbacks, trackbacks and notes carry no visitor email.
		}

		$email = isset( $commentdata['comment_author_email'] ) ? $commentdata['comment_author_email'] : '';
		$check = TempMailCheck_Validator::validate( $email, 'comments' );
		if ( ! is_wp_error( $check ) ) {
			return $approved;
		}

		if ( TempMailCheck_Validator::is_rest_request() ) {
			return new WP_Error( 'tempmailcheck_blocked', $check->get_error_message(), array( 'status' => 403 ) );
		}

		// wp-comments-post.php prints the message as HTML and uses the error data as the HTTP status.
		return new WP_Error( 'tempmailcheck_blocked', esc_html( $check->get_error_message() ), 403 );
	}

	/**
	 * Contact Form 7 email fields ([email] and [email*]).
	 *
	 * @param WPCF7_Validation $result Validation result.
	 * @param WPCF7_FormTag    $tag    The field.
	 * @return WPCF7_Validation
	 */
	public static function cf7( $result, $tag ) {
		if ( ! is_object( $result ) || ! is_object( $tag ) || empty( $tag->name ) || ! class_exists( 'WPCF7_Submission' ) ) {
			return $result;
		}

		// Already invalid (empty, bad format...): Contact Form 7 shows its own message.
		if ( method_exists( $result, 'is_valid' ) && ! $result->is_valid( $tag->name ) ) {
			return $result;
		}

		$submission = WPCF7_Submission::get_instance();
		if ( ! $submission ) {
			return $result;
		}

		$value = $submission->get_posted_data( $tag->name );
		if ( is_array( $value ) ) {
			$value = reset( $value );
		}
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			return $result;
		}

		$check = TempMailCheck_Validator::validate( $value, 'cf7' );
		if ( is_wp_error( $check ) ) {
			// Contact Form 7 escapes the message when it shows it.
			$result->invalidate( $tag, $check->get_error_message() );
		}

		return $result;
	}

	/**
	 * WPForms Email fields.
	 *
	 * @param int|string   $field_id     Field ID.
	 * @param string|array $field_submit Submitted value; an array when the field has a confirmation.
	 * @param array        $form_data    Form data.
	 * @return void
	 */
	public static function wpforms( $field_id, $field_submit, $form_data ) {
		$process = self::wpforms_process();
		if ( ! $process || ! is_array( $form_data ) || empty( $form_data['id'] ) ) {
			return;
		}

		$form_id = absint( $form_data['id'] );
		if ( ! empty( $process->errors[ $form_id ][ $field_id ] ) ) {
			return; // WPForms already refused the value.
		}

		$email = is_array( $field_submit ) ? ( isset( $field_submit['primary'] ) ? $field_submit['primary'] : '' ) : $field_submit;
		if ( ! is_string( $email ) || '' === trim( $email ) ) {
			return;
		}

		$check = TempMailCheck_Validator::validate( $email, 'wpforms' );
		if ( is_wp_error( $check ) ) {
			// WPForms stores field errors escaped, like its own messages.
			$process->errors[ $form_id ][ $field_id ] = esc_html( $check->get_error_message() );
		}
	}

	/**
	 * The WPForms form processor, or null.
	 *
	 * @return object|null
	 */
	private static function wpforms_process() {
		if ( ! function_exists( 'wpforms' ) ) {
			return null;
		}

		$wpforms = wpforms();
		if ( is_object( $wpforms ) && method_exists( $wpforms, 'obj' ) ) {
			$process = $wpforms->obj( 'process' );
			if ( is_object( $process ) ) {
				return $process;
			}
		}
		if ( is_object( $wpforms ) && isset( $wpforms->process ) && is_object( $wpforms->process ) ) {
			return $wpforms->process;
		}

		return null;
	}

	/**
	 * A wp-login.php style error: "<strong>Error:</strong> message", escaped.
	 *
	 * @param WP_Error $check Refusal from the validator.
	 * @return string
	 */
	private static function login_error_html( WP_Error $check ) {
		return sprintf(
			'<strong>%1$s</strong> %2$s',
			esc_html__( 'Error:', 'tempmailcheck' ),
			esc_html( $check->get_error_message() )
		);
	}

	/**
	 * Message for a WooCommerce notice: escaped for HTML notices, plain for the Store API,
	 * which escapes it itself.
	 *
	 * @param WP_Error $check Refusal from the validator.
	 * @return string
	 */
	private static function notice_text( WP_Error $check ) {
		if ( TempMailCheck_Validator::is_rest_request() ) {
			return $check->get_error_message();
		}
		return esc_html( $check->get_error_message() );
	}
}
