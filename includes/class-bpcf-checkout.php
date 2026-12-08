<?php
defined( 'ABSPATH' ) || exit;

/**
 * Builds Paddle transaction items and renders the Paddle.js payment page.
 */
class BPCF_Checkout {

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render_pay_page' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'front_assets' ) );
		add_action( 'woocommerce_proceed_to_checkout', array( __CLASS__, 'cart_button' ), 25 );
		add_action( 'woocommerce_after_checkout_form', array( __CLASS__, 'inline_container' ) );
		add_filter( 'render_block_woocommerce/proceed-to-checkout-block', array( __CLASS__, 'cart_button_block' ) );
		add_action( 'wc_ajax_bpcf_buy_now', array( __CLASS__, 'ajax_buy_now' ) );
		// Runs after WooCommerce Blocks has called the gateway's process_payment() (priority 999).
		add_action( 'woocommerce_rest_checkout_process_payment_with_context', array( __CLASS__, 'blocks_payment_details' ), 1000, 2 );
	}

	/** Registers the script that opens the Paddle overlay (shared by the cart button, classic checkout, blocks, ?_ptxn links). */
	public static function register_paddle_script() {
		if ( wp_script_is( 'bpcf-paddle', 'registered' ) ) {
			return;
		}
		$mode    = BPCF_API::mode();
		$gateway = BPCF_API::settings();
		wp_register_script( 'bpcf-paddle', BPCF_URL . 'assets/paddle-open.js', array( 'jquery' ), BPCF_VERSION, true );
		wp_localize_script(
			'bpcf-paddle',
			'bpcfPaddle',
			array(
				'env'     => $mode,
				'token'   => BPCF_API::client_token( $mode ),
				'theme'    => $gateway['checkout_theme'] ?? 'light',
				'variant'  => $gateway['checkout_variant'] ?? 'one-page',
				'discount' => 'yes' === ( $gateway['discount_field'] ?? 'no' ),
				'type'     => $gateway['checkout_type'] ?? 'overlay',
				'tpl'      => trim( str_replace( 'bpcf-tpl-', '', self::tpl_class() ) ),
			)
		);
	}

	public static function front_assets() {
		if ( ! BPCF_Gateway::ready() ) {
			return;
		}

		// Paddle "payment link" (?_ptxn=txn_...): open the checkout for that transaction.
		if ( ! empty( $_GET['_ptxn'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$txn = sanitize_text_field( wp_unslash( $_GET['_ptxn'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
			if ( preg_match( '/^txn_[a-z0-9]+$/i', $txn ) ) {
				self::register_paddle_script();
				wp_enqueue_script( 'bpcf-paddle' );
				wp_add_inline_script( 'bpcf-paddle', 'window.BPCFPaddle&&window.BPCFPaddle.open(' . wp_json_encode( $txn ) . ');' );
			}
		}

		$is_cart     = function_exists( 'is_cart' ) && is_cart();
		$is_checkout = function_exists( 'is_checkout' ) && is_checkout();

		if ( $is_cart || $is_checkout ) {
			self::register_paddle_script();
			wp_enqueue_script( 'bpcf-paddle' );
			wp_enqueue_style( 'bpcf-front', BPCF_URL . 'assets/front.css', array(), BPCF_VERSION );
		}
		if ( $is_cart ) {
			self::enqueue_front();
		}
	}

	/** Script for the cart button (safe to call more than once). */
	public static function enqueue_front() {
		self::register_paddle_script();
		wp_enqueue_script( 'bpcf-paddle' );
		if ( wp_script_is( 'bpcf-front', 'enqueued' ) ) {
			return;
		}
		wp_enqueue_style( 'bpcf-front', BPCF_URL . 'assets/front.css', array(), BPCF_VERSION );
		wp_enqueue_script( 'bpcf-front', BPCF_URL . 'assets/front.js', array( 'jquery', 'bpcf-paddle' ), BPCF_VERSION, true );
		wp_localize_script(
			'bpcf-front',
			'bpcfFront',
			array(
				'url'           => WC_AJAX::get_endpoint( 'bpcf_buy_now' ),
				'nonce'         => wp_create_nonce( 'bpcf_buy' ),
				'failed'        => __( 'Could not start the payment. Please try again.', 'bindu-checkout-for-paddle-and-woocommerce' ),
			)
		);
	}

	/** Block checkout: hand the transaction ID to the browser so it can open the overlay without leaving the page. */
	public static function blocks_payment_details( $context, $result ) {
		if ( ! isset( $context->payment_method ) || 'bindu_paddle' !== $context->payment_method || empty( $context->order ) ) {
			return;
		}
		$order = wc_get_order( $context->order->get_id() );
		$txn   = $order ? $order->get_meta( '_bpc_transaction_id' ) : '';
		if ( ! $txn ) {
			return;
		}
		$details = is_array( $result->payment_details ) ? $result->payment_details : array();
		$details['bpcf_txn']     = (string) $txn;
		$details['bpcf_success'] = $order->get_checkout_order_received_url();
		$result->set_payment_details( $details );
	}

	/** CSS class for the selected button template ("Custom" = theme design = no extra class). */
	public static function tpl_class() {
		$t = BPCF_API::get( 'button_template', 'yellow' );
		return in_array( $t, array( 'yellow', 'dark' ), true ) ? ' bpcf-tpl-' . $t : '';
	}

	/** Container for the inline Paddle checkout (classic checkout, "Inline" type). */
	public static function inline_container() {
		if ( 'inline' === BPCF_API::get( 'checkout_type', 'overlay' ) && BPCF_Gateway::ready() ) {
			echo '<div class="bpcf-inline-frame checkout-container-bpcf-main"></div>';
		}
	}

	/** "Billed" checkout: create (or reuse) the Paddle customer, address and business, then reference them on the transaction. */
	public static function attach_customer( $order, &$payload ) {
		$email   = $order->get_billing_email();
		$country = strtoupper( (string) $order->get_billing_country() );
		if ( ! $email || ! $country ) {
			return false;
		}
		$find = function ( $msg, $prefix ) {
			return preg_match( '/\b' . $prefix . '_[a-z0-9]+\b/i', (string) $msg, $m ) ? $m[0] : '';
		};

		$name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
		$body = array( 'email' => $email );
		if ( $name ) {
			$body['name'] = $name;
		}
		$cust = BPCF_API::request( 'POST', '/customers', $body );
		if ( is_wp_error( $cust ) ) {
			$customer_id = $find( $cust->get_error_message(), 'ctm' );
		} else {
			$customer_id = $cust['id'] ?? '';
		}
		if ( ! $customer_id ) {
			BPCF_Logger::log( 'error', 'checkout', 'Billed checkout: could not create the Paddle customer, falling back to Draft.' );
			return false;
		}

		$addr = array( 'country_code' => $country );
		foreach ( array( 'postal_code' => $order->get_billing_postcode(), 'city' => $order->get_billing_city(), 'region' => $order->get_billing_state(), 'first_line' => $order->get_billing_address_1() ) as $k => $v ) {
			if ( $v ) {
				$addr[ $k ] = $v;
			}
		}
		$res = BPCF_API::request( 'POST', '/customers/' . rawurlencode( $customer_id ) . '/addresses', $addr );
		if ( is_wp_error( $res ) ) {
			$address_id = $find( $res->get_error_message(), 'add' );
		} else {
			$address_id = $res['id'] ?? '';
		}
		if ( ! $address_id ) {
			BPCF_Logger::log( 'error', 'checkout', 'Billed checkout: could not create the Paddle address, falling back to Draft.' );
			return false;
		}

		$payload['customer_id'] = $customer_id;
		$payload['address_id']  = $address_id;

		return true;
	}

	protected static function cart_button_html() {
		if ( 'yes' !== BPCF_API::get( 'show_cart', 'yes' ) || ! BPCF_Gateway::ready() ) {
			return '';
		}
		$gateway = new BPCF_Gateway();
		if ( ! $gateway->is_available() ) {
			return '';
		}
		return sprintf(
			'<div class="bpcf-cart-wrap"><button type="button" class="checkout-button button alt wc-forward bpcf-buy bpcf-buy-cart%s" data-source="cart">%s</button></div>',
			esc_attr( self::tpl_class() ),
			esc_html( BPCF_API::get( 'cart_button_text', __( 'Pay with Paddle', 'bindu-checkout-for-paddle-and-woocommerce' ) ) )
		);
	}

	public static function cart_button() {
		echo self::cart_button_html(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in builder.
	}

	public static function cart_button_block( $content ) {
		return $content . self::cart_button_html();
	}

	/** Creates an order from the cart, then returns the Paddle payment page URL. */
	public static function ajax_buy_now() {
		if ( ! wp_verify_nonce( isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '', 'bpcf_buy' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			wp_send_json_error( __( 'Session expired. Please reload the page.', 'bindu-checkout-for-paddle-and-woocommerce' ) );
		}
		if ( ! BPCF_Gateway::ready() ) {
			wp_send_json_error( __( 'Paddle is not available right now.', 'bindu-checkout-for-paddle-and-woocommerce' ) );
		}

		$order = wc_create_order( array( 'status' => 'pending', 'customer_id' => get_current_user_id() ) );
		if ( is_wp_error( $order ) ) {
			wp_send_json_error( $order->get_error_message() );
		}

		if ( ! WC()->cart || WC()->cart->is_empty() ) {
			$order->delete( true );
			wp_send_json_error( __( 'Your cart is empty.', 'bindu-checkout-for-paddle-and-woocommerce' ) );
		}
		foreach ( WC()->cart->get_cart() as $ci ) {
			$order->add_product( $ci['data'], $ci['quantity'] );
		}
		foreach ( WC()->cart->get_applied_coupons() as $code ) {
			$order->apply_coupon( $code );
		}

		self::start_payment( $order );
	}

	/**
	 * Last step of the cart button:
	 * fills in the customer, hands the order to the Paddle gateway and answers the AJAX call with the transaction.
	 * Always ends the request (JSON).
	 */
	public static function start_payment( $order ) {
		if ( is_user_logged_in() ) {
			$order->set_billing_email( wp_get_current_user()->user_email );
			// Use the customer's saved billing details so a "Billed" checkout can be prefilled.
			$cust = WC()->customer;
			if ( $cust && $cust->get_billing_country() ) {
				$order->set_billing_first_name( $cust->get_billing_first_name() );
				$order->set_billing_last_name( $cust->get_billing_last_name() );
				$order->set_billing_country( $cust->get_billing_country() );
				$order->set_billing_postcode( $cust->get_billing_postcode() );
				$order->set_billing_city( $cust->get_billing_city() );
				$order->set_billing_state( $cust->get_billing_state() );
				$order->set_billing_address_1( $cust->get_billing_address_1() );
			}
		}
		$order->set_payment_method( 'bindu_paddle' );
		$order->set_payment_method_title( BPCF_API::get( 'title', 'Paddle' ) );
		$order->calculate_totals( false );
		$order->save();

		$gateway = new BPCF_Gateway();
		$result  = $gateway->process_payment( $order->get_id() );
		if ( empty( $result['result'] ) || 'success' !== $result['result'] ) {
			$notices = wc_get_notices( 'error' );
			wc_clear_notices();
			$text = $notices ? wp_strip_all_tags( is_array( $notices[0] ) ? $notices[0]['notice'] : $notices[0] ) : __( 'Could not start the payment.', 'bindu-checkout-for-paddle-and-woocommerce' );
			$order->delete( true );
			wp_send_json_error( $text );
		}
		wp_send_json_success( array(
			'redirect'   => $result['redirect'],
			'txn'        => $result['bpcf_txn'] ?? '',
			'successUrl' => $result['bpcf_success'] ?? '',
		) );
	}

	public static function pay_url( $order ) {
		return add_query_arg(
			array(
				'bpcf_pay' => $order->get_id(),
				'key'     => $order->get_order_key(),
			),
			home_url( '/' )
		);
	}

	/**
	 * Builds the Paddle transaction items. Every line is sent as a one-off (non-catalog) price,
	 * so no Paddle product or price ID is needed.
	 *
	 * @return array|WP_Error { items: array, needs_currency: bool }
	 */
	public static function build_items( $order, $tax_category, $tax_mode = 'account_setting' ) {
		$currency = strtoupper( $order->get_currency() );
		$items    = array();
		$tax_mode = in_array( $tax_mode, array( 'account_setting', 'external', 'internal' ), true ) ? $tax_mode : 'account_setting';

		foreach ( $order->get_items() as $line ) {
			$qty   = max( 1, (int) $line->get_quantity() );
			$total = (float) $line->get_total(); // After discounts, before tax.
			$name  = $line->get_name();

			if ( $total <= 0 ) {
				continue;
			}

			$items[] = array(
				'quantity' => $qty,
				'price'    => array(
					'description' => $name,
					'name'        => $name,
					'unit_price'  => array(
						'amount'        => BPCF_API::to_minor( $total / $qty, $currency ),
						'currency_code' => $currency,
					),
					'quantity'    => array( 'minimum' => 1, 'maximum' => max( 100, $qty ) ),
					'tax_mode'    => $tax_mode,
					'product'     => array( 'name' => $name, 'tax_category' => $tax_category ),
				),
			);
		}

		// Shipping and fees as one-off lines.
		$extras = array();
		if ( (float) $order->get_shipping_total() > 0 ) {
			$extras[ __( 'Shipping', 'bindu-checkout-for-paddle-and-woocommerce' ) ] = (float) $order->get_shipping_total();
		}
		foreach ( $order->get_fees() as $fee ) {
			if ( (float) $fee->get_total() > 0 ) {
				$extras[ $fee->get_name() ] = (float) $fee->get_total();
			}
		}
		foreach ( $extras as $label => $amount ) {
			$items[] = array(
				'quantity' => 1,
				'price'    => array(
					'description' => $label,
					'name'        => $label,
					'unit_price'  => array( 'amount' => BPCF_API::to_minor( $amount, $currency ), 'currency_code' => $currency ),
					'quantity'    => array( 'minimum' => 1, 'maximum' => 1 ),
					'product'     => array( 'name' => $label, 'tax_category' => $tax_category ),
				),
			);
		}

		if ( empty( $items ) ) {
			return new WP_Error( 'bpcf_empty', __( 'Nothing to charge for this order.', 'bindu-checkout-for-paddle-and-woocommerce' ) );
		}

		return array( 'items' => $items, 'needs_currency' => true );
	}

	/** Standalone page that opens the Paddle overlay for the order's transaction. */
	public static function maybe_render_pay_page() {
		if ( empty( $_GET['bpcf_pay'] ) || empty( $_GET['key'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$order = wc_get_order( absint( $_GET['bpcf_pay'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$key   = sanitize_text_field( wp_unslash( $_GET['key'] ) ); // phpcs:ignore WordPress.Security.NonceVerification

		if ( ! $order || ! hash_equals( $order->get_order_key(), $key ) || 'bindu_paddle' !== $order->get_payment_method() ) {
			wp_die( esc_html__( 'Invalid payment link.', 'bindu-checkout-for-paddle-and-woocommerce' ), '', array( 'response' => 403 ) );
		}
		if ( ! $order->needs_payment() ) {
			wp_safe_redirect( $order->get_checkout_order_received_url() );
			exit;
		}

		$txn   = $order->get_meta( '_bpc_transaction_id' );
		$mode  = $order->get_meta( '_bpc_mode' ) ?: BPCF_API::mode();
		$token = BPCF_API::client_token( $mode );
		if ( ! $txn || ! $token ) {
			wp_die( esc_html__( 'This payment cannot be started. Please place the order again.', 'bindu-checkout-for-paddle-and-woocommerce' ) );
		}

		$gateway = new BPCF_Gateway();
		$cfg     = array(
			'env'        => $mode,
			'token'      => $token,
			'txn'        => $txn,
			'theme'      => $gateway->get_option( 'checkout_theme', 'light' ),
			'variant'    => $gateway->get_option( 'checkout_variant', 'one-page' ),
			'discount'   => 'yes' === $gateway->get_option( 'discount_field', 'no' ),
			'successUrl' => $order->get_checkout_order_received_url(),
		);

		nocache_headers();
		header( 'X-Robots-Tag: noindex' );
		?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?php echo esc_html( sprintf( /* translators: %s: site name */ __( 'Complete your payment – %s', 'bindu-checkout-for-paddle-and-woocommerce' ), get_bloginfo( 'name' ) ) ); ?></title>
<style>
body{margin:0;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;background:#fff;color:#6b7280;display:flex;min-height:100vh;align-items:center;justify-content:center}
.box{display:none;text-align:center}
button{background:#3b4be8;color:#fff;border:0;border-radius:6px;padding:12px 22px;font-size:15px;cursor:pointer}
a{display:block;margin-top:16px;color:#6b7280;font-size:13px}
.msg{color:#b32d2e;margin:0 0 14px}
</style>
</head>
<body>
<div id="bpcf-wait"><?php esc_html_e( 'Loading secure checkout…', 'bindu-checkout-for-paddle-and-woocommerce' ); ?></div>
<div class="box" id="bpcf-retry">
	<p class="msg" id="bpcf-msg"></p>
	<button type="button" id="bpcf-open"><?php esc_html_e( 'Open secure checkout', 'bindu-checkout-for-paddle-and-woocommerce' ); ?></button>
	<a href="<?php echo esc_url( wc_get_checkout_url() ); ?>"><?php esc_html_e( 'Cancel and return to checkout', 'bindu-checkout-for-paddle-and-woocommerce' ); ?></a>
</div>
<script src="https://cdn.paddle.com/paddle/v2/paddle.js"></script>
<script>
(function(){
	var BPC = <?php echo wp_json_encode( $cfg ); ?>;
	function showRetry(message){
		document.getElementById('bpcf-wait').style.display = 'none';
		document.getElementById('bpcf-retry').style.display = 'block';
		if (message) { document.getElementById('bpcf-msg').textContent = message; }
	}
	if (!window.Paddle) { showRetry('Paddle could not be loaded.'); return; }
	if (BPC.env === 'sandbox') { Paddle.Environment.set('sandbox'); }
	Paddle.Initialize({
		token: BPC.token,
		eventCallback: function (e) {
			if (!e || !e.name) { return; }
			if (e.name === 'checkout.completed') { window.location.href = BPC.successUrl; }
			else if (e.name === 'checkout.closed') { showRetry(''); }
			else if (e.name === 'checkout.error') { showRetry((e.error && e.error.detail) || 'Checkout error'); }
		}
	});
	function openCheckout() {
		document.getElementById('bpcf-retry').style.display = 'none';
		Paddle.Checkout.open({
			transactionId: BPC.txn,
			settings: { displayMode: 'overlay', theme: BPC.theme, variant: BPC.variant, successUrl: BPC.successUrl, showAddDiscounts: !!BPC.discount }
		});
	}
	document.getElementById('bpcf-open').addEventListener('click', openCheckout);
	openCheckout();
})();
</script>
</body>
</html>
		<?php
		exit;
	}
}
