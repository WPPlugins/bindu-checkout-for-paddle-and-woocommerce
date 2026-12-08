<?php
defined( 'ABSPATH' ) || exit;

/**
 * Receives Paddle webhooks and updates WooCommerce orders.
 */
class BPCF_Webhook {

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
		add_action( 'template_redirect', array( __CLASS__, 'sync_on_return' ), 5 );
	}

	public static function events() {
		return array(
			'transaction.completed',
			'transaction.paid',
			'transaction.payment_failed',
		);
	}

	public static function url( $mode ) {
		return rest_url( 'bindu-paddle/v1/webhook/' . ( 'sandbox' === $mode ? 'sandbox' : 'live' ) );
	}

	public static function register_route() {
		register_rest_route(
			'bindu-paddle/v1',
			'/webhook/(?P<mode>live|sandbox)',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	protected static function verify( $mode, $body, $header ) {
		$secret = trim( (string) BPCF_API::get( $mode . '_webhook_secret' ) );
		if ( '' === $secret || '' === $header ) {
			return false;
		}
		$ts = '';
		$h1 = array();
		foreach ( explode( ';', $header ) as $part ) {
			$kv = explode( '=', trim( $part ), 2 );
			if ( 2 !== count( $kv ) ) {
				continue;
			}
			if ( 'ts' === $kv[0] ) {
				$ts = $kv[1];
			} elseif ( 'h1' === $kv[0] ) {
				$h1[] = $kv[1];
			}
		}
		if ( '' === $ts || empty( $h1 ) || abs( time() - (int) $ts ) > 300 ) {
			return false;
		}
		$expected = hash_hmac( 'sha256', $ts . ':' . $body, $secret );
		foreach ( $h1 as $sig ) {
			if ( hash_equals( $expected, $sig ) ) {
				return true;
			}
		}
		return false;
	}

	/** Save the order total in the paid currency or the payout currency (setting), matching what Paddle really charged. */
	protected static function apply_totals( $order, $data ) {
		$t   = $data['details']['totals'] ?? array();
		$p   = $data['details']['payout_totals'] ?? array();
		$src = ( 'payout' === BPCF_API::get( 'order_currency', 'paid' ) && ! empty( $p['currency_code'] ) ) ? $p : $t;
		if ( empty( $src['currency_code'] ) || ! isset( $src['grand_total'] ) ) {
			return;
		}
		$cur   = strtoupper( $src['currency_code'] );
		$total = BPCF_API::from_minor( $src['grand_total'], $cur );
		if ( $order->get_currency() !== $cur || (float) $order->get_total() !== (float) $total ) {
			$order->add_order_note( sprintf( /* translators: 1: old total 2: new total */ __( 'Order total set to the Paddle amount: %1$s → %2$s %3$s.', 'bindu-checkout-for-paddle-and-woocommerce' ), $order->get_total(), $total, $cur ) );
			$order->set_currency( $cur );
			$order->set_total( $total );
		}
	}

	/** Orders started from the cart button have no billing details yet: take them from the Paddle customer. */
	protected static function fill_customer( $order, $data, $mode ) {
		if ( $order->get_billing_email() || empty( $data['customer_id'] ) ) {
			return;
		}
		$c = BPCF_API::request( 'GET', '/customers/' . rawurlencode( $data['customer_id'] ), null, $mode );
		if ( is_wp_error( $c ) || empty( $c['email'] ) ) {
			return;
		}
		$order->set_billing_email( sanitize_email( $c['email'] ) );
		if ( ! empty( $c['name'] ) ) {
			$parts = explode( ' ', trim( $c['name'] ), 2 );
			$order->set_billing_first_name( sanitize_text_field( $parts[0] ) );
			$order->set_billing_last_name( sanitize_text_field( $parts[1] ?? '' ) );
		}
		if ( ! $order->get_customer_id() ) {
			$user = get_user_by( 'email', $c['email'] );
			if ( $user ) {
				$order->set_customer_id( $user->ID );
			}
		}
		$order->save();
	}

	/**
	 * Marks the order paid from a Paddle transaction payload. Shared by the webhook and by the
	 * order-received page sync, so the result is identical whichever arrives first.
	 */
	public static function complete_order( $order, $data, $mode, $context = 'webhook' ) {
		$txn_id = $data['id'] ?? '';
		if ( ! $order->is_paid() ) {
			self::fill_customer( $order, $data, $mode );
			self::apply_totals( $order, $data );
			$order->payment_complete( $txn_id );
			$order->add_order_note( sprintf( /* translators: %s: transaction id */ __( 'Paddle payment confirmed (%s).', 'bindu-checkout-for-paddle-and-woocommerce' ), $txn_id ) );
		}
		BPCF_Order_Meta::store( $order, $data, $context );
	}

	/**
	 * Customer lands on the thank-you page right after paying, often before Paddle's webhook has arrived,
	 * which left the order "pending" and showed Pay / Cancel buttons. Ask Paddle directly instead.
	 */
	public static function sync_on_return() {
		if ( ! function_exists( 'is_wc_endpoint_url' ) || ! is_wc_endpoint_url( 'order-received' ) ) {
			return;
		}
		$order_id = absint( get_query_var( 'order-received' ) );
		$order    = $order_id ? wc_get_order( $order_id ) : false;
		if ( ! $order || 'bindu_paddle' !== $order->get_payment_method() || $order->is_paid() ) {
			return;
		}
		$key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! $key || ! hash_equals( $order->get_order_key(), $key ) ) {
			return;
		}
		$txn = $order->get_meta( '_bpc_transaction_id' );
		if ( ! $txn || ! $order->has_status( array( 'pending', 'on-hold', 'failed' ) ) ) {
			return;
		}
		$mode = $order->get_meta( '_bpc_mode' ) ? $order->get_meta( '_bpc_mode' ) : BPCF_API::mode();

		// Paddle can take a moment to flip the transaction to completed: try a few times.
		for ( $i = 0; $i < 4; $i++ ) {
			$tx = BPCF_API::request( 'GET', '/transactions/' . rawurlencode( $txn ), null, $mode );
			if ( ! is_wp_error( $tx ) && ! empty( $tx['status'] ) && in_array( $tx['status'], array( 'paid', 'completed' ), true ) ) {
				if ( ( $tx['custom_data']['order_id'] ?? '' ) == $order->get_id() ) { // phpcs:ignore WordPress.PHP.StrictComparisons
					self::complete_order( $order, $tx, $mode, 'return' );
				}
				return;
			}
			if ( is_wp_error( $tx ) || ( ! empty( $tx['status'] ) && ! in_array( $tx['status'], array( 'billed', 'ready' ), true ) ) ) {
				return; // Not paid and not going to be (canceled, past_due, error): leave the order alone.
			}
			sleep( 1 );
		}
	}

	public static function handle( WP_REST_Request $request ) {
		$mode   = $request['mode'];
		$body   = $request->get_body();
		$header = (string) $request->get_header( 'paddle-signature' );

		if ( ! self::verify( $mode, $body, $header ) ) {
			BPCF_Logger::log( 'error', 'webhook', 'Rejected a ' . $mode . ' webhook: invalid or missing signature (check the webhook secret key).' );
			return new WP_REST_Response( array( 'error' => 'invalid signature' ), 401 );
		}

		$event = json_decode( $body, true );
		$type  = $event['event_type'] ?? '';
		$data  = $event['data'] ?? array();
		BPCF_Logger::log( 'info', 'webhook', 'Received ' . $type . ' (' . ( $data['id'] ?? '' ) . ') in ' . $mode . ' mode' );
		if ( 0 !== strpos( $type, 'transaction.' ) ) {
			return new WP_REST_Response( array( 'ignored' => true ), 200 );
		}

		$order_id = isset( $data['custom_data']['order_id'] ) ? absint( $data['custom_data']['order_id'] ) : 0;
		$order    = $order_id ? wc_get_order( $order_id ) : false;
		$txn_id   = $data['id'] ?? '';

		// The transaction must belong to this order.
		if ( ! $order || ! $txn_id || $order->get_meta( '_bpc_transaction_id' ) !== $txn_id ) {
			return new WP_REST_Response( array( 'ignored' => true ), 200 );
		}

		if ( in_array( $type, array( 'transaction.completed', 'transaction.paid' ), true ) ) {
			self::complete_order( $order, $data, $mode, 'webhook' );
		} elseif ( 'transaction.payment_failed' === $type ) {
			if ( ! $order->is_paid() ) {
				$order->update_status( 'failed', __( 'Paddle payment failed.', 'bindu-checkout-for-paddle-and-woocommerce' ) );
			}
		}

		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}
}
