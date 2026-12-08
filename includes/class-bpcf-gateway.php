<?php
defined( 'ABSPATH' ) || exit;

class BPCF_Gateway extends WC_Payment_Gateway {

	public function __construct() {
		$this->id                 = 'bindu_paddle';
		$this->method_title       = __( 'Paddle [Bindu]', 'bindu-checkout-for-paddle-and-woocommerce' );
		$this->method_description = __( 'Accept payments with Paddle Billing.', 'bindu-checkout-for-paddle-and-woocommerce' );
		$this->has_fields         = false;
		$this->supports           = array( 'products', 'refunds' );

		$this->init_form_fields();
		$this->init_settings();

		$this->title            = $this->get_option( 'title' );
		$this->description      = $this->get_option( 'description' );

		$this->icon = apply_filters( 'bpcf_gateway_icon', BPCF_URL . 'assets/images/bidupaddle.png' );		
		$this->order_button_text = $this->get_option( 'button_text', __( 'Continue with Paddle', 'bindu-checkout-for-paddle-and-woocommerce' ) );
		$icon = $this->get_option( 'icon' );
		if ( $icon ) {
			$this->icon = $icon;
		}

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_assets' ) );
		add_action( 'wp_ajax_bpcf_delete_webhook', array( $this, 'ajax_delete_webhook' ) );
	}

	public static function tax_categories() {
		return array(
			'standard' => __( 'Standard', 'bindu-checkout-for-paddle-and-woocommerce' ),
			'digital-goods' => __( 'Digital Goods', 'bindu-checkout-for-paddle-and-woocommerce' ),
			'ebooks' => __( 'E-Books', 'bindu-checkout-for-paddle-and-woocommerce' ),
			'implementation-services' => __( 'Implementation Services', 'bindu-checkout-for-paddle-and-woocommerce' ),
			'professional-services' => __( 'Professional Services', 'bindu-checkout-for-paddle-and-woocommerce' ),
			'saas' => __( 'SaaS', 'bindu-checkout-for-paddle-and-woocommerce' ),
			'software-programming-services' => __( 'Software Programming Services', 'bindu-checkout-for-paddle-and-woocommerce' ),
			'training-services' => __( 'Training Services', 'bindu-checkout-for-paddle-and-woocommerce' ),
			'website-hosting' => __( 'Website Hosting', 'bindu-checkout-for-paddle-and-woocommerce' ),
		);
	}

	/** A locked (Pro only) settings row. It only displays the feature: nothing is saved and no Pro code is included in this plugin. */
	protected static function pro_row( $title, $description, $control = 'checkbox', $label = '' ) {
		return array(
			'title'       => $title,
			'type'        => 'bpcf_pro',
			'control'     => $control,
			'label'       => $label,
			'description' => $description,
		);
	}

	public function init_form_fields() {
		$tax       = self::tax_categories();
		$tax_modes = array(
			'account_setting' => __( 'Account default', 'bindu-checkout-for-paddle-and-woocommerce' ),
			'external'        => __( 'Excludes tax', 'bindu-checkout-for-paddle-and-woocommerce' ),
			'internal'        => __( 'Includes tax', 'bindu-checkout-for-paddle-and-woocommerce' ),
		);

		$this->form_fields = array(
			'enabled'     => array(
				'title'       => __( 'Enable/Disable', 'bindu-checkout-for-paddle-and-woocommerce' ),
				'type'        => 'checkbox',
				'label'       => __( 'Enable Paddle gateway', 'bindu-checkout-for-paddle-and-woocommerce' ),
				'default'     => 'yes',
				'description' => __( 'The gateway only appears at checkout once an API key and a client-side token are saved for the active mode.', 'bindu-checkout-for-paddle-and-woocommerce' ),
			),
			'title'       => array(
				'title'       => __( 'Title', 'bindu-checkout-for-paddle-and-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'Shown to the customer at checkout.', 'bindu-checkout-for-paddle-and-woocommerce' ),
				'default'     => __( 'Pay with Paddle', 'bindu-checkout-for-paddle-and-woocommerce' ),
				'desc_tip'    => true,
			),
			'description' => array(
				'title'       => __( 'Description', 'bindu-checkout-for-paddle-and-woocommerce' ),
				'type'        => 'textarea',
				'description' => __( 'Shown under the title at checkout. Basic HTML is allowed.', 'bindu-checkout-for-paddle-and-woocommerce' ),
				'default'     => __( 'Pay securely by card, PayPal, Apple Pay or Google Pay through Paddle.', 'bindu-checkout-for-paddle-and-woocommerce' ),
				'desc_tip'    => true,
			),
			'icon'        => array(
				'title'       => __( 'Gateway icon', 'bindu-checkout-for-paddle-and-woocommerce' ),
				'type'        => 'bpcf_image',
				'description' => __( 'Shown next to the gateway in WooCommerce → Payments and at checkout.', 'bindu-checkout-for-paddle-and-woocommerce' ),
			),
			'button_text' => array(
				'title'   => __( 'Gateway button text', 'bindu-checkout-for-paddle-and-woocommerce' ),
				'type'    => 'text',
				'default' => __( 'Continue with Paddle', 'bindu-checkout-for-paddle-and-woocommerce' ),
			),
			'button_template' => array(
				'title'       => __( 'Button template', 'bindu-checkout-for-paddle-and-woocommerce' ),
				'type'        => 'select',
				'default'     => 'yellow',
				'options'     => array(
					'theme'  => __( 'Custom (use my theme button design)', 'bindu-checkout-for-paddle-and-woocommerce' ),
					'yellow' => __( 'Paddle Yellow', 'bindu-checkout-for-paddle-and-woocommerce' ),
					'dark'   => __( 'Paddle Dark', 'bindu-checkout-for-paddle-and-woocommerce' ),
				),
				'description' => __( 'Applies to the checkout and cart buttons. "Custom" keeps your theme\'s button design; only the button text settings change the label.', 'bindu-checkout-for-paddle-and-woocommerce' ),
			),

			'live_title'        => array( 'title' => __( 'Live mode', 'bindu-checkout-for-paddle-and-woocommerce' ), 'type' => 'title' ),
			'live_api_key'      => array(
				'title'       => __( 'Live API Key', 'bindu-checkout-for-paddle-and-woocommerce' ),
				'type'        => 'password',
				'description' => self::key_help( 'live', 'api' ),
				'custom_attributes' => array( 'placeholder' => 'pdl_live_apikey_…', 'autocomplete' => 'off' ),
			),
			'live_client_token' => array(
				'title'       => __( 'Live Client-side Token', 'bindu-checkout-for-paddle-and-woocommerce' ),
				'type'        => 'text',
				'description' => self::key_help( 'live', 'token' ),
				'custom_attributes' => array( 'placeholder' => 'live_…', 'autocomplete' => 'off' ),
			),
			'live_webhook'      => array( 'title' => __( 'Live Webhook', 'bindu-checkout-for-paddle-and-woocommerce' ), 'type' => 'bpcf_webhook', 'mode' => 'live' ),
			'live_webhook_secret' => array(
				'title'       => __( 'Live Webhook Secret Key', 'bindu-checkout-for-paddle-and-woocommerce' ),
				'type'        => 'password',
				'description' => self::key_help( 'live', 'secret' ),
				'custom_attributes' => array( 'placeholder' => 'pdl_ntfset_…', 'autocomplete' => 'off' ),
			),

			'sandbox_title'        => array( 'title' => __( 'Sandbox mode', 'bindu-checkout-for-paddle-and-woocommerce' ), 'type' => 'title' ),
			'sandbox_enabled'      => array(
				'title'       => __( 'Sandbox', 'bindu-checkout-for-paddle-and-woocommerce' ),
				'type'        => 'checkbox',
				'label'       => __( 'Enable Paddle sandbox', 'bindu-checkout-for-paddle-and-woocommerce' ),
				'description' => self::key_help( 'sandbox', 'enable' ),
				'default'     => 'no',
			),
			'sandbox_api_key'      => array(
				'title'       => __( 'Sandbox API Key', 'bindu-checkout-for-paddle-and-woocommerce' ),
				'type'        => 'password',
				'description' => self::key_help( 'sandbox', 'api' ),
				'custom_attributes' => array( 'placeholder' => 'pdl_sdbx_apikey_…', 'autocomplete' => 'off' ),
			),
			'sandbox_client_token' => array(
				'title'       => __( 'Sandbox Client-side Token', 'bindu-checkout-for-paddle-and-woocommerce' ),
				'type'        => 'text',
				'description' => self::key_help( 'sandbox', 'token' ),
				'custom_attributes' => array( 'placeholder' => 'test_…', 'autocomplete' => 'off' ),
			),
			'sandbox_webhook'      => array( 'title' => __( 'Sandbox Webhook', 'bindu-checkout-for-paddle-and-woocommerce' ), 'type' => 'bpcf_webhook', 'mode' => 'sandbox' ),
			'sandbox_webhook_secret' => array(
				'title'       => __( 'Sandbox Webhook Secret Key', 'bindu-checkout-for-paddle-and-woocommerce' ),
				'type'        => 'password',
				'description' => self::key_help( 'sandbox', 'secret' ),
				'custom_attributes' => array( 'placeholder' => 'pdl_ntfset_…', 'autocomplete' => 'off' ),
			),

			'advanced_title' => array( 'title' => __( 'Advanced options', 'bindu-checkout-for-paddle-and-woocommerce' ), 'type' => 'title' ),
			'checkout_status' => array(
				'title'       => __( 'Paddle Checkout status', 'bindu-checkout-for-paddle-and-woocommerce' ),
				'type'        => 'select',
				'default'     => 'billed',
				'options'     => array(
					'billed' => __( 'Billed (recommended)', 'bindu-checkout-for-paddle-and-woocommerce' ),
					'draft'  => __( 'Draft', 'bindu-checkout-for-paddle-and-woocommerce' ),
				),
				'description' => __( '<strong>Billed (recommended):</strong> the customer\'s email, name and address from the WooCommerce checkout form are sent to Paddle first, so the popup opens ready to pay. Needs a billing email and country; if Paddle rejects them the plugin automatically falls back to Draft.<br><strong>Draft:</strong> the customer can still edit quantity, discount and their details inside the Paddle popup.', 'bindu-checkout-for-paddle-and-woocommerce' ),
			),
			'currency_type' => array(
				'title'       => __( 'Paddle Checkout currency type', 'bindu-checkout-for-paddle-and-woocommerce' ),
				'type'        => 'select',
				'default'     => 'dynamic',
				'options'     => array(
					'dynamic' => __( 'Dynamic', 'bindu-checkout-for-paddle-and-woocommerce' ),
					'store'   => __( 'Store currency', 'bindu-checkout-for-paddle-and-woocommerce' ),
				),
				'description' => __( '<strong>Dynamic (recommended):</strong> Paddle can localise the price for the customer when automatic currency conversion is on in your Paddle account.<br><strong>Store currency:</strong> every Paddle checkout is created in your WooCommerce currency. Make sure it is <a href="https://developer.paddle.com/concepts/sell/supported-currencies" target="_blank" rel="noopener">supported by Paddle</a>.', 'bindu-checkout-for-paddle-and-woocommerce' ),
			),
			'default_tax_category' => array(
				'title'       => __( 'Default tax category', 'bindu-checkout-for-paddle-and-woocommerce' ),
				'type'        => 'select',
				'default'     => 'standard',
				'options'     => $tax,
				'description' => __( 'Used for the products, shipping and fees that are sent to Paddle at checkout. The category must be approved for your Paddle account. <a href="https://developer.paddle.com/concepts/sell/tax-categories" target="_blank" rel="noopener">What are tax categories?</a>', 'bindu-checkout-for-paddle-and-woocommerce' ),
			),
			'default_tax_mode' => array(
				'title'       => __( 'Default Tax', 'bindu-checkout-for-paddle-and-woocommerce' ),
				'type'        => 'select',
				'default'     => 'account_setting',
				'options'     => $tax_modes,
				'description' => __( 'The price tax type for the prices created automatically at checkout.', 'bindu-checkout-for-paddle-and-woocommerce' ),
			),

			'style_title'      => array( 'title' => __( 'Paddle Checkout style', 'bindu-checkout-for-paddle-and-woocommerce' ), 'type' => 'title' ),
			'checkout_type'    => array(
				'title'       => __( 'Paddle checkout type', 'bindu-checkout-for-paddle-and-woocommerce' ),
				'type'        => 'select',
				'default'     => 'overlay',
				'options'     => array(
					'overlay' => __( 'Overlay', 'bindu-checkout-for-paddle-and-woocommerce' ),
					'inline'  => __( 'Inline', 'bindu-checkout-for-paddle-and-woocommerce' ),
				),
				'description' => __( 'Overlay is recommended. Inline opens the Paddle checkout below the classic WooCommerce checkout form (needs at least 286px width) and applies to the classic checkout only; the block checkout always uses the overlay.', 'bindu-checkout-for-paddle-and-woocommerce' ),
			),
			'checkout_variant' => array(
				'title'       => __( 'Paddle checkout style', 'bindu-checkout-for-paddle-and-woocommerce' ),
				'type'        => 'select',
				'default'     => 'one-page',
				'options'     => array(
					'one-page'   => __( 'One page', 'bindu-checkout-for-paddle-and-woocommerce' ),
					'multi-page' => __( 'Multi page', 'bindu-checkout-for-paddle-and-woocommerce' ),
				),
				'description' => __( 'Choose between the old multi-page Paddle checkout or the one-page style that shows the customer information fields and payment details on the same page.', 'bindu-checkout-for-paddle-and-woocommerce' ),
			),
			'checkout_theme'   => array(
				'title'   => __( 'Paddle checkout theme', 'bindu-checkout-for-paddle-and-woocommerce' ),
				'type'    => 'select',
				'default' => 'light',
				'options' => array(
					'light' => __( 'Light', 'bindu-checkout-for-paddle-and-woocommerce' ),
					'dark'  => __( 'Dark', 'bindu-checkout-for-paddle-and-woocommerce' ),
				),
			),
			'discount_field'   => array(
				'title'       => __( 'Discount field', 'bindu-checkout-for-paddle-and-woocommerce' ),
				'type'        => 'checkbox',
				'label'       => __( 'Show the discount field in the Paddle checkout', 'bindu-checkout-for-paddle-and-woocommerce' ),
				'default'     => 'no',
				'description' => __( 'Requires the "Draft" Paddle Checkout status.', 'bindu-checkout-for-paddle-and-woocommerce' ),
			),

			'cart_title'       => array( 'title' => __( 'Cart page', 'bindu-checkout-for-paddle-and-woocommerce' ), 'type' => 'title' ),
			'show_cart'        => array(
				'title'   => __( 'Cart page', 'bindu-checkout-for-paddle-and-woocommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'Show a Paddle pay button on the cart page', 'bindu-checkout-for-paddle-and-woocommerce' ),
				'default' => 'yes',
			),
			'cart_button_text' => array(
				'title'   => __( 'Cart button text', 'bindu-checkout-for-paddle-and-woocommerce' ),
				'type'    => 'text',
				'default' => __( 'Pay with Paddle', 'bindu-checkout-for-paddle-and-woocommerce' ),
			),

			'orders_title'   => array( 'title' => __( 'Orders', 'bindu-checkout-for-paddle-and-woocommerce' ), 'type' => 'title' ),
			'order_currency' => array(
				'title'       => __( 'Order\'s currency', 'bindu-checkout-for-paddle-and-woocommerce' ),
				'type'        => 'select',
				'default'     => 'paid',
				'options'     => array(
					'paid'   => __( 'Paid currency total', 'bindu-checkout-for-paddle-and-woocommerce' ),
					'payout' => __( 'Payout currency total', 'bindu-checkout-for-paddle-and-woocommerce' ),
				),
				'description' => __( 'Choose which currency the order\'s prices will be saved in after payment: the currency the customer paid in, or the Paddle payout currency.', 'bindu-checkout-for-paddle-and-woocommerce' ),
			),

			/* ---------- Pro features (locked, display only) ---------- */
			'pro_buttons_title' => array( 'title' => __( 'Product & archive page buttons (Pro)', 'bindu-checkout-for-paddle-and-woocommerce' ), 'type' => 'title' ),
			'pro_single' => self::pro_row( __( 'Single product page', 'bindu-checkout-for-paddle-and-woocommerce' ), __( 'Show a Paddle "Order now" button on the single product page, with a per-product and per-variation show/hide switch.', 'bindu-checkout-for-paddle-and-woocommerce' ), 'checkbox', __( 'Show Paddle checkout order button in single product page', 'bindu-checkout-for-paddle-and-woocommerce' ) ),
			'pro_single_text' => self::pro_row( __( 'Single product button title', 'bindu-checkout-for-paddle-and-woocommerce' ), '', 'text', __( 'Order now', 'bindu-checkout-for-paddle-and-woocommerce' ) ),
			'pro_loop' => self::pro_row( __( 'Loop / Archive pages', 'bindu-checkout-for-paddle-and-woocommerce' ), __( 'Show a Paddle "Order now" button on the shop, category and other product archive pages.', 'bindu-checkout-for-paddle-and-woocommerce' ), 'checkbox', __( 'Show Paddle checkout button in products loop/archive products pages', 'bindu-checkout-for-paddle-and-woocommerce' ) ),
			'pro_loop_text' => self::pro_row( __( 'Archive button title', 'bindu-checkout-for-paddle-and-woocommerce' ), '', 'text', __( 'Order now', 'bindu-checkout-for-paddle-and-woocommerce' ) ),

			'pro_subs_title' => array( 'title' => __( 'Subscriptions (Pro)', 'bindu-checkout-for-paddle-and-woocommerce' ), 'type' => 'title' ),
			'pro_products' => self::pro_row( __( 'Paddle products & prices', 'bindu-checkout-for-paddle-and-woocommerce' ), __( 'Connect each product to a Paddle product and price from the product edit screen: one-time or recurring prices, trial periods, quantity limits, price overrides, variations and the Restrict checkout mode.', 'bindu-checkout-for-paddle-and-woocommerce' ), 'checkbox', __( 'Bindu Paddle tab in Product data', 'bindu-checkout-for-paddle-and-woocommerce' ) ),
			'pro_recurring' => self::pro_row( __( 'Recurring products', 'bindu-checkout-for-paddle-and-woocommerce' ), __( 'Sell subscriptions. Paddle bills the renewals and the subscription stays in sync with your store.', 'bindu-checkout-for-paddle-and-woocommerce' ), 'select', __( 'One-Time', 'bindu-checkout-for-paddle-and-woocommerce' ) ),
			'pro_sub_list' => self::pro_row( __( 'Paddle Subscriptions list', 'bindu-checkout-for-paddle-and-woocommerce' ), __( 'Admin list of every subscription with cancel, keep, sync and import actions.', 'bindu-checkout-for-paddle-and-woocommerce' ), 'checkbox', __( 'Enable the Paddle Subscriptions admin page', 'bindu-checkout-for-paddle-and-woocommerce' ) ),
			'pro_myaccount' => self::pro_row( __( 'Enable Subscription tab', 'bindu-checkout-for-paddle-and-woocommerce' ), __( 'Subscriptions tab in the customers\' "My account" page, so customers can cancel and keep their subscriptions from there.', 'bindu-checkout-for-paddle-and-woocommerce' ), 'checkbox', __( 'Enable Subscriptions tab in customers "My account" page', 'bindu-checkout-for-paddle-and-woocommerce' ) ),
			'pro_tab_label' => self::pro_row( __( 'Subscription tab label', 'bindu-checkout-for-paddle-and-woocommerce' ), '', 'text', __( 'Subscriptions', 'bindu-checkout-for-paddle-and-woocommerce' ) ),
			'pro_show_title' => self::pro_row( __( 'Display paddle title', 'bindu-checkout-for-paddle-and-woocommerce' ), '', 'checkbox', __( 'Show [Paddle Subscription] next to orders name in the orders table', 'bindu-checkout-for-paddle-and-woocommerce' ) ),

			'pro_addons_title' => array( 'title' => __( 'Add-ons (Pro)', 'bindu-checkout-for-paddle-and-woocommerce' ), 'type' => 'title' ),
			'pro_instant' => self::pro_row( __( 'Instant Checkout', 'bindu-checkout-for-paddle-and-woocommerce' ), __( 'The "Paddle Instant Checkout" Gutenberg block and shortcodes: sell any product, variation or coupon from any page or post, with a thank-you redirect.', 'bindu-checkout-for-paddle-and-woocommerce' ), 'checkbox', __( 'Enable Instant Checkout block and shortcodes', 'bindu-checkout-for-paddle-and-woocommerce' ) ),
			'pro_vat_invoice' => self::pro_row( __( 'VAT Invoice', 'bindu-checkout-for-paddle-and-woocommerce' ), __( 'A "View Invoice" button for customers and admins, using the Paddle invoice.', 'bindu-checkout-for-paddle-and-woocommerce' ), 'checkbox', __( 'Show View Invoice buttons', 'bindu-checkout-for-paddle-and-woocommerce' ) ),
			'pro_vat_field' => self::pro_row( __( 'VAT number field', 'bindu-checkout-for-paddle-and-woocommerce' ), __( 'Adds a VAT number field to the WooCommerce checkout form and sends it to Paddle as the business tax identifier together with the company name.', 'bindu-checkout-for-paddle-and-woocommerce' ), 'checkbox', __( 'Add VAT number field in WooCommerce Checkout form (for "Billed" Paddle Checkout)', 'bindu-checkout-for-paddle-and-woocommerce' ) ),
		);
	}

	/** Image picker field (media library). */
	public function generate_bpcf_image_html( $key, $data ) {
		$field = $this->get_field_key( $key );
		$value = $this->get_option( $key );
		ob_start();
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><label><?php echo esc_html( $data['title'] ); ?></label></th>
			<td class="forminp bpcf-image-field">
				<input type="hidden" class="bpcf-image-input" name="<?php echo esc_attr( $field ); ?>" value="<?php echo esc_attr( $value ); ?>" />
				<div class="bpcf-image-preview" style="margin-bottom:8px"><?php if ( $value ) : ?><img src="<?php echo esc_url( $value ); ?>" alt="" style="max-height:48px;width:auto;border:1px solid #dcdcde;padding:4px;background:#fff" /><?php endif; ?></div>
				<button type="button" class="button bpcf-image-select"><?php esc_html_e( 'Select image', 'bindu-checkout-for-paddle-and-woocommerce' ); ?></button>
				<button type="button" class="button bpcf-image-remove" <?php echo $value ? '' : 'style="display:none"'; ?>><?php esc_html_e( 'Remove', 'bindu-checkout-for-paddle-and-woocommerce' ); ?></button>
				<?php if ( ! empty( $data['description'] ) ) : ?>
					<p class="description"><?php echo wp_kses_post( $data['description'] ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
		return ob_get_clean();
	}

	public function validate_bpcf_image_field( $key, $value ) {
		return esc_url_raw( (string) $value );
	}

	/** Help text with direct Paddle links for the credential fields. */
	protected static function key_help( $mode, $what ) {
		$dash = BPCF_API::dashboard_url( $mode );
		$auth = '<a href="' . esc_url( $dash . '/authentication-v2' ) . '" target="_blank" rel="noopener">';
		$note = '<a href="' . esc_url( $dash . '/notifications-v2' ) . '" target="_blank" rel="noopener">';
		$name = 'sandbox' === $mode ? __( 'Paddle Sandbox', 'bindu-checkout-for-paddle-and-woocommerce' ) : __( 'Paddle', 'bindu-checkout-for-paddle-and-woocommerce' );

		switch ( $what ) {
			case 'api':
				return sprintf(
					/* translators: 1: opening link 2: closing link 3: docs link 4: product name */
					__( '%4$s → %1$sDeveloper tools → Authentication%2$s → <em>API keys</em> → <strong>New API key</strong>. Give it read &amp; write access to Products, Prices, Transactions, Customers, Adjustments (refunds) and Notification settings, then paste it here. <a href="%3$s" target="_blank" rel="noopener">How to create an API key</a>', 'bindu-checkout-for-paddle-and-woocommerce' ),
					$auth,
					'</a>',
					'https://developer.paddle.com/api-reference/about/api-keys',
					$name
				);
			case 'token':
				return sprintf(
					/* translators: 1: opening link 2: closing link 3: docs link 4: product name */
					__( '%4$s → %1$sDeveloper tools → Authentication%2$s → <em>Client-side tokens</em> → <strong>New client-side token</strong>. Safe to use in the browser. <a href="%3$s" target="_blank" rel="noopener">About client-side tokens</a>', 'bindu-checkout-for-paddle-and-woocommerce' ),
					$auth,
					'</a>',
					'https://developer.paddle.com/paddlejs/client-side-tokens',
					$name
				);
			case 'secret':
				return sprintf(
					/* translators: 1: opening link 2: closing link 3: docs link */
					__( 'Filled in automatically when the webhook is created. To copy it by hand: %1$sDeveloper tools → Notifications%2$s → your destination → <em>Secret key</em>. <a href="%3$s" target="_blank" rel="noopener">About webhooks</a>', 'bindu-checkout-for-paddle-and-woocommerce' ),
					$note,
					'</a>',
					'https://developer.paddle.com/webhooks/overview'
				);
			case 'enable':
				return sprintf(
					/* translators: 1: signup link */
					__( 'Test payments without real money. Needs a separate account: <a href="%1$s" target="_blank" rel="noopener">create a Paddle Sandbox account</a>. While this is ticked, all checkouts use the sandbox keys below; untick it to go live.', 'bindu-checkout-for-paddle-and-woocommerce' ),
					'https://sandbox-vendors.paddle.com/signup'
				);
		}
		return '';
	}

	/** Header, setup checklist and restrictions above the settings table. */
	public function admin_options() {
		$mode     = BPCF_API::mode();
		$dash     = BPCF_API::dashboard_url( $mode );
		$has_keys = BPCF_API::has_keys( $mode );
		$ids      = BPCF_API::webhook_ids();
		$hook_ok  = ! empty( $ids[ $mode ] );
		$ext      = 'target="_blank" rel="noopener"';
		?>
		<div class="bpcf-settings">
			<div class="bpcf-hero">
				<div class="bpcf-hero-icon"><span class="dashicons dashicons-money-alt"></span></div>
				<div>
					<h1><?php esc_html_e( 'Bindu Checkout for Paddle and WooCommerce', 'bindu-checkout-for-paddle-and-woocommerce' ); ?></h1>
					<p><?php esc_html_e( 'Accept payments in WooCommerce with Paddle.', 'bindu-checkout-for-paddle-and-woocommerce' ); ?></p>
				</div>
				<div class="bpcf-chips">
					<span class="bpcf-chip"><?php esc_html_e( 'Free', 'bindu-checkout-for-paddle-and-woocommerce' ); ?> v<?php echo esc_html( BPCF_VERSION ); ?></span>
					<?php if ( $has_keys ) : // Show the mode only once keys exist for it. ?>
						<span class="bpcf-chip"><?php echo esc_html( 'sandbox' === $mode ? __( 'Sandbox mode', 'bindu-checkout-for-paddle-and-woocommerce' ) : __( 'Live mode', 'bindu-checkout-for-paddle-and-woocommerce' ) ); ?></span>
					<?php endif; ?>
					<span class="bpcf-chip <?php echo $has_keys ? 'ok' : 'bad'; ?>"><?php echo esc_html( $has_keys ? __( 'Keys saved', 'bindu-checkout-for-paddle-and-woocommerce' ) : __( 'Keys missing', 'bindu-checkout-for-paddle-and-woocommerce' ) ); ?></span>
					<span class="bpcf-chip <?php echo $hook_ok ? 'ok' : 'bad'; ?>"><?php echo esc_html( $hook_ok ? __( 'Webhook connected', 'bindu-checkout-for-paddle-and-woocommerce' ) : __( 'Webhook not created', 'bindu-checkout-for-paddle-and-woocommerce' ) ); ?></span>
				</div>
			</div>

			<div class="bpcf-grid">
				<div class="bpcf-card">
					<h2><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e( 'Quick setup', 'bindu-checkout-for-paddle-and-woocommerce' ); ?></h2>
					<ol class="bpcf-steps">
						<li>
							<?php
							printf(
								/* translators: 1: sandbox signup link */
								wp_kses_post( __( 'Create a Paddle account. For testing use a <a href="%1$s" target="_blank" rel="noopener">Paddle Sandbox account</a>.', 'bindu-checkout-for-paddle-and-woocommerce' ) ),
								'https://sandbox-vendors.paddle.com/signup'
							);
							?>
						</li>
						<li>
							<?php
							printf(
								/* translators: 1: authentication url */
								wp_kses_post( __( 'Open <a href="%1$s" target="_blank" rel="noopener">Developer tools → Authentication</a>. Create an <strong>API key</strong> and a <strong>client-side token</strong> and paste both below.', 'bindu-checkout-for-paddle-and-woocommerce' ) ),
								esc_url( $dash . '/authentication-v2' )
							);
							?>
						</li>
						<li>
							<?php
							printf(
								/* translators: 1: checkout settings url 2: site url */
								wp_kses_post( __( '<strong>Required:</strong> open <a href="%1$s" target="_blank" rel="noopener">Checkout → Checkout settings</a> and set <em>Default payment link</em> to <code>%2$s</code>. Without it Paddle refuses to create any checkout.', 'bindu-checkout-for-paddle-and-woocommerce' ) ),
								esc_url( $dash . '/checkout-settings' ),
								esc_html( home_url( '/' ) )
							);
							?>
						</li>
						<li><?php echo wp_kses_post( __( 'Press <strong>Save changes</strong>. The webhook is created in Paddle automatically (the site must be reachable over public HTTPS).', 'bindu-checkout-for-paddle-and-woocommerce' ) ); ?></li>
						<li><?php echo wp_kses_post( __( 'Place a test order. That is it: every option below already has a sensible default.', 'bindu-checkout-for-paddle-and-woocommerce' ) ); ?></li>
					</ol>
				</div>

				<div class="bpcf-card">
					<h2><span class="dashicons dashicons-warning"></span><?php esc_html_e( 'Good to know', 'bindu-checkout-for-paddle-and-woocommerce' ); ?></h2>
					<ul class="bpcf-notes-list">
						<li>
							<?php
							printf(
								wp_kses_post( __( 'Live payments need your domain to be approved by Paddle first (Paddle dashboard → <em>Checkout</em> → <em>Website approval</em>). <a href="%s" target="_blank" rel="noopener">Read how</a>.', 'bindu-checkout-for-paddle-and-woocommerce' ) ),
								'https://developer.paddle.com/build/transactions/default-payment-link'
							);
							?>
						</li>
						<li><?php esc_html_e( 'Paddle collects and remits tax itself, so WooCommerce tax settings are ignored for Paddle payments.', 'bindu-checkout-for-paddle-and-woocommerce' ); ?></li>
						<li>
							<?php
							printf(
								wp_kses_post( __( 'Your currency must be <a href="%s" target="_blank" rel="noopener">supported by Paddle</a>.', 'bindu-checkout-for-paddle-and-woocommerce' ) ),
								'https://developer.paddle.com/concepts/sell/supported-currencies'
							);
							?>
						</li>
						<li>
							<?php
							printf(
								/* translators: 1: folder 2: logs url */
								wp_kses_post( __( 'Logs are saved in <code>%1$s</code>. <a href="%2$s">View logs</a>', 'bindu-checkout-for-paddle-and-woocommerce' ) ),
								esc_html( BPCF_Logger::dir() ),
								esc_url( admin_url( 'admin.php?page=bpcf-logs' ) )
							);
							?>
						</li>
					</ul>
				</div>
			</div>

			<div class="bpcf-card bpcf-pro-card">
				<h2><span class="dashicons dashicons-lock"></span><?php esc_html_e( 'Unlock more with Bindu Paddle Checkout Pro', 'bindu-checkout-for-paddle-and-woocommerce' ); ?></h2>
				<ul class="bpcf-pro-list">
					<li><?php esc_html_e( 'Subscriptions and recurring products, with the Paddle Subscriptions list and the My Account tab', 'bindu-checkout-for-paddle-and-woocommerce' ); ?></li>
					<li><?php esc_html_e( 'Paddle product and price connection in the product editor, variations and Restrict mode', 'bindu-checkout-for-paddle-and-woocommerce' ); ?></li>
					<li><?php esc_html_e( 'Order buttons on the single product and archive pages', 'bindu-checkout-for-paddle-and-woocommerce' ); ?></li>
					<li><?php esc_html_e( 'Instant Checkout block and shortcodes', 'bindu-checkout-for-paddle-and-woocommerce' ); ?></li>
					<li><?php esc_html_e( 'VAT Invoice and the VAT number field', 'bindu-checkout-for-paddle-and-woocommerce' ); ?></li>
				</ul>
				<a class="button button-primary" href="<?php echo esc_url( BPCF_PRO_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Get Pro', 'bindu-checkout-for-paddle-and-woocommerce' ); ?></a>
			</div>

			<div class="bpcf-fields">
				<?php parent::admin_options(); ?>
			</div>
		</div>
		<?php
	}

	/** Locked (Pro only) row: shows the feature with a disabled control. Nothing is posted or saved. */
	public function generate_bpcf_pro_html( $key, $data ) {
		$control = $data['control'] ?? 'checkbox';
		$label   = $data['label'] ?? '';
		ob_start();
		?>
		<tr valign="top" class="bpcf-pro-row">
			<th scope="row" class="titledesc">
				<label><?php echo esc_html( $data['title'] ); ?></label>
				<span class="bpcf-pro-badge"><?php esc_html_e( 'PRO', 'bindu-checkout-for-paddle-and-woocommerce' ); ?></span>
			</th>
			<td class="forminp">
				<fieldset disabled="disabled" aria-disabled="true">
					<?php if ( 'text' === $control ) : ?>
						<input type="text" class="input-text regular-input" value="<?php echo esc_attr( $label ); ?>" disabled="disabled" />
					<?php elseif ( 'select' === $control ) : ?>
						<select disabled="disabled"><option><?php echo esc_html( $label ); ?></option></select>
					<?php else : ?>
						<label><input type="checkbox" disabled="disabled" /> <?php echo esc_html( $label ); ?></label>
					<?php endif; ?>
				</fieldset>
				<?php if ( ! empty( $data['description'] ) ) : ?>
					<p class="description"><?php echo wp_kses_post( $data['description'] ); ?></p>
				<?php endif; ?>
				<p class="description bpcf-pro-note"><a href="<?php echo esc_url( BPCF_PRO_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Available in Bindu Paddle Checkout Pro', 'bindu-checkout-for-paddle-and-woocommerce' ); ?> &rarr;</a></p>
			</td>
		</tr>
		<?php
		return ob_get_clean();
	}

	public function validate_bpcf_pro_field( $key, $value ) {
		return '';
	}

	/** Custom field: webhook URL + status + delete button. */
	public function generate_bpcf_webhook_html( $key, $data ) {
		$mode   = $data['mode'];
		$ids    = BPCF_API::webhook_ids();
		$id     = $ids[ $mode ] ?? '';
		$url    = BPCF_Webhook::url( $mode );
		$field  = $this->get_field_key( $key );
		ob_start();
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><label><?php echo esc_html( $data['title'] ); ?></label></th>
			<td class="forminp">
				<input type="text" class="regular-text" readonly value="<?php echo esc_attr( $url ); ?>" style="width:100%;max-width:420px" />
				<p style="margin-top:8px">
					<input type="text" class="regular-text" readonly value="<?php echo esc_attr( $id ); ?>" placeholder="<?php esc_attr_e( 'Webhook ID', 'bindu-checkout-for-paddle-and-woocommerce' ); ?>" style="max-width:300px" />
					<?php if ( $id ) : ?>
						<span style="color:#00a32a" class="dashicons dashicons-yes-alt"></span>
						<button type="button" class="button bpcf-delete-webhook" data-mode="<?php echo esc_attr( $mode ); ?>"><?php esc_html_e( 'Delete', 'bindu-checkout-for-paddle-and-woocommerce' ); ?></button>
					<?php else : ?>
						<span style="color:#d63638" class="dashicons dashicons-dismiss"></span>
					<?php endif; ?>
				</p>
				<?php if ( ! $id ) : ?>
					<p class="description" style="color:#d63638"><?php esc_html_e( 'Webhook has not been created yet. Make sure the API key is correct, then press Save changes.', 'bindu-checkout-for-paddle-and-woocommerce' ); ?></p>
				<?php endif; ?>
				<input type="hidden" name="<?php echo esc_attr( $field ); ?>" value="" />
			</td>
		</tr>
		<?php
		return ob_get_clean();
	}

	public function validate_bpcf_webhook_field( $key, $value ) {
		return '';
	}

	public function process_admin_options() {
		$saved = parent::process_admin_options();
		// Locked Pro rows and the webhook row are display only: do not keep them in the saved settings.
		$changed = false;
		foreach ( $this->get_form_fields() as $key => $field ) {
			if ( in_array( $field['type'] ?? '', array( 'bpcf_pro', 'bpcf_webhook' ), true ) && isset( $this->settings[ $key ] ) ) {
				unset( $this->settings[ $key ] );
				$changed = true;
			}
		}
		if ( $changed ) {
			update_option( $this->get_option_key(), $this->settings, 'yes' );
		}
		foreach ( array( 'live', 'sandbox' ) as $mode ) {
			$this->maybe_create_webhook( $mode );
		}
		return $saved;
	}

	protected function maybe_create_webhook( $mode ) {
		if ( '' === BPCF_API::api_key( $mode ) ) {
			return;
		}
		$ids = BPCF_API::webhook_ids();
		if ( ! empty( $ids[ $mode ] ) ) {
			// Existing webhook: make sure it listens to every event we need.
			BPCF_API::request( 'PATCH', '/notification-settings/' . rawurlencode( $ids[ $mode ] ), array( 'subscribed_events' => BPCF_Webhook::events() ), $mode );
			return;
		}

		$res = BPCF_API::request(
			'POST',
			'/notification-settings',
			array(
				'description'       => 'Bindu Checkout for Paddle and WooCommerce (' . home_url() . ')',
				'destination'       => BPCF_Webhook::url( $mode ),
				'type'              => 'url',
				'active'            => true,
				'traffic_source'    => 'all',
				'subscribed_events' => BPCF_Webhook::events(),
			),
			$mode
		);

		if ( is_wp_error( $res ) ) {
			WC_Admin_Settings::add_error( sprintf( /* translators: 1: mode 2: error */ __( 'Could not create the %1$s webhook: %2$s', 'bindu-checkout-for-paddle-and-woocommerce' ), $mode, $res->get_error_message() ) );
			return;
		}

		$ids[ $mode ] = $res['id'] ?? '';
		update_option( 'bpc_webhook_ids', $ids, false );
		if ( ! empty( $res['endpoint_secret_key'] ) ) {
			$this->update_option( $mode . '_webhook_secret', $res['endpoint_secret_key'] );
		}
	}

	public function ajax_delete_webhook() {
		check_ajax_referer( 'bpcf_settings', 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( __( 'Not allowed.', 'bindu-checkout-for-paddle-and-woocommerce' ), 403 );
		}
		$mode = isset( $_POST['mode'] ) && 'sandbox' === $_POST['mode'] ? 'sandbox' : 'live';
		$ids  = BPCF_API::webhook_ids();
		if ( ! empty( $ids[ $mode ] ) ) {
			$res = BPCF_API::request( 'DELETE', '/notification-settings/' . rawurlencode( $ids[ $mode ] ), null, $mode );
			// 404 means it is already gone in Paddle; anything else is a real error.
			if ( is_wp_error( $res ) && 404 !== (int) ( $res->get_error_data()['status'] ?? 0 ) ) {
				wp_send_json_error( $res->get_error_message() );
			}
			unset( $ids[ $mode ] );
			update_option( 'bpc_webhook_ids', $ids, false );
			$this->update_option( $mode . '_webhook_secret', '' );
		}
		wp_send_json_success();
	}

	public function admin_assets( $hook ) {
		if ( 'woocommerce_page_wc-settings' !== $hook || ( $_GET['section'] ?? '' ) !== $this->id ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'bpcf-admin-ui', BPCF_URL . 'assets/admin-ui.css', array(), BPCF_VERSION );
		wp_enqueue_script( 'bpcf-settings', BPCF_URL . 'assets/admin-settings.js', array( 'jquery' ), BPCF_VERSION, true );
		wp_localize_script( 'bpcf-settings', 'bpcfSettings', array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'bpcf_settings' ),
			'confirm' => __( 'Delete this webhook from Paddle?', 'bindu-checkout-for-paddle-and-woocommerce' ),
			'pick'    => __( 'Select gateway icon', 'bindu-checkout-for-paddle-and-woocommerce' ),
			'use'     => __( 'Use this image', 'bindu-checkout-for-paddle-and-woocommerce' ),
		) );
	}

	/** Enabled and configured for the active mode (no cart needed). */
	public static function ready() {
		$mode = BPCF_API::mode();
		return 'yes' === BPCF_API::get( 'enabled', 'yes' ) && '' !== BPCF_API::api_key( $mode ) && '' !== BPCF_API::client_token( $mode );
	}

	/** Availability. */
	public function is_available() {
		if ( ! parent::is_available() ) {
			return false;
		}
		$mode = BPCF_API::mode();
		if ( '' === BPCF_API::api_key( $mode ) || '' === BPCF_API::client_token( $mode ) ) {
			return false;
		}
		return true;
	}

	/** Build the Paddle transaction and send the customer to the payment page. */
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return array( 'result' => 'failure' );
		}

		$items = BPCF_Checkout::build_items(
			$order,
			$this->get_option( 'default_tax_category', 'standard' ),
			$this->get_option( 'default_tax_mode', 'account_setting' )
		);
		if ( is_wp_error( $items ) ) {
			wc_add_notice( $items->get_error_message(), 'error' );
			return array( 'result' => 'failure' );
		}

		$payload = array(
			'items'           => $items['items'],
			'collection_mode' => 'automatic',
			'custom_data'     => array(
				'order_id'  => (string) $order->get_id(),
				'order_key' => $order->get_order_key(),
				'site'      => home_url(),
			),
		);
		if ( $items['needs_currency'] || 'store' === $this->get_option( 'currency_type', 'dynamic' ) ) {
			$payload['currency_code'] = strtoupper( $order->get_currency() );
		}
		if ( 'billed' === $this->get_option( 'checkout_status', 'billed' ) ) {
			BPCF_Checkout::attach_customer( $order, $payload );
		}

		$txn = BPCF_API::create_transaction( $payload );
		if ( is_wp_error( $txn ) || empty( $txn['id'] ) ) {
			$msg = is_wp_error( $txn ) ? $txn->get_error_message() : __( 'Paddle did not return a transaction.', 'bindu-checkout-for-paddle-and-woocommerce' );
			if ( false !== stripos( $msg, 'default payment link' ) ) {
				$msg = sprintf(
					/* translators: 1: dashboard url 2: site url */
					__( 'Paddle needs a "Default payment link" before it can create a checkout. Open %1$s → Checkout → Checkout settings → Default payment link, enter %2$s, save, then try again.', 'bindu-checkout-for-paddle-and-woocommerce' ),
					BPCF_API::dashboard_url(),
					home_url( '/' )
				);
			}
			BPCF_Logger::log( 'error', 'checkout', 'Transaction could not be created for order #' . $order->get_id() . ': ' . $msg );
			$order->add_order_note( 'Paddle: ' . $msg );
			wc_add_notice( __( 'Payment error: ', 'bindu-checkout-for-paddle-and-woocommerce' ) . $msg, 'error' );
			return array( 'result' => 'failure' );
		}

		BPCF_Logger::log( 'info', 'checkout', 'Transaction ' . $txn['id'] . ' created for order #' . $order->get_id() );
		$order->update_meta_data( '_bpc_transaction_id', $txn['id'] );
		$order->update_meta_data( '_bpc_mode', BPCF_API::mode() );
		$order->add_order_note( sprintf( /* translators: %s: transaction id */ __( 'Paddle transaction %s created. Waiting for payment.', 'bindu-checkout-for-paddle-and-woocommerce' ), $txn['id'] ) );
		$order->save();

		return array(
			'result'      => 'success',
			'redirect'    => BPCF_Checkout::pay_url( $order ), // Fallback only: normally the overlay opens in place.
			'bpcf_txn'     => $txn['id'],
			'bpcf_success' => $order->get_checkout_order_received_url(),
		);
	}

	/**
	 * Refund through Paddle (WooCommerce → order → Refund → "Refund via Paddle [Bindu]").
	 * Creates a Paddle adjustment (action = refund) for the order's transaction.
	 */
	public function process_refund( $order_id, $amount = null, $reason = '' ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return new WP_Error( 'bpcf_refund', __( 'Order not found.', 'bindu-checkout-for-paddle-and-woocommerce' ) );
		}
		$txn_id = $order->get_meta( '_bpc_transaction_id' );
		if ( ! $txn_id ) {
			return new WP_Error( 'bpcf_refund', __( 'This order has no Paddle transaction to refund.', 'bindu-checkout-for-paddle-and-woocommerce' ) );
		}
		$amount = (float) $amount;
		if ( $amount <= 0 ) {
			return new WP_Error( 'bpcf_refund', __( 'Enter a refund amount greater than zero.', 'bindu-checkout-for-paddle-and-woocommerce' ) );
		}
		$mode = $order->get_meta( '_bpc_mode' ) ? $order->get_meta( '_bpc_mode' ) : BPCF_API::mode();
		$tx   = BPCF_API::request( 'GET', '/transactions/' . rawurlencode( $txn_id ), null, $mode );
		if ( is_wp_error( $tx ) ) {
			return $tx;
		}
		$lines = $tx['details']['line_items'] ?? array();
		if ( empty( $lines ) ) {
			return new WP_Error( 'bpcf_refund', __( 'Paddle returned no line items for this transaction.', 'bindu-checkout-for-paddle-and-woocommerce' ) );
		}

		// WooCommerce has already saved this refund before calling the gateway, so earlier refunds = total refunded minus this amount.
		// WooCommerce itself already checked that the amount is not more than what is available.
		$total      = (float) $order->get_total();
		$prior_refs = max( 0, (float) $order->get_total_refunded() - $amount );

		$payload = array(
			'action'         => 'refund',
			'transaction_id' => $txn_id,
			'reason'         => '' !== trim( (string) $reason ) ? wp_strip_all_tags( $reason ) : __( 'Refund', 'bindu-checkout-for-paddle-and-woocommerce' ),
		);

		if ( $prior_refs < 0.005 && abs( $amount - $total ) < 0.005 ) {
			// Whole order.
			$payload['type'] = 'full';
		} else {
			// Partial: split the amount across the line items in proportion to what each one paid.
			$ratio = $total > 0 ? $amount / $total : 0;
			$items = array();
			foreach ( $lines as $line ) {
				$t   = $line['totals'] ?? array();
				$net = (float) ( $t['subtotal'] ?? 0 ) - (float) ( $t['discount'] ?? 0 );
				$val = (int) round( $net * $ratio );
				if ( $val > 0 && ! empty( $line['id'] ) ) {
					$items[] = array(
						'item_id' => $line['id'],
						'type'    => 'partial',
						'amount'  => (string) $val,
					);
				}
			}
			if ( empty( $items ) ) {
				return new WP_Error( 'bpcf_refund', __( 'The refund amount is too small to send to Paddle.', 'bindu-checkout-for-paddle-and-woocommerce' ) );
			}
			$payload['type']  = 'partial';
			$payload['items'] = $items;
		}

		$adj = BPCF_API::request( 'POST', '/adjustments', $payload, $mode );
		if ( is_wp_error( $adj ) ) {
			BPCF_Logger::log( 'error', 'refund', 'Refund failed for order #' . $order->get_id() . ': ' . $adj->get_error_message() );
			return $adj;
		}

		$order->add_order_note(
			sprintf(
				/* translators: 1: amount 2: adjustment id 3: status */
				__( 'Refund of %1$s sent to Paddle (adjustment %2$s, status: %3$s).', 'bindu-checkout-for-paddle-and-woocommerce' ),
				wc_price( $amount, array( 'currency' => $order->get_currency() ) ),
				$adj['id'] ?? '',
				$adj['status'] ?? 'pending_approval'
			)
		);
		BPCF_Logger::log( 'info', 'refund', 'Refund ' . ( $adj['id'] ?? '' ) . ' created for order #' . $order->get_id() );
		return true;
	}
}
