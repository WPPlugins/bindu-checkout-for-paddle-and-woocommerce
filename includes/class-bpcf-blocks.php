<?php
defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

class BPCF_Blocks extends AbstractPaymentMethodType {

	protected $name = 'bindu_paddle';

	public function initialize() {
		$this->settings = get_option( BPCF_API::OPTION, array() );
	}

	public function is_active() {
		return ( $this->settings['enabled'] ?? 'no' ) === 'yes';
	}

	public function get_payment_method_script_handles() {
		BPCF_Checkout::register_paddle_script();
		wp_register_script(
			'bpcf-blocks',
			BPCF_URL . 'assets/blocks.js',
			array( 'wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities', 'bpcf-paddle' ),
			BPCF_VERSION,
			true
		);
		return array( 'bpcf-blocks' );
	}

	public function get_payment_method_data() {
		return array(
			'title'       => $this->settings['title'] ?? __( 'Pay with Paddle', 'bindu-checkout-for-paddle-and-woocommerce' ),
			'description' => $this->settings['description'] ?? '',
			'button'      => $this->settings['button_text'] ?? '',
			'cancelled'   => __( 'The payment was not completed. You can try again.', 'bindu-checkout-for-paddle-and-woocommerce' ),
			'supports'    => array( 'products' ),
		);
	}
}
