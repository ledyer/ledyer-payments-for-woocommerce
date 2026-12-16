<?php //phpcs:ignore -- PCR-4 compliant
/**
 * Class AJAX.
 *
 * AJAX endpoints.
 */

namespace Krokedil\Ledyer\Payments;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class AJAX
 */
class AJAX {

	/**
	 * AJAX constructor.
	 */
	public function __construct() {
		$ajax_events = array(
			'ledyer_payments_wc_log_js'        => true,
			'ledyer_payments_create_order'     => true,
			'ledyer_payments_pending_payment'  => true,
			'ledyer_payments_can_make_payment' => true,
		);
		foreach ( $ajax_events as $ajax_event => $nopriv ) {
			add_action( 'wp_ajax_woocommerce_' . $ajax_event, array( $this, $ajax_event ) );
			if ( $nopriv ) {
				add_action( 'wp_ajax_nopriv_woocommerce_' . $ajax_event, array( $this, $ajax_event ) );
				add_action( 'wc_ajax_' . $ajax_event, array( $this, $ajax_event ) );
			}
		}
	}

	/**
	 * Logs messages from the JavaScript to the server log.
	 *
	 * @return void
	 */
	public static function ledyer_payments_wc_log_js() {
		check_ajax_referer( 'ledyer_payments_wc_log_js', 'nonce' );

		// Get the content size of the request.
		$post_size = (int) $_SERVER['CONTENT_LENGTH'] ?? 0;

		// If the post data is too long, log an error message and return.
		if ( $post_size > 1024 ) {
			Ledyer_Payments()->logger()->log( '[AJAX]: Message too long and cannot be logged.', 'error' );
			wp_send_json_success(); // Return success to not stop anything in the frontend if this happens.
		}

		$posted_message = filter_input( INPUT_POST, 'message', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
		$message        = '[AJAX]: ' . sanitize_text_field( $posted_message );
		$prefix         = sanitize_text_field( filter_input( INPUT_POST, 'reference', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );
		$level          = sanitize_text_field( filter_input( INPUT_POST, 'level', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) ) ?? 'notice';

		if ( ! empty( $message ) ) {
			Ledyer_Payments()->logger()->log( $message, $level, array( 'prefix' => $prefix ) );
		}

		wp_send_json_success();
	}

	/**
	 * Whether Ledyer can be used for the current cart, for the checkout block's canMakePayment().
	 *
	 * Like the classic checkout, Ledyer is only offered if the Ledyer session returns payment categories. Creating or
	 * updating the session here also means it is usually up to date when the order is placed.
	 *
	 * @return void
	 */
	public static function ledyer_payments_can_make_payment() {
		check_ajax_referer( 'ledyer_payments_can_make_payment', 'nonce' );

		if ( ! isset( WC()->cart ) || WC()->cart->is_empty() ) {
			wp_send_json_success( array( 'available' => false ) );
		}

		WC()->cart->calculate_totals();
		$session = Ledyer_Payments()->session()->get_session( false, true );

		// Any notice queued while creating the session would otherwise show on the customer's next page.
		wc_clear_notices();

		$categories = is_wp_error( $session ) || empty( $session ) ? array() : Ledyer_Payments()->session()->get_payment_categories();
		$categories = apply_filters( 'ledyer_payments_available_payment_categories', $categories );
		$categories = is_array( $categories ) ? $categories : array();

		wp_send_json_success(
			array(
				'available'  => ! empty( $categories ),
				// Shown by the block like in the classic checkout: the label and logo of a single category, or each category's description.
				'categories' => array_values(
					array_map(
						function ( $category ) {
							return array(
								'type'        => sanitize_key( $category['type'] ?? '' ),
								'name'        => wp_strip_all_tags( $category['name'] ?? '' ),
								'description' => wp_strip_all_tags( $category['description'] ?? '' ),
								'logo'        => esc_url_raw( $category['assets']['urls']['logo'] ?? '' ),
							);
						},
						$categories
					)
				),
				// The block script compares this with the country it asked for, since the customer's address may not have reached the server yet.
				'country'    => WC()->customer ? WC()->customer->get_billing_country() : '',
			)
		);
	}

	/**
	 * Acknowledges the Ledyer order.
	 *
	 * @return void
	 */
	public static function ledyer_payments_create_order() {
		check_ajax_referer( 'ledyer_payments_create_order', 'nonce' );

		$auth_token = filter_input( INPUT_POST, 'auth_token', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
		$order_key  = filter_input( INPUT_POST, 'order_key', FILTER_SANITIZE_FULL_SPECIAL_CHARS );

		if ( empty( $auth_token ) || empty( $order_key ) ) {
			wp_send_json_error( 'Missing params. Received: ' . wp_json_encode( $auth_token, $order_key ) );
		}

		$order_id = wc_get_order_id_by_order_key( $order_key );
		$context  = array(
			'function'  => __FUNCTION__,
			'order_id'  => $order_id,
			'order_key' => $order_key,
		);

		$order = wc_get_order( $order_id );
		if ( empty( $order ) ) {
			Ledyer_Payments()->logger()->error( '[AJAX]: Order not found', $context );
			wp_send_json_error( 'Order not found' );
		}

		$redirect_to = add_query_arg(
			array(
				'gateway' => 'ledyer_payments',
				'key'     => $order_key,
			),
			$order->get_checkout_order_received_url()
		);

		$result = Ledyer_Payments()->api()->create_order( $order_id, $auth_token );
		if ( is_wp_error( $result ) ) {
			Ledyer_Payments()->logger()->error( "[AJAX]: Create order failed: {$result->get_error_message()}", $context );

			// The payment is already authorized, so send the customer to the thankyou page, which retries creating the Ledyer order. Showing an error here would invite a second purchase.
			// Drop the error notice queued by the API class too, or it is shown on the customer's next page.
			wc_clear_notices();
			wp_send_json_error( array( 'location' => $redirect_to ) );
		}

		$payment_id = $result['orderId'] ?? null;
		$context    = array(
			'function'   => __FUNCTION__,
			'order_id'   => $order_id,
			'order_key'  => $order_key,
			'payment_id' => $payment_id,
		);

		// If this fails, the request holding the lock is confirming the order, which saves the payment ID itself.
		Ledyer_Payments()->gateway()->save_payment_id( $order_id, $payment_id, $context );
		Ledyer_Payments()->logger()->debug( '[AJAX]: Successfully placed order with Ledyer, sending redirect URL to: ' . $redirect_to, $context );

		wp_send_json_success( array( 'location' => $redirect_to ) );
	}

	/**
	 * Handles payments awaiting signatory.
	 *
	 * @return void
	 */
	public static function ledyer_payments_pending_payment() {
		check_ajax_referer( 'ledyer_payments_pending_payment', 'nonce' );

		$order_key = filter_input( INPUT_POST, 'order_key', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
		if ( empty( $order_key ) ) {
			wp_send_json_error( 'Missing params. Received: ' . wp_json_encode( $order_key ) );
		}

		$order_id = wc_get_order_id_by_order_key( $order_key );
		$context  = array(
			'function'  => __FUNCTION__,
			'order_id'  => $order_id,
			'order_key' => $order_key,
		);

		$order = wc_get_order( $order_id );
		if ( empty( $order ) ) {
			Ledyer_Payments()->logger()->error( '[AJAX]: Order not found', $context );
			wp_send_json_error( 'Order not found' );
		}

		$redirect_to = add_query_arg(
			array(
				'gateway' => 'ledyer_payments',
				'key'     => $order_key,
			),
			$order->get_checkout_order_received_url()
		);

		$context = array(
			'function'  => __FUNCTION__,
			'order_id'  => $order_id,
			'order_key' => $order_key,
		);
		Ledyer_Payments()->logger()->debug( '[AJAX]: Successfully placed order with Ledyer, sending redirect URL to: ' . $redirect_to, $context );

		wp_send_json_success( array( 'location' => $redirect_to ) );
	}
}
