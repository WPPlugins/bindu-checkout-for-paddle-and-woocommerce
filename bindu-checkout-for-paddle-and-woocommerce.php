<?php
/**
 * Plugin Name:       Bindu Checkout for Paddle and WooCommerce
 * Plugin URI:        https://wordpress.org/plugins/bindu-checkout-for-paddle-and-woocommerce
 * Description:       Accept WooCommerce payments through Paddle Billing. Classic and block checkout, cart button, refunds, sandbox mode and automatic webhooks.
 * Version:           1.0.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Sharabindu
 * Author URI:        https://sharabindu.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       bindu-checkout-for-paddle-and-woocommerce
 * WC requires at least: 7.0
 * WC tested up to:   11.3.1
 */

defined( 'ABSPATH' ) || exit;

define( 'BPCF_VERSION', '1.0.1' );
define( 'BPCF_FILE', __FILE__ );
define( 'BPCF_DIR', plugin_dir_path( __FILE__ ) );
define( 'BPCF_URL', plugin_dir_url( __FILE__ ) );

/** Where the "Upgrade to Pro" links point. */
if ( ! defined( 'BPCF_PRO_URL' ) ) {
	define( 'BPCF_PRO_URL', 'https://sharabindu.com/plugins/paddle-checkout-for-woocommerce/' );
}

// Declare HPOS + Cart/Checkout Blocks compatibility.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', BPCF_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', BPCF_FILE, true );
		}
	}
);

add_action(
	'plugins_loaded',
	function () {
		// The Pro plugin uses the same gateway and Paddle webhook, so only one of the two may run.
		// All classes here use the BPCF_ prefix, so both can be active together without a fatal error.
		if ( defined( 'BPC_VERSION' ) || class_exists( 'BPC_Gateway', false ) ) {
			add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-info"><p>' . esc_html__( 'Bindu Paddle Checkout Pro is active, so the free version of Bindu Checkout for Paddle and WooCommerce stays paused. You can safely deactivate the free version.', 'bindu-checkout-for-paddle-and-woocommerce' ) . '</p></div>';
				}
			);
			return;
		}

		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'Bindu Checkout for Paddle and WooCommerce requires WooCommerce to be installed and active.', 'bindu-checkout-for-paddle-and-woocommerce' ) . '</p></div>';
				}
			);
			return;
		}

		require_once BPCF_DIR . 'includes/class-bpcf-logger.php';
		require_once BPCF_DIR . 'includes/class-bpcf-api.php';
		require_once BPCF_DIR . 'includes/class-bpcf-gateway.php';
		require_once BPCF_DIR . 'includes/class-bpcf-checkout.php';
		require_once BPCF_DIR . 'includes/class-bpcf-webhook.php';
		require_once BPCF_DIR . 'includes/class-bpcf-order-meta.php';
		require_once BPCF_DIR . 'includes/class-bpcf-admin-pages.php';

		BPCF_Checkout::init();
		BPCF_Webhook::init();
		BPCF_Order_Meta::init();
		BPCF_Admin_Pages::init();

		add_filter(
			'woocommerce_payment_gateways',
			function ( $gateways ) {
				$gateways[] = 'BPCF_Gateway';
				return $gateways;
			}
		);

		add_filter(
			'plugin_action_links_' . plugin_basename( BPCF_FILE ),
			function ( $links ) {
				$url = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=bindu_paddle' );
				array_unshift(
					$links,
					'<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'bindu-checkout-for-paddle-and-woocommerce' ) . '</a>'
				);
				$links[] = '<a href="' . esc_url( BPCF_PRO_URL ) . '" target="_blank" rel="noopener" style="font-weight:600;color:#3b4be8">' . esc_html__( 'Go Pro', 'bindu-checkout-for-paddle-and-woocommerce' ) . '</a>';
				return $links;
			}
		);

		// Cart & Checkout Blocks.
		add_action(
			'woocommerce_blocks_loaded',
			function () {
				if ( class_exists( '\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
					require_once BPCF_DIR . 'includes/class-bpcf-blocks.php';
					add_action(
						'woocommerce_blocks_payment_method_type_registration',
						function ( $registry ) {
							$registry->register( new BPCF_Blocks() );
						}
					);
				}
			}
		);
	}
);
