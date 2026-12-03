<?php
/**
 * FastSpring server webhooks.
 *
 * @package WSGFS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Receives, verifies and applies FastSpring webhooks.
 */
class WSGFS_Webhook {

	/**
	 * Hook the REST route.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
	}

	/**
	 * POST /wp-json/ws-gateway-for-fastspring/v1/webhook
	 */
	public static function register_route() {
		register_rest_route(
			'ws-gateway-for-fastspring/v1',
			'/webhook',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'receive' ),
				// Public by design: every request is authenticated by the X-FS-Signature HMAC in verify().
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Check X-FS-Signature: base64 of the HMAC-SHA256 of the raw body with the webhook secret.
	 *
	 * @param string $body      Raw request body.
	 * @param string $signature Header value.
	 * @return bool
	 */
	public static function verify( $body, $signature ) {
		$secret = wsgfs_opt( 'webhook_secret' );
		if ( '' === $secret || '' === (string) $signature ) {
			return false;
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- FastSpring sends the HMAC in Base64.
		return hash_equals( base64_encode( hash_hmac( 'sha256', (string) $body, $secret, true ) ), trim( (string) $signature ) );
	}

	/**
	 * REST callback.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function receive( WP_REST_Request $request ) {
		$body = $request->get_body();
		if ( ! self::verify( $body, $request->get_header( 'x_fs_signature' ) ) ) {
			wsgfs_log( 'Webhook rejected: invalid or missing X-FS-Signature.', 'error' );
			return new WP_REST_Response( array( 'error' => 'invalid signature' ), 401 );
		}
		$payload = json_decode( $body, true );
		$events  = is_array( $payload ) && isset( $payload['events'] ) && is_array( $payload['events'] ) ? $payload['events'] : array();
		$results = array();
		foreach ( $events as $event ) {
			if ( ! is_array( $event ) ) {
				continue;
			}
			$type      = isset( $event['type'] ) ? sanitize_text_field( $event['type'] ) : '';
			$result    = self::handle( $event );
			$results[] = $type . ': ' . $result;
			wsgfs_log( sprintf( 'Webhook %s (event %s): %s', $type, isset( $event['id'] ) ? sanitize_text_field( $event['id'] ) : '-', $result ) );
		}
		// 200 marks the events processed; retrying cannot fix an event this site rejected.
		return new WP_REST_Response( array( 'results' => $results ), 200 );
	}

	/**
	 * Order tags of an event's data (orderTags or tags).
	 *
	 * @param array $data Event data.
	 * @return array
	 */
	public static function tags( array $data ) {
		foreach ( array( 'tags', 'orderTags' ) as $key ) {
			if ( ! empty( $data[ $key ] ) && is_array( $data[ $key ] ) ) {
				return $data[ $key ];
			}
		}
		return array();
	}

	/**
	 * Find the WooCommerce order of an event.
	 *
	 * @param array $data Event data.
	 * @return WC_Order|WP_Error|null Null when the event is for another shop.
	 */
	public static function find_order( array $data ) {
		$tags = self::tags( $data );
		if ( ! empty( $tags['wc_order'] ) ) {
			$order = wc_get_order( absint( $tags['wc_order'] ) );
			if ( ! $order || WSGFS_ID !== $order->get_payment_method() ) {
				return null;
			}
			$total    = (string) $order->get_meta( '_wsgfs_total' );
			$currency = (string) $order->get_meta( '_wsgfs_currency' );
			$sig      = isset( $tags['wc_sig'] ) ? (string) $tags['wc_sig'] : '';
			if ( '' === $total || '' === $sig || ! hash_equals( wsgfs_sign( $order, $total, $currency ), $sig ) ) {
				return new WP_Error( 'wsgfs_sig', 'order tag signature does not match' );
			}
			return $order;
		}
		// Returns and chargebacks name the original FastSpring order.
		$ids = array();
		if ( ! empty( $data['original']['id'] ) ) {
			$ids[] = $data['original']['id'];
		}
		if ( ! empty( $data['order'] ) && is_string( $data['order'] ) ) {
			$ids[] = $data['order'];
		}
		if ( ! empty( $data['id'] ) && is_string( $data['id'] ) ) {
			$ids[] = $data['id'];
		}
		foreach ( array_unique( array_map( 'sanitize_text_field', $ids ) ) as $id ) {
			$orders = wc_get_orders(
				array(
					'transaction_id' => $id,
					'payment_method' => WSGFS_ID,
					'limit'          => 1,
				)
			);
			if ( $orders ) {
				return $orders[0];
			}
		}
		return null;
	}

	/**
	 * Apply one verified event.
	 *
	 * @param array $event Event (id, type, live, data).
	 * @return string Short result for the log.
	 */
	public static function handle( array $event ) {
		$type  = isset( $event['type'] ) ? sanitize_text_field( $event['type'] ) : '';
		$data  = isset( $event['data'] ) && is_array( $event['data'] ) ? $event['data'] : array();
		$order = self::find_order( $data );
		if ( is_wp_error( $order ) ) {
			return 'rejected: ' . $order->get_error_message();
		}
		if ( ! $order ) {
			return 'ignored: no matching order';
		}
		$live = isset( $event['live'] ) ? (bool) $event['live'] : ( isset( $data['live'] ) ? (bool) $data['live'] : true );
		if ( ! $live && ! wsgfs_test_mode() ) {
			$order->add_order_note( __( 'FastSpring test order ignored because test mode is off.', 'ws-gateway-for-fastspring' ) );
			return 'rejected: test order while test mode is off';
		}
		$fs_id  = isset( $data['id'] ) && is_string( $data['id'] ) ? sanitize_text_field( $data['id'] ) : '';
		$result = 'no action for ' . $type;

		switch ( $type ) {
			case 'order.completed':
				if ( ! $order->is_paid() ) {
					if ( ! empty( $data['reference'] ) ) {
						$order->update_meta_data( '_wsgfs_reference', sanitize_text_field( $data['reference'] ) );
					}
					if ( ! empty( $data['items'][0]['product'] ) ) {
						$order->update_meta_data( '_wsgfs_product', sanitize_text_field( $data['items'][0]['product'] ) );
					}
					$order->payment_complete( $fs_id );
					$total = isset( $data['totalDisplay'] ) ? sanitize_text_field( $data['totalDisplay'] ) : '';
					$order->add_order_note(
						sprintf(
							/* translators: 1: FastSpring order reference, 2: total, 3: " (test)" or empty */
							__( 'FastSpring payment received: order %1$s, %2$s%3$s.', 'ws-gateway-for-fastspring' ),
							isset( $data['reference'] ) ? sanitize_text_field( $data['reference'] ) : $fs_id,
							'' !== $total ? $total : '-',
							$live ? '' : __( ' (test)', 'ws-gateway-for-fastspring' )
						)
					);
				}
				$result = 'paid';
				break;
			case 'order.payment.pending':
				if ( $order->has_status( 'pending' ) ) {
					$order->update_status( 'on-hold', __( 'FastSpring is waiting for the payment (for example a bank transfer or invoice).', 'ws-gateway-for-fastspring' ) );
				}
				$result = 'on hold';
				break;
			case 'order.failed':
			case 'order.canceled':
				if ( ! $order->is_paid() ) {
					/* translators: %s: event type */
					$order->update_status( 'failed', sprintf( __( 'FastSpring: %s.', 'ws-gateway-for-fastspring' ), $type ) );
				}
				$result = 'failed';
				break;
			case 'return.created':
				$result = self::apply_return( $order, $data );
				break;
			case 'chargeback.created':
				if ( ! $order->has_status( 'refunded' ) ) {
					$order->update_status( 'refunded', __( 'FastSpring: a chargeback was filed against this order.', 'ws-gateway-for-fastspring' ) );
				}
				$result = 'charged back';
				break;
		}

		/**
		 * Fires after a verified FastSpring webhook event for a WooCommerce order, for every event type
		 * (including subscription events this plugin does not handle itself).
		 *
		 * @param string   $type  Event type, for example order.completed.
		 * @param WC_Order $order Order.
		 * @param array    $event The whole event (id, type, live, data).
		 */
		do_action( 'wsgfs_webhook', $type, $order, $event );
		return $result;
	}

	/**
	 * A return (refund) made in FastSpring: record it in WooCommerce unless the store made it from WooCommerce.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $data  Return data.
	 * @return string
	 */
	public static function apply_return( WC_Order $order, array $data ) {
		$return_id = isset( $data['return'] ) ? sanitize_text_field( (string) $data['return'] ) : ( isset( $data['id'] ) ? sanitize_text_field( (string) $data['id'] ) : '' );
		$known     = array_filter( (array) $order->get_meta( '_wsgfs_returns' ) );
		if ( '' !== $return_id && in_array( $return_id, $known, true ) ) {
			return 'return already recorded';
		}
		$amount    = isset( $data['totalReturn'] ) ? (float) $data['totalReturn'] : 0.0;
		$remaining = (float) $order->get_total() - (float) $order->get_total_refunded();
		$known[]   = '' !== $return_id ? $return_id : 'webhook-' . time();
		$order->update_meta_data( '_wsgfs_returns', array_slice( $known, -50 ) );
		$order->save();
		if ( $remaining <= 0.005 ) {
			return 'order already fully refunded';
		}
		if ( $amount <= 0 || $amount >= $remaining - 0.005 ) {
			// WooCommerce records a refund for the remaining amount when the status becomes Refunded.
			/* translators: %s: FastSpring return reference */
			$order->update_status( 'refunded', sprintf( __( 'Refunded in FastSpring (%s).', 'ws-gateway-for-fastspring' ), isset( $data['reference'] ) ? sanitize_text_field( $data['reference'] ) : $return_id ) );
			return 'refunded';
		}
		$refund = wc_create_refund(
			array(
				'order_id'       => $order->get_id(),
				'amount'         => wc_format_decimal( $amount, wc_get_price_decimals() ),
				/* translators: %s: FastSpring return reference */
				'reason'         => sprintf( __( 'Partial refund made in FastSpring (%s).', 'ws-gateway-for-fastspring' ), isset( $data['reference'] ) ? sanitize_text_field( $data['reference'] ) : $return_id ),
				'refund_payment' => false,
			)
		);
		return is_wp_error( $refund ) ? 'partial refund not recorded: ' . $refund->get_error_message() : 'partial refund recorded';
	}
}
