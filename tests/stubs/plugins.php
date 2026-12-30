<?php
/**
 * Stand-ins for the WooCommerce, Contact Form 7 and WPForms objects the integrations touch.
 *
 * Loading this file makes those plugins look active, so tests that need them "inactive"
 * run in a separate process that never loads it.
 *
 * @package TempMailCheck\Tests
 */

// phpcs:ignoreFile

// WooCommerce.
if ( ! class_exists( 'WooCommerce' ) ) {
	class WooCommerce {}
	define( 'WC_VERSION', '11.4.2' );

	class WC_Order_Stub {
		private $email;
		private $created_via;
		public function __construct( $email, $created_via = 'store-api' ) {
			$this->email       = $email;
			$this->created_via = $created_via;
		}
		public function get_billing_email() {
			return $this->email;
		}
		public function get_created_via() {
			return $this->created_via;
		}
	}
}

// Contact Form 7.
if ( ! defined( 'WPCF7_VERSION' ) ) {
	define( 'WPCF7_VERSION', '6.2.7' );

	class WPCF7_FormTag {
		public $name;
		public $type;
		public function __construct( $name, $type = 'email*' ) {
			$this->name = $name;
			$this->type = $type;
		}
	}

	class WPCF7_Validation {
		public $invalid_fields = array();
		public function invalidate( $context, $error ) {
			$name = $context instanceof WPCF7_FormTag ? $context->name : (string) $context;
			if ( $this->is_valid( $name ) ) {
				$this->invalid_fields[ $name ] = is_wp_error( $error ) ? $error->get_error_message() : $error;
			}
		}
		public function is_valid( $name = null ) {
			return null === $name ? ! $this->invalid_fields : ! isset( $this->invalid_fields[ $name ] );
		}
	}

	class WPCF7_Submission {
		public static $instance = null;
		public $posted_data     = array();
		public static function get_instance() {
			return self::$instance;
		}
		public function get_posted_data( $name = '' ) {
			if ( '' === $name ) {
				return $this->posted_data;
			}
			return isset( $this->posted_data[ $name ] ) ? $this->posted_data[ $name ] : null;
		}
	}
}

// WPForms.
if ( ! function_exists( 'wpforms' ) ) {
	class WPForms_Process_Stub {
		public $errors = array();
	}

	class WPForms_Stub {
		public static $process;
		public function obj( $name ) {
			return 'process' === $name ? self::$process : null;
		}
	}
	WPForms_Stub::$process = new WPForms_Process_Stub();

	function wpforms() {
		return new WPForms_Stub();
	}
}
