<?php
/**
 * Plugin Name:       WS Gateway for FastSpring
 * Plugin URI:        https://wooskins.com/plugins/ws-gateway-for-fastspring/
 * Description:       Accept payments through FastSpring, the merchant of record for software, SaaS and digital goods. Each WooCommerce order becomes a FastSpring checkout session; signed webhooks complete, hold, fail and refund the order.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            WooSkins
 * Author URI:        https://wooskins.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ws-gateway-for-fastspring
 * WC requires at least: 8.5
 * WC tested up to:   11.3
 *
 * @package WSGFS
 */

defined( 'ABSPATH' ) || exit;

define( 'WSGFS_VERSION', '1.0.0' );
define( 'WSGFS_FILE', __FILE__ );
define( 'WSGFS_DIR', plugin_dir_path( __FILE__ ) );
define( 'WSGFS_ID', 'ws_fastspring' );

/**
 * Declare compatibility with WooCommerce order storage (HPOS) and the Cart and Checkout blocks.
 */
function wsgfs_declare_compatibility() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', WSGFS_FILE, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', WSGFS_FILE, true );
	}
}
add_action( 'before_woocommerce_init', 'wsgfs_declare_compatibility' );

/**
 * Load the gateway once WooCommerce is loaded.
 */
function wsgfs_init() {
	if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
		return;
	}
	require_once WSGFS_DIR . 'includes/functions.php';
	require_once WSGFS_DIR . 'includes/class-wsgfs-api.php';
	require_once WSGFS_DIR . 'includes/class-wsgfs-gateway.php';
	require_once WSGFS_DIR . 'includes/class-wsgfs-webhook.php';

	add_filter( 'woocommerce_payment_gateways', 'wsgfs_add_gateway' );
	WSGFS_Webhook::init();
	add_action( 'template_redirect', 'wsgfs_handle_return' );
	add_action( 'woocommerce_thankyou_' . WSGFS_ID, 'wsgfs_thankyou_notice' );
	add_filter( 'plugin_action_links_' . plugin_basename( WSGFS_FILE ), 'wsgfs_action_links' );
}
add_action( 'plugins_loaded', 'wsgfs_init', 11 );

/**
 * Register the gateway class.
 *
 * @param string[] $gateways Gateway class names.
 * @return string[]
 */
function wsgfs_add_gateway( $gateways ) {
	$gateways[] = 'WSGFS_Gateway';
	return $gateways;
}

/**
 * Settings link on the Plugins screen.
 *
 * @param string[] $links Action links.
 * @return string[]
 */
function wsgfs_action_links( $links ) {
	$url = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=' . WSGFS_ID );
	array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'ws-gateway-for-fastspring' ) . '</a>' );
	return $links;
}

/**
 * Checkout block integration.
 */
function wsgfs_blocks_init() {
	if ( ! class_exists( 'Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
		return;
	}
	require_once WSGFS_DIR . 'includes/class-wsgfs-blocks.php';
	add_action(
		'woocommerce_blocks_payment_method_type_registration',
		function ( $registry ) {
			$registry->register( new WSGFS_Blocks() );
		}
	);
}
add_action( 'woocommerce_blocks_loaded', 'wsgfs_blocks_init' );
