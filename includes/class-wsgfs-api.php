<?php
/**
 * FastSpring API client: checkout sessions and returns.
 *
 * @package WSGFS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Small client for the FastSpring API (HTTP Basic authentication with API credentials).
 */
class WSGFS_API {

	const BASE = 'https://api.fastspring.com/';

	/**
	 * Send a JSON request.
	 *
	 * @param string $path Path after the base URL.
	 * @param array  $body Request body.
	 * @return array|WP_Error Decoded response.
	 */
	public static function post( $path, array $body ) {
		$response = wp_remote_post(
			self::BASE . $path,
			array(
				'timeout' => 30,
				'headers' => array(
					// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic authentication.
					'Authorization' => 'Basic ' . base64_encode( wsgfs_opt( 'api_username' ) . ':' . wsgfs_opt( 'api_password' ) ),
					'Content-Type'  => 'application/json',
					'Accept'        => 'application/json',
				),
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $code >= 400 || ! is_array( $data ) ) {
			$message = is_array( $data ) && ! empty( $data['message'] ) ? sanitize_text_field( $data['message'] ) : '';
			/* translators: 1: HTTP status code, 2: error message */
			return new WP_Error( 'wsgfs_api', trim( sprintf( __( 'FastSpring returned HTTP %1$d. %2$s', 'ws-gateway-for-fastspring' ), $code, $message ) ) );
		}
		return $data;
	}

	/**
	 * Create a checkout session.
	 *
	 * @param array $body Session request.
	 * @return array|WP_Error Session (id, checkoutUrls...).
	 */
	public static function create_session( array $body ) {
		$path = implode( '/', array_map( 'rawurlencode', array_filter( explode( '/', wsgfs_opt( 'checkout_path' ) ), 'strlen' ) ) );
		return self::post( 'v2/checkouts/' . $path . '/sessions', $body );
	}

	/**
	 * Create a full or partial return (refund).
	 *
	 * @param string     $fs_order     FastSpring order ID.
	 * @param float|null $amount       Partial amount, or null for a full refund.
	 * @param string     $product_path Product path of the order item (partial refunds).
	 * @param string     $note         Note for the customer.
	 * @return string|WP_Error FastSpring return ID ('' if not given).
	 */
	public static function create_return( $fs_order, $amount, $product_path, $note ) {
		$return = array(
			'order'        => $fs_order,
			'reason'       => 'OTHER',
			'note'         => $note,
			'notification' => 'ORIGINAL',
			'refundType'   => null === $amount ? 'FULL' : 'PARTIAL',
		);
		if ( null !== $amount ) {
			$return['items'] = array(
				array(
					'product' => $product_path,
					'amount'  => (float) $amount,
				),
			);
		}
		$data = self::post( 'returns', array( 'returns' => array( $return ) ) );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$first = isset( $data['returns'][0] ) ? $data['returns'][0] : array();
		if ( ! $first || ( isset( $first['result'] ) && 'error' === $first['result'] ) || ! empty( $first['error'] ) ) {
			$errors = isset( $first['error'] ) && is_array( $first['error'] ) ? implode( ' ', array_map( 'sanitize_text_field', $first['error'] ) ) : '';
			return new WP_Error( 'wsgfs_refund', '' !== $errors ? $errors : __( 'FastSpring did not accept the refund.', 'ws-gateway-for-fastspring' ) );
		}
		return isset( $first['return'] ) ? sanitize_text_field( (string) $first['return'] ) : '';
	}
}
