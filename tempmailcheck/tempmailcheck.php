<?php
/**
 * Plugin Name:       TempMailCheck
 * Plugin URI:        https://github.com/TempMailCheck-com/tempmailcheck-wordpress
 * Description:       Blocks disposable, temporary and undeliverable email addresses on registration, WooCommerce checkout, comment and contact forms, using the TempMailCheck API.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            TempMailCheck
 * Author URI:        https://tempmailcheck.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       tempmailcheck
 *
 * @package TempMailCheck
 */

defined( 'ABSPATH' ) || exit;

define( 'TEMPMAILCHECK_VERSION', '1.0.0' );
define( 'TEMPMAILCHECK_FILE', __FILE__ );

require_once __DIR__ . '/includes/class-tempmailcheck-settings.php';
require_once __DIR__ . '/includes/class-tempmailcheck-api.php';
require_once __DIR__ . '/includes/class-tempmailcheck-stats.php';
require_once __DIR__ . '/includes/class-tempmailcheck-validator.php';
require_once __DIR__ . '/includes/class-tempmailcheck-integrations.php';

register_activation_hook( __FILE__, array( 'TempMailCheck_Settings', 'activate' ) );

add_action( 'plugins_loaded', array( 'TempMailCheck_Integrations', 'register' ) );
add_action( 'before_woocommerce_init', 'tempmailcheck_declare_woocommerce_compatibility' );

if ( is_admin() ) {
	require_once __DIR__ . '/includes/class-tempmailcheck-admin.php';
	TempMailCheck_Admin::init();
}

/**
 * Tells WooCommerce the plugin works with High-Performance Order Storage and the Cart and Checkout blocks.
 *
 * @return void
 */
function tempmailcheck_declare_woocommerce_compatibility() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
	}
}
