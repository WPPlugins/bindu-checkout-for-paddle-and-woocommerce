<?php
defined( 'ABSPATH' ) || exit;

/**
 * "Paddle Meta" box on the order edit screen: totals, fees, earnings, tax, payment details.
 */
class BPCF_Order_Meta {

	const KEY = '_bpc_paddle_meta';

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'register' ), 10, 2 );
		add_action( 'wp_ajax_bpcf_refresh_meta', array( __CLASS__, 'ajax_refresh' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'woocommerce_admin_order_totals_after_total', array( __CLASS__, 'totals_rows' ) );
	}

	/** Paddle tax withheld / fees / earnings under the order totals. */
	public static function totals_rows( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || 'bindu_paddle' !== $order->get_payment_method() ) {
			return;
		}
		$meta = $order->get_meta( self::KEY );
		if ( empty( $meta ) || ! is_array( $meta ) || ! isset( $meta['paddle_earnings'] ) ) {
			return;
		}
		$cur = ! empty( $meta['payout_totals']['currency_code'] ) ? $meta['payout_totals']['currency_code'] : ( $meta['totals']['currency_code'] ?? $order->get_currency() );
		$fmt = function ( $v ) use ( $cur ) {
			return wc_price( abs( (float) $v ), array( 'currency' => $cur ) );
		};
		?>
		<tr class="bpcf-paddle-row"><td class="label"><?php esc_html_e( 'Paddle tax withheld:', 'bindu-checkout-for-paddle-and-woocommerce' ); ?></td><td width="1%"></td><td class="total" style="color:#d63638"><?php echo '-' . wp_kses_post( $fmt( $meta['paddle_tax'] ?? 0 ) ); ?></td></tr>
		<tr class="bpcf-paddle-row"><td class="label"><?php esc_html_e( 'Paddle Fees:', 'bindu-checkout-for-paddle-and-woocommerce' ); ?></td><td width="1%"></td><td class="total" style="color:#d63638"><?php echo '-' . wp_kses_post( $fmt( $meta['paddle_fees'] ?? 0 ) ); ?></td></tr>
		<tr class="bpcf-paddle-row"><td class="label"><strong><?php esc_html_e( 'Paddle Earnings:', 'bindu-checkout-for-paddle-and-woocommerce' ); ?></strong></td><td width="1%"></td><td class="total" style="color:#46b450"><strong><?php echo wp_kses_post( $fmt( $meta['paddle_earnings'] ?? 0 ) ); ?></strong></td></tr>
		<?php
	}

	/** Script + styles for the Paddle Meta box (order edit screen only). */
	public static function assets( $hook ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return;
		}
		$order_screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$order_screens[] = wc_get_page_screen_id( 'shop-order' );
		}
		if ( ! in_array( $screen->id, $order_screens, true ) ) {
			return;
		}
		wp_enqueue_style( 'bpcf-admin-ui', BPCF_URL . 'assets/admin-ui.css', array(), BPCF_VERSION );
		wp_enqueue_script( 'bpcf-order', BPCF_URL . 'assets/admin-order.js', array( 'jquery' ), BPCF_VERSION, true );
		wp_localize_script(
			'bpcf-order',
			'bpcfOrder',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'error'   => __( 'Error', 'bindu-checkout-for-paddle-and-woocommerce' ),
				'failed'  => __( 'Request failed', 'bindu-checkout-for-paddle-and-woocommerce' ),
			)
		);
	}

	protected static function resolve_order( $obj ) {
		if ( $obj instanceof WC_Order ) {
			return $obj;
		}
		if ( $obj instanceof WP_Post ) {
			return wc_get_order( $obj->ID );
		}
		return false;
	}

	public static function register( $screen_or_type, $obj = null ) {
		$order = self::resolve_order( $obj );
		if ( ! $order || 'bindu_paddle' !== $order->get_payment_method() ) {
			return;
		}
		add_meta_box( 'bpcf_paddle_meta', __( 'Paddle Meta', 'bindu-checkout-for-paddle-and-woocommerce' ), array( __CLASS__, 'render' ), $screen_or_type, 'normal', 'default' );
	}

	/** Build and save the meta from a Paddle transaction entity (webhook or API). */
	public static function store( $order, $tx, $context = 'webhook' ) {
		$d   = $tx['details'] ?? array();
		$t   = $d['totals'] ?? array();
		$p   = $d['payout_totals'] ?? array();
		$cur = $t['currency_code'] ?? ( $tx['currency_code'] ?? $order->get_currency() );
		$m   = function ( $v ) use ( $cur ) {
			return BPCF_API::from_minor( $v, $cur );
		};

		$meta = array(
			'paddle_subtotal'             => $m( $t['subtotal'] ?? 0 ),
			'paddle_discount'             => $m( $t['discount'] ?? 0 ),
			'paddle_tax'                  => $m( $t['tax'] ?? 0 ),
			'tax_rate'                    => $d['tax_rates_used'] ?? array(),
			'paddle_fees'                 => $m( $p['fee'] ?? 0 ),
			'paddle_earnings'             => $m( $p['earnings'] ?? 0 ),
			'payout_totals'               => $p,
			'totals'                      => $t,
			'totals_type'                 => $p ? 'payout_totals' : 'totals',
			'woo_order_context'           => 'gateway',
			'paddle_transaction'          => 1,
			'paddle_transaction_id'       => $tx['id'] ?? '',
			'version'                     => BPCF_VERSION,
			'payment_details'             => $tx['payments'] ?? array(),
			'last_context'                => $context,
		);
		$order->update_meta_data( self::KEY, $meta );
		$order->save_meta_data();
	}

	protected static function cell( $v ) {
		if ( is_array( $v ) ) {
			if ( empty( $v ) ) {
				return '';
			}
			$h = '<table class="bpcf-meta-table">';
			foreach ( $v as $k => $x ) {
				$h .= '<tr><th>' . esc_html( (string) $k ) . '</th><td>' . self::cell( $x ) . '</td></tr>';
			}
			return $h . '</table>';
		}
		return esc_html( (string) $v );
	}

	public static function render( $obj ) {
		$order = self::resolve_order( $obj );
		if ( ! $order ) {
			return;
		}
		$meta = $order->get_meta( self::KEY );
		?>
		<?php if ( empty( $meta ) || ! is_array( $meta ) ) : ?>
			<p><?php esc_html_e( 'No Paddle data has been received for this order yet.', 'bindu-checkout-for-paddle-and-woocommerce' ); ?></p>
		<?php else : ?>
			<table class="bpcf-meta-table">
				<?php foreach ( $meta as $k => $v ) : ?>
					<tr><th><?php echo esc_html( $k ); ?></th><td><?php echo self::cell( $v ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in cell(). ?></td></tr>
				<?php endforeach; ?>
			</table>
		<?php endif; ?>
		<p>
			<button type="button" class="button" id="bpcf-refresh-meta" data-order="<?php echo (int) $order->get_id(); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'bpcf_refresh_meta' ) ); ?>"><?php esc_html_e( 'Refresh from Paddle', 'bindu-checkout-for-paddle-and-woocommerce' ); ?></button>
		</p>
		<?php
	}

	public static function ajax_refresh() {
		check_ajax_referer( 'bpcf_refresh_meta', 'nonce' );
		$order = wc_get_order( absint( $_POST['order_id'] ?? 0 ) );
		if ( ! $order || ! current_user_can( 'edit_shop_orders' ) || 'bindu_paddle' !== $order->get_payment_method() ) {
			wp_send_json_error( __( 'Not allowed.', 'bindu-checkout-for-paddle-and-woocommerce' ), 403 );
		}
		$txn = $order->get_meta( '_bpc_transaction_id' );
		if ( ! $txn ) {
			wp_send_json_error( __( 'This order has no Paddle transaction.', 'bindu-checkout-for-paddle-and-woocommerce' ) );
		}
		$mode = $order->get_meta( '_bpc_mode' ) ? $order->get_meta( '_bpc_mode' ) : BPCF_API::mode();
		$tx   = BPCF_API::request( 'GET', '/transactions/' . rawurlencode( $txn ), null, $mode );
		if ( is_wp_error( $tx ) ) {
			wp_send_json_error( $tx->get_error_message() );
		}
		self::store( $order, $tx, 'refresh' );
		wp_send_json_success();
	}
}
