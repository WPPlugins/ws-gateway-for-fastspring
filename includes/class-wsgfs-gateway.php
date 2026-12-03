<?php
/**
 * The payment gateway.
 *
 * @package WSGFS
 */

defined( 'ABSPATH' ) || exit;

/**
 * FastSpring hosted web checkout.
 *
 * At checkout the plugin creates a FastSpring session on the server: one line with the WooCommerce order total as a
 * custom price, the customer's contact details and signed order tags. The customer pays on FastSpring's web checkout
 * and the signed order.completed webhook completes the WooCommerce order.
 */
class WSGFS_Gateway extends WC_Payment_Gateway {

	/**
	 * Set up the gateway.
	 */
	public function __construct() {
		$this->id                 = WSGFS_ID;
		$this->method_title       = __( 'FastSpring', 'ws-gateway-for-fastspring' );
		$this->method_description = __( 'Customers pay on FastSpring\'s secure web checkout (cards, PayPal, Apple Pay, Google Pay and local payment methods). FastSpring is the merchant of record: it charges sales tax or VAT, sends the receipt and pays you out. Its signed webhook updates the WooCommerce order.', 'ws-gateway-for-fastspring' );
		$this->has_fields         = false;
		$this->supports           = array( 'products', 'refunds' );
		$this->init_form_fields();
		$this->init_settings();
		$this->title       = $this->get_option( 'title' );
		$this->description = $this->get_option( 'description' );
		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	/**
	 * Settings fields.
	 */
	public function init_form_fields() {
		$this->form_fields = array(
			'enabled'          => array(
				'title'   => __( 'Enable', 'ws-gateway-for-fastspring' ),
				'type'    => 'checkbox',
				'label'   => __( 'Enable FastSpring', 'ws-gateway-for-fastspring' ),
				'default' => 'no',
			),
			'title'            => array(
				'title'       => __( 'Title', 'ws-gateway-for-fastspring' ),
				'type'        => 'safe_text',
				'description' => __( 'Shown to customers at checkout.', 'ws-gateway-for-fastspring' ),
				'default'     => __( 'Card, PayPal or local payment', 'ws-gateway-for-fastspring' ),
				'desc_tip'    => true,
			),
			'description'      => array(
				'title'   => __( 'Description', 'ws-gateway-for-fastspring' ),
				'type'    => 'textarea',
				'default' => __( 'You will complete your payment on the secure checkout of FastSpring, our payment partner, who also sends your receipt.', 'ws-gateway-for-fastspring' ),
			),
			'store_section'    => array(
				'title'       => __( 'Store', 'ws-gateway-for-fastspring' ),
				'type'        => 'title',
				'description' => __( 'In the FastSpring app create one product for your store (for example "store-order"). Each WooCommerce order is sold as that product with the order total as its price and the order items as its name.', 'ws-gateway-for-fastspring' ),
			),
			'checkout_path'    => array(
				'title'       => __( 'Checkout path', 'ws-gateway-for-fastspring' ),
				'type'        => 'text',
				'description' => __( 'Your store ID and checkout ID, for example yourstore/main (FastSpring app > Checkouts).', 'ws-gateway-for-fastspring' ),
			),
			'product_path'     => array(
				'title'       => __( 'Product path', 'ws-gateway-for-fastspring' ),
				'type'        => 'text',
				'description' => __( 'The path of the product used for store orders, for example store-order.', 'ws-gateway-for-fastspring' ),
			),
			'api_username'     => array(
				'title'       => __( 'API username', 'ws-gateway-for-fastspring' ),
				'type'        => 'text',
				'description' => __( 'FastSpring app > Developer Tools > APIs > API Credentials.', 'ws-gateway-for-fastspring' ),
			),
			'api_password'     => array(
				'title' => __( 'API password', 'ws-gateway-for-fastspring' ),
				'type'  => 'password',
			),
			'webhook_section'  => array(
				'title' => __( 'Webhook', 'ws-gateway-for-fastspring' ),
				'type'  => 'title',
			),
			'webhook_secret'   => array(
				'title'       => __( 'HMAC SHA256 secret', 'ws-gateway-for-fastspring' ),
				'type'        => 'password',
				'description' => __( 'Enter the same secret in the webhook URL settings in FastSpring. Every webhook is checked with it.', 'ws-gateway-for-fastspring' ),
			),
			'test_section'     => array(
				'title' => __( 'Testing', 'ws-gateway-for-fastspring' ),
				'type'  => 'title',
			),
			'test_mode'        => array(
				'title'       => __( 'Test mode', 'ws-gateway-for-fastspring' ),
				'type'        => 'checkbox',
				'label'       => __( 'Create test sessions and accept test orders', 'ws-gateway-for-fastspring' ),
				'default'     => 'no',
				'description' => __( 'While this is on, every customer pays with FastSpring test cards and no money is taken. Turn it off before you go live.', 'ws-gateway-for-fastspring' ),
			),
			'debug'            => array(
				'title'       => __( 'Debug log', 'ws-gateway-for-fastspring' ),
				'type'        => 'checkbox',
				'label'       => __( 'Log webhook events', 'ws-gateway-for-fastspring' ),
				'default'     => 'no',
				/* translators: %s: WooCommerce > Status > Logs */
				'description' => sprintf( __( 'Logs go to %s (no card data or keys are logged).', 'ws-gateway-for-fastspring' ), '<strong>WooCommerce &gt; Status &gt; Logs</strong>' ),
			),
		);
	}

	/**
	 * Problems with the settings, as sentences that say how to fix them.
	 *
	 * @return string[]
	 */
	public function config_errors() {
		$errors = array();
		if ( ! preg_match( '#^[A-Za-z0-9._-]+/[A-Za-z0-9._-]+$#', wsgfs_opt( 'checkout_path' ) ) ) {
			$errors[] = __( 'Enter the checkout path as store ID / checkout ID, for example yourstore/main.', 'ws-gateway-for-fastspring' );
		}
		if ( ! preg_match( '#^[A-Za-z0-9._-]+$#', wsgfs_opt( 'product_path' ) ) ) {
			$errors[] = __( 'Enter the path of the FastSpring product used for store orders.', 'ws-gateway-for-fastspring' );
		}
		if ( '' === wsgfs_opt( 'api_username' ) || '' === wsgfs_opt( 'api_password' ) ) {
			$errors[] = __( 'Enter your FastSpring API username and password: they are needed to create checkout sessions with your order totals.', 'ws-gateway-for-fastspring' );
		}
		if ( '' === wsgfs_opt( 'webhook_secret' ) ) {
			$errors[] = __( 'Enter the webhook HMAC SHA256 secret, or orders will never be marked paid.', 'ws-gateway-for-fastspring' );
		}
		return $errors;
	}

	/**
	 * Available only when it is fully set up.
	 *
	 * @return bool
	 */
	public function is_available() {
		return parent::is_available() && ! $this->config_errors();
	}

	/**
	 * Settings page: the fields, then the URLs to copy into FastSpring and any setup problems.
	 */
	public function admin_options() {
		parent::admin_options();
		$errors = 'yes' === $this->get_option( 'enabled' ) ? $this->config_errors() : array();
		echo '<h3>' . esc_html__( 'Copy into FastSpring', 'ws-gateway-for-fastspring' ) . '</h3>';
		echo '<table class="form-table"><tr><th scope="row">' . esc_html__( 'Webhook URL', 'ws-gateway-for-fastspring' ) . '</th><td><code>' . esc_html( wsgfs_webhook_url() ) . '</code><p class="description">' . esc_html__( 'Developer Tools > Webhooks: add this URL with your HMAC SHA256 secret, and select order.completed, order.failed, order.canceled, order.payment.pending, return.created and chargeback.created. Get webhooks from live and test orders.', 'ws-gateway-for-fastspring' ) . '</p></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Redirect after purchase', 'ws-gateway-for-fastspring' ) . '</th><td><code>' . esc_html( wsgfs_return_url() ) . '</code><p class="description">' . esc_html__( 'Optional: if your checkout redirects buyers after purchase, use this address. It opens their WooCommerce order page.', 'ws-gateway-for-fastspring' ) . '</p></td></tr></table>';
		foreach ( $errors as $error ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $error ) . '</p></div>';
		}
	}

	/**
	 * Session request for an order.
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	public function session_request( WC_Order $order ) {
		$total    = wsgfs_amount( $order->get_total() );
		$total_s  = number_format( $total, wc_get_price_decimals(), '.', '' );
		$currency = $order->get_currency();
		$names    = array();
		foreach ( $order->get_items() as $item ) {
			$names[] = $item->get_quantity() > 1 ? $item->get_quantity() . ' x ' . $item->get_name() : $item->get_name();
		}
		/* translators: 1: store name, 2: order number */
		$display = sprintf( __( '%1$s order %2$s', 'ws-gateway-for-fastspring' ), wsgfs_clean_text( get_bloginfo( 'name' ), 60 ), $order->get_order_number() );
		$lang    = substr( get_locale(), 0, 2 );
		$request = array(
			'locale'    => $lang,
			'live'      => ! wsgfs_test_mode(),
			'customer'  => array(
				'externalAccountId' => $order->get_customer_id() ? 'wc-' . $order->get_customer_id() : '',
				'billToContact'     => array_filter(
					array(
						'email'       => $order->get_billing_email(),
						'firstName'   => $order->get_billing_first_name(),
						'lastName'    => $order->get_billing_last_name(),
						'company'     => $order->get_billing_company(),
						'phoneNumber' => $order->get_billing_phone(),
					),
					'strlen'
				),
			),
			'orderTags' => array(
				'wc_order' => (string) $order->get_id(),
				'wc_sig'   => wsgfs_sign( $order, $total_s, $currency ),
				'wc_site'  => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
			),
			'cart'      => array(
				'lineItems' => array(
					array(
						'productPath'  => wsgfs_opt( 'product_path' ),
						'quantity'     => 1,
						'descriptions' => array(
							'display' => array( 'en' => wsgfs_clean_text( $display, 100 ) ),
							'summary' => array( 'en' => wsgfs_clean_text( implode( ', ', $names ), 250 ) ),
						),
						'customPrice'  => array(
							'unitPrice' => array( $currency => $total ),
						),
					),
				),
			),
		);
		if ( '' === $request['customer']['externalAccountId'] ) {
			unset( $request['customer']['externalAccountId'] );
		}
		if ( $order->get_billing_country() ) {
			$request['country'] = $order->get_billing_country();
		}
		$order->update_meta_data( '_wsgfs_total', $total_s );
		$order->update_meta_data( '_wsgfs_currency', $currency );
		/**
		 * Filter the FastSpring session request for an order.
		 *
		 * @param array    $request Session request (FastSpring Sessions API).
		 * @param WC_Order $order   Order.
		 */
		return apply_filters( 'wsgfs_session_request', $request, $order );
	}

	/**
	 * Create the session and send the customer to FastSpring.
	 *
	 * @param int $order_id Order ID.
	 * @return array
	 */
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return array( 'result' => 'failure' );
		}
		$session = WSGFS_API::create_session( $this->session_request( $order ) );
		$url     = is_array( $session ) && ! empty( $session['checkoutUrls']['webcheckoutUrl'] ) ? (string) $session['checkoutUrls']['webcheckoutUrl'] : '';
		if ( '' === $url || 0 !== strpos( $url, 'https://' ) ) {
			wsgfs_log( 'Could not create a FastSpring session for order ' . $order_id . ': ' . ( is_wp_error( $session ) ? $session->get_error_message() : 'no checkout URL' ), 'error' );
			wc_add_notice( __( 'This payment method is not available right now. Please choose another one or contact us.', 'ws-gateway-for-fastspring' ), 'error' );
			return array( 'result' => 'failure' );
		}
		$order->update_meta_data( '_wsgfs_session', sanitize_text_field( isset( $session['id'] ) ? $session['id'] : '' ) );
		$order->update_status( 'pending', __( 'Customer sent to the FastSpring checkout.', 'ws-gateway-for-fastspring' ) );
		if ( WC()->session ) {
			WC()->session->set( 'wsgfs_order_id', $order->get_id() );
		}
		return array(
			'result'   => 'success',
			'redirect' => $url,
		);
	}

	/**
	 * Refund through the FastSpring Returns API.
	 *
	 * @param int        $order_id Order ID.
	 * @param float|null $amount   Amount.
	 * @param string     $reason   Reason.
	 * @return bool|WP_Error
	 */
	public function process_refund( $order_id, $amount = null, $reason = '' ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || ! $order->get_transaction_id() ) {
			return new WP_Error( 'wsgfs_refund', __( 'This order has no FastSpring order ID yet.', 'ws-gateway-for-fastspring' ) );
		}
		$amount = null === $amount ? (float) $order->get_total() : (float) $amount;
		if ( $amount <= 0 ) {
			return new WP_Error( 'wsgfs_refund', __( 'Enter a refund amount greater than zero.', 'ws-gateway-for-fastspring' ) );
		}
		$note = '' !== $reason ? $reason : __( 'Refund from the store', 'ws-gateway-for-fastspring' );
		// The refund being processed is already counted in get_total_refunded().
		$full    = abs( (float) $order->get_total() - (float) $order->get_total_refunded() ) < 0.005 && abs( $amount - (float) $order->get_total() ) < 0.005;
		$product = (string) $order->get_meta( '_wsgfs_product' );
		$result  = WSGFS_API::create_return( $order->get_transaction_id(), $full ? null : $amount, '' !== $product ? $product : wsgfs_opt( 'product_path' ), $note );
		if ( is_wp_error( $result ) ) {
			wsgfs_log( 'Refund for order ' . $order_id . ' failed: ' . $result->get_error_message(), 'error' );
			return $result;
		}
		// Remember the return, so its return.created webhook does not record the refund a second time.
		$returns   = array_filter( (array) $order->get_meta( '_wsgfs_returns' ) );
		$returns[] = '' !== $result ? $result : 'api-' . time();
		$order->update_meta_data( '_wsgfs_returns', array_slice( $returns, -50 ) );
		$order->save();
		$order->add_order_note(
			/* translators: %s: amount */
			sprintf( __( 'Refund of %s sent to FastSpring.', 'ws-gateway-for-fastspring' ), wp_strip_all_tags( wc_price( $amount, array( 'currency' => $order->get_currency() ) ) ) )
		);
		return true;
	}
}
