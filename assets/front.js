jQuery(function ($) {
	function startPayment($b, data) {
		$b.prop('disabled', true);
		$.post(bpcfFront.url, data)
			.done(function (r) {
				if (!(r && r.success)) {
					window.alert((r && r.data) || bpcfFront.failed);
					$b.prop('disabled', false);
					return;
				}
				var d = r.data;
				if (d.txn && window.BPCFPaddle) {
					window.BPCFPaddle.open(d.txn, {
						successUrl: d.successUrl,
						onClose: function () { $b.prop('disabled', false); },
						onError: function (m) { window.alert(m); $b.prop('disabled', false); }
					}).catch(function () { window.location.href = d.redirect; });
				} else {
					window.location.href = d.redirect;
				}
			})
			.fail(function () { window.alert(bpcfFront.failed); $b.prop('disabled', false); });
	}

	/* Cart page: "Pay with Paddle". */
	$(document).on('click', '.bpcf-buy', function (e) {
		e.preventDefault();
		startPayment($(this), { nonce: bpcfFront.nonce });
	});
});
