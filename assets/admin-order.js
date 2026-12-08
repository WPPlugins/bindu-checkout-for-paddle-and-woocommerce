jQuery(function ($) {
	var cfg = window.bpcfOrder || {};
	$(document).on('click', '#bpcf-refresh-meta', function () {
		var $b = $(this).prop('disabled', true);
		$.post(cfg.ajaxUrl, { action: 'bpcf_refresh_meta', order_id: $b.data('order'), nonce: $b.data('nonce') })
			.done(function (r) {
				if (r && r.success) { window.location.reload(); } else { window.alert((r && r.data) || cfg.error); $b.prop('disabled', false); }
			})
			.fail(function () { window.alert(cfg.failed); $b.prop('disabled', false); });
	});
});
