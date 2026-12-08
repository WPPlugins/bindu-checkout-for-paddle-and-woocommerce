/* Opens the Paddle overlay for a transaction, straight from the page (no intermediate screen). */
(function ($) {
	var cfg = window.bpcfPaddle || {};
	var loading = null, inited = false, current = null;

	function load() {
		if (window.Paddle) { return Promise.resolve(); }
		if (loading) { return loading; }
		loading = new Promise(function (resolve, reject) {
			var s = document.createElement('script');
			s.src = 'https://cdn.paddle.com/paddle/v2/paddle.js';
			s.onload = resolve;
			s.onerror = function () { reject(new Error('Paddle.js could not be loaded')); };
			document.head.appendChild(s);
		});
		return loading;
	}

	function init() {
		if (inited) { return; }
		if (cfg.env === 'sandbox') { window.Paddle.Environment.set('sandbox'); }
		window.Paddle.Initialize({
			token: cfg.token,
			eventCallback: function (e) { if (current) { current(e); } }
		});
		inited = true;
	}

	window.BPCFPaddle = {
		open: function (txn, opts) {
			opts = opts || {};
			return load().then(function () {
				init();
				var completed = false;
				current = function (e) {
					if (!e || !e.name) { return; }
					if (e.name === 'checkout.completed') {
						completed = true;
						if (opts.onComplete) { opts.onComplete(); }
						if (opts.successUrl) { window.location.href = opts.successUrl; }
					} else if (e.name === 'checkout.closed') {
						if (!completed && opts.onClose) { opts.onClose(); }
					} else if (e.name === 'checkout.error') {
						var d = (e.error && e.error.detail) || (e.data && e.data.error && e.data.error.detail) || 'Checkout error';
						if (opts.onError) { opts.onError(d); }
					}
				};
				var settings = { displayMode: 'overlay', theme: cfg.theme, variant: cfg.variant, successUrl: opts.successUrl, showAddDiscounts: !!cfg.discount };
				if (opts.inlineTarget) {
					settings.displayMode = 'inline';
					settings.frameTarget = opts.inlineTarget;
					settings.frameInitialHeight = opts.frameHeight || 450;
					settings.frameStyle = 'width:100%; min-width:312px; background-color:transparent; border:none;';
				}
				window.Paddle.Checkout.open({ transactionId: txn, settings: settings });
			});
		}
	};

	/* Classic checkout: open the overlay instead of redirecting. */
	$(function () {
		var $form = $('form.checkout');
		if (!$form.length) { return; }
		// NOTE: returning false from this handler makes WooCommerce print its generic
		// "There was an error processing your order" notice, so we neutralise the redirect instead.
		$form.on('checkout_place_order_success', function (ev, result) {
			if (!result || !result.bpcf_txn) { return; }
			var fallback = result.redirect;
			result.redirect = '#bpcf-paddle'; // a hash change: the page stays where it is
			var $frame = $('.checkout-container-bpcf-main');
			var inline = cfg.type === 'inline' && $frame.length;
			window.BPCFPaddle.open(result.bpcf_txn, {
				successUrl: result.bpcf_success,
				inlineTarget: inline ? 'checkout-container-bpcf-main' : '',
				onError: function (m) { window.alert(m); }
			}).catch(function () { window.location.href = fallback; });
			$form.removeClass('processing');
			if ($.fn.unblock) { $form.unblock(); }
		});
	});

	/* Button template on the checkout "place order" button while Paddle is the selected method. */
	function applyTemplate() {
		if (!cfg.tpl) { return; }
		var cls = 'bpcf-tpl-' + cfg.tpl;
		var $classic = $('#place_order');
		if ($classic.length) {
			$classic.toggleClass(cls, $('input[name=payment_method]:checked').val() === 'bindu_paddle');
		}
		var $block = $('.wc-block-components-checkout-place-order-button');
		if ($block.length) {
			var checked = $('.wc-block-components-radio-control__input:checked').filter(function () { return this.value === 'bindu_paddle'; }).length;
			$block.toggleClass(cls, checked > 0);
		}
	}
	$(document.body).on('payment_method_selected updated_checkout', applyTemplate);
	$(document).on('change', applyTemplate);
	$(applyTemplate);
	if (window.MutationObserver) {
		var t;
		new MutationObserver(function () { clearTimeout(t); t = setTimeout(applyTemplate, 60); }).observe(document.body, { childList: true, subtree: true });
	}
})(jQuery);
