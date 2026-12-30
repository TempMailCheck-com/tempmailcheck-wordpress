<?php
// Scratch e2e setup, run with `wp eval-file`.
update_option( 'users_can_register', 1 );
update_option( 'tempmailcheck_settings', array(
	'api_key' => 'abcdef0123456789abcdef0123456789abcdef0123456789',
	'block_disposable' => true, 'block_undeliverable' => true, 'block_invalid' => true,
	'block_relay' => false, 'block_random' => false, 'block_risky' => false,
	'integrations' => array_fill_keys( array( 'wp_registration', 'woo_registration', 'woo_checkout', 'comments', 'cf7', 'wpforms' ), true ),
	'message' => '', 'allowlist' => array( 'partner-example.com' ),
) );

// WooCommerce.
update_option( 'woocommerce_default_country', 'US:CA' );
update_option( 'woocommerce_currency', 'USD' );
update_option( 'woocommerce_enable_myaccount_registration', 'yes' );
update_option( 'woocommerce_registration_generate_password', 'yes' );
update_option( 'woocommerce_registration_generate_username', 'yes' );
update_option( 'woocommerce_enable_guest_checkout', 'yes' );
update_option( 'woocommerce_coming_soon', 'no' );
update_option( 'woocommerce_bacs_settings', array( 'enabled' => 'yes', 'title' => 'Bank transfer' ) );
update_option( 'woocommerce_cheque_settings', array( 'enabled' => 'yes', 'title' => 'Check payments' ) );
WC_Install::create_pages();

$product = new WC_Product_Simple();
$product->set_name( 'Test product' );
$product->set_regular_price( '10' );
$product->set_virtual( true );
$product->set_status( 'publish' );
$product_id = $product->save();

$classic = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Classic checkout', 'post_name' => 'classic-checkout', 'post_content' => '[woocommerce_checkout]' ) );

// A post for comments.
$post_id = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Hello comments', 'post_content' => 'Comment here.', 'comment_status' => 'open' ) );
update_option( 'comment_registration', 0 );
update_option( 'require_name_email', 1 );
update_option( 'comment_previously_approved', 0 );
update_option( 'comment_moderation', 0 );

// Contact Form 7.
$cf7 = WPCF7_ContactForm::get_template( array( 'title' => 'Contact' ) );
$cf7->save();

// WPForms: one Name, one Email field.
$form_id = wpforms()->obj( 'form' )->add( 'Contact WPForms' );
$data = array(
	'id' => $form_id,
	'field_id' => 3,
	'fields' => array(
		1 => array( 'id' => 1, 'type' => 'name', 'label' => 'Name', 'format' => 'simple', 'required' => '1' ),
		2 => array( 'id' => 2, 'type' => 'email', 'label' => 'Email', 'required' => '1' ),
	),
	'settings' => array( 'form_title' => 'Contact WPForms', 'antispam' => '0', 'antispam_v3' => '0', 'ajax_submit' => '1', 'store_spam_entries' => '0' ),
);
wpforms()->obj( 'form' )->update( $form_id, $data );
$wpforms_page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'WPForms', 'post_name' => 'wpforms-page', 'post_content' => '[wpforms id="' . $form_id . '"]' ) );

echo wp_json_encode( array(
	'product' => $product_id,
	'classic_checkout' => $classic,
	'block_checkout' => wc_get_page_id( 'checkout' ),
	'myaccount' => wc_get_page_id( 'myaccount' ),
	'post' => $post_id,
	'cf7' => $cf7->id(),
	'wpforms' => $form_id,
	'wpforms_page' => $wpforms_page,
	'checkout_content_has_block' => has_block( 'woocommerce/checkout', get_post( wc_get_page_id( 'checkout' ) ) ),
) ), "\n";
