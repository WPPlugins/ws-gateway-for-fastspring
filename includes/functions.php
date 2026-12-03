<?php
/**
 * Helpers: settings, signing, logging, return page.
 *
 * @package WSGFS
 */

defined( 'ABSPATH' ) || exit;

/**
 * One gateway setting.
 *
 * @param string $key     Setting key.
 * @param string $default Value when empty.
 * @return string
 */
function wsgfs_opt( $key, $default = '' ) {
	$settings = get_option( 'woocommerce_' . WSGFS_ID . '_settings', array() );
	return isset( $settings[ $key ] ) && '' !== $settings[ $key ] ? (string) $settings[ $key ] : $default;
}

/**
 * Is test mode on?
 *
 * @return bool
 */
function wsgfs_test_mode() {
	return 'yes' === wsgfs_opt( 'test_mode' );
}

/**
 * Write to the WooCommerce log (WooCommerce > Status > Logs, source ws-gateway-for-fastspring) when logging is on.
 * Errors are always logged.
 *
 * @param string $message Message without personal data.
 * @param string $level   PSR log level.
 */
function wsgfs_log( $message, $level = 'info' ) {
	if ( 'error' !== $level && 'yes' !== wsgfs_opt( 'debug' ) ) {
		return;
	}
	if ( function_exists( 'wc_get_logger' ) ) {
		wc_get_logger()->log( $level, $message, array( 'source' => 'ws-gateway-for-fastspring' ) );
	}
}

/**
 * Amount with the store's number of decimals, as a number.
 *
 * @param float $amount Amount.
 * @return float
 */
function wsgfs_amount( $amount ) {
	return round( (float) $amount, wc_get_price_decimals() );
}

/**
 * Signature that binds a FastSpring order to one WooCommerce order, its key, total and currency.
 *
 * @param WC_Order $order    Order.
 * @param string   $total    Total sent to FastSpring (string with the store's decimals).
 * @param string   $currency Currency sent to FastSpring.
 * @return string
 */
function wsgfs_sign( WC_Order $order, $total, $currency ) {
	$data = $order->get_id() . '|' . $order->get_order_key() . '|' . $total . '|' . $currency;
	return substr( hash_hmac( 'sha256', $data, wp_salt( 'auth' ) . 'wsgfs' ), 0, 32 );
}

/**
 * Plain text for FastSpring display fields.
 *
 * @param string $text Text.
 * @param int    $max  Maximum length.
 * @return string
 */
function wsgfs_clean_text( $text, $max = 200 ) {
	$text = wp_strip_all_tags( html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' ) );
	$text = trim( preg_replace( '/\s+/', ' ', $text ) );
	return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max ) : substr( $text, 0, $max );
}

/**
 * URL to use as the redirect after purchase in FastSpring (optional).
 *
 * @return string
 */
function wsgfs_return_url() {
	return add_query_arg( 'wsgfs-return', '1', home_url( '/' ) );
}

/**
 * Webhook URL to enter in FastSpring.
 *
 * @return string
 */
function wsgfs_webhook_url() {
	return rest_url( 'ws-gateway-for-fastspring/v1/webhook' );
}

/**
 * Back from FastSpring: send the customer to the order-received page of the order they paid in this session.
 */
function wsgfs_handle_return() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect; the order comes from the session.
	if ( ! isset( $_GET['wsgfs-return'] ) ) {
		return;
	}
	$order_id = ( function_exists( 'WC' ) && WC()->session ) ? absint( WC()->session->get( 'wsgfs_order_id' ) ) : 0;
	$order    = $order_id ? wc_get_order( $order_id ) : false;
	if ( $order && WSGFS_ID === $order->get_payment_method() ) {
		wp_safe_redirect( $order->get_checkout_order_received_url() );
		exit;
	}
	wp_safe_redirect( is_user_logged_in() ? wc_get_account_endpoint_url( 'orders' ) : home_url( '/' ) );
	exit;
}

/**
 * On the order-received page: explain that the confirmation may take a moment.
 *
 * @param int $order_id Order ID.
 */
function wsgfs_thankyou_notice( $order_id ) {
	$order = wc_get_order( $order_id );
	if ( $order && ! $order->is_paid() && $order->has_status( array( 'pending', 'on-hold' ) ) ) {
		echo '<p class="wsgfs-pending">' . esc_html__( 'Thank you! FastSpring is confirming your payment. This usually takes less than a minute; you will receive an email when the order is confirmed.', 'ws-gateway-for-fastspring' ) . '</p>';
	}
}
