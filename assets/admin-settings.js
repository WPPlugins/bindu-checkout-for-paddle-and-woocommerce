jQuery(function ($) {
	$(document).on('click', '.bpcf-delete-webhook', function () {
		if (!window.confirm(bpcfSettings.confirm)) { return; }
		var $btn = $(this).prop('disabled', true);
		$.post(bpcfSettings.ajaxUrl, { action: 'bpcf_delete_webhook', nonce: bpcfSettings.nonce, mode: $btn.data('mode') })
			.done(function (r) {
				if (r && r.success) { window.location.reload(); } else { window.alert((r && r.data) || 'Error'); $btn.prop('disabled', false); }
			})
			.fail(function () { window.alert('Request failed'); $btn.prop('disabled', false); });
	});

	var frame;
	$(document).on('click', '.bpcf-image-select', function (e) {
		e.preventDefault();
		var $cell = $(this).closest('.bpcf-image-field');
		frame = wp.media({ title: bpcfSettings.pick, button: { text: bpcfSettings.use }, multiple: false, library: { type: 'image' } });
		frame.on('select', function () {
			var att = frame.state().get('selection').first().toJSON();
			$cell.find('.bpcf-image-input').val(att.url);
			$cell.find('.bpcf-image-preview').html($('<img alt=""/>').attr('src', att.url).css({ maxHeight: 48, width: 'auto', border: '1px solid #dcdcde', padding: 4, background: '#fff' }));
			$cell.find('.bpcf-image-remove').show();
		});
		frame.open();
	});
	$(document).on('click', '.bpcf-image-remove', function (e) {
		e.preventDefault();
		var $cell = $(this).closest('.bpcf-image-field');
		$cell.find('.bpcf-image-input').val('');
		$cell.find('.bpcf-image-preview').empty();
		$(this).hide();
	});
});
