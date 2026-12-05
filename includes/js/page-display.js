/*
 * Nextion display page
 */

var nxAjax = '/functions/ajax_nextion.php';

$(function() {
	nxPoll();
	setInterval(nxPoll, 5000);

	$('#nxForm').on('submit', function(e) {
		e.preventDefault();
		var cfg = {
			enabled: $('#nxEnabled').is(':checked'),
			port: $('#nxPort').val(),
			baud: $('#nxBaud').val(),
			radio_port: $('#nxRadioPort').val(),
			page_ready: $('#nxPageReady').val(),
			page_shutdown: $('#nxPageShutdown').val(),
			objects: {},
			texts: {},
			buttons: []
		};
		$('.nx-text').each(function() { cfg.texts[$(this).data('key')] = $(this).val(); });
		$('.nx-object').each(function() { cfg.objects[$(this).data('field')] = $(this).val(); });
		$('.nx-button').each(function() {
			cfg.buttons.push({ code: $(this).find('.nb-code').val(), action: $(this).find('.nb-action').val() });
		});
		var $btn = $('#nxSave').prop('disabled', true);
		$.post(nxAjax, { action: 'save', config: JSON.stringify(cfg) }, function(res) {
			if (nxCheckLogin(res)) { return; }
			if (res.status === 'invalid') {
				$('#nxErrors').html('<div class="alert alert-danger"><ul>' + res.errors.map(function(m) {
					return '<li>' + nxEscape(m) + '</li>';
				}).join('') + '</ul></div>');
				return;
			}
			$('#nxErrors').empty();
			if (res.status === 'success') {
				orpNotify('success', nxText.saved, res.uart_changed ? nxText.uartReboot : nxText.savedText);
			} else {
				orpNotify('error', nxText.error, res.msg || '');
			}
			setTimeout(nxPoll, 1500);
		}, 'json').always(function() { $btn.prop('disabled', false); });
	});

	$('#nxReboot').on('click', function() {
		if (!confirm(nxText.rebootConfirm)) { return; }
		$(this).prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> ' + nxEscape(nxText.rebooting));
		$.post('/functions/ajax_system.php', { post_service: 'system', post_option: 'restart' });
	});

	$('#nxUartOff').on('click', function() {
		if (!confirm(nxText.uartOffConfirm)) { return; }
		$.post(nxAjax, { action: 'uart_off' }, function(res) {
			if (nxCheckLogin(res)) { return; }
			if (res.status !== 'success') { orpNotify('error', nxText.error, res.msg || ''); }
			nxPoll();
		}, 'json');
	});
});


function nxPoll() {
	$.getJSON(nxAjax, { action: 'state' }, function(res) {
		if (nxCheckLogin(res)) { return; }
		var html = '';
		if (res.service === 'active') {
			html += '<span class="label label-success nx-label"><i class="fa fa-check"></i> ' + nxEscape(nxText.running) + '</span> ';
		} else if ($('#nxEnabled').is(':checked')) {
			html += '<span class="label label-danger nx-label">' + nxEscape(nxText.stopped) + '</span> ';
		} else {
			html += '<span class="label label-default nx-label">' + nxEscape(nxText.disabled) + '</span> ';
		}
		if (res.uart.reboot_required) {
			html += '<div class="alert alert-warning nx-alert"><i class="fa fa-exclamation-triangle"></i> ' + nxEscape(nxText.uartReboot) + '</div>';
		} else if (res.uart.active) {
			html += '<span class="label label-info nx-label">' + nxEscape(nxText.uartActive) + '</span>';
		}
		$('#nxStatus').html(html);
		$('#nxReboot').toggle(!!res.uart.reboot_required);
		$('#nxUartOff').toggle(!!res.uart.configured);
	});
}


function nxCheckLogin(res) {
	if (res && res.login === 'timeout') {
		orpNotify('error', notify_LoggedOutTitle, notify_LoggedOutText);
		setTimeout(function() { window.location.href = '/index.php'; }, 2000);
		return true;
	}
	return false;
}


function nxEscape(s) {
	return String(s).replace(/[&<>"']/g, function(c) {
		return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
	});
}
