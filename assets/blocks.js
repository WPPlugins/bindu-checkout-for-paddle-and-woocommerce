(function () {
	var registry = window.wc && window.wc.wcBlocksRegistry;
	if (!registry) { return; }
	var s = window.wc.wcSettings.getSetting('bindu_paddle_data', {});
	var decode = window.wp.htmlEntities.decodeEntities;
	var el = window.wp.element.createElement;
	var useEffect = window.wp.element.useEffect;
	var label = decode(s.title || 'Pay with Paddle');

	var Content = function (props) {
		var onSuccess = props.eventRegistration.onCheckoutSuccess;
		var resp = props.emitResponse;

		useEffect(function () {
			var unsubscribe = onSuccess(function (data) {
				var d = (data && data.processingResponse && data.processingResponse.paymentDetails) || {};
				if (!d.bpcf_txn || !window.BPCFPaddle) { return true; } // fall back to the normal redirect

				// Keep checkout "busy" while the Paddle overlay is open.
				return new Promise(function (resolve) {
					var done = false;
					function fail(message) {
						if (done) { return; }
						done = true;
						resolve({ type: 'failure', message: message, messageContext: resp.noticeContexts.PAYMENTS, retry: true });
					}
					window.BPCFPaddle.open(d.bpcf_txn, {
						successUrl: d.bpcf_success,
						onComplete: function () { done = true; },
						onClose: function () { fail(s.cancelled || 'The payment was not completed.'); },
						onError: function (m) { fail(m); }
					}).catch(function () { if (!done) { done = true; resolve(true); } });
				});
			});
			return unsubscribe;
		}, [onSuccess, resp]);

		return el('div', null, decode(s.description || ''));
	};

	registry.registerPaymentMethod({
		name: 'bindu_paddle',
		label: el('span', null, label),
		content: el(Content),
		edit: el(Content),
		canMakePayment: function () { return true; },
		ariaLabel: label,
		placeOrderButtonLabel: s.button ? decode(s.button) : undefined,
		supports: { features: s.supports || ['products'] }
	});
})();
