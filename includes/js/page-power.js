/*
 * Power / emergency operation page
 */

var powerAjax = '/functions/ajax_power.php';

$(function() {
	powerPoll();
	setInterval(powerPoll, 3000);

	$('.power-test-btn').on('click', function() {
		$.post(powerAjax, { action: 'test', mode: $(this).data('mode') }, function(res) {
			if (powerCheckLogin(res)) { return; }
			if (res.status !== 'success') { orpNotify('error', powerText.error, res.msg || ''); }
			setTimeout(powerPoll, 600);
		}, 'json');
	});

	$('#powerForm').on('submit', function(e) {
		e.preventDefault();
		var cfg = {
			enabled: $('#pmEnabled').is(':checked'),
			input_pin: $('#pmInputPin').val(),
			battery_level: $('#pmBatteryLevel').val(),
			input_bias: $('#pmBias').val(),
			debounce: $('#pmDebounce').val(),
			pulse_ms: $('#pmPulse').val(),
			webhook: $('#pmWebhook').val(),
			notify_on_start: $('#pmNotifyStart').is(':checked'),
			outputs: []
		};
		$('.power-output').each(function() {
			var $r = $(this);
			cfg.outputs.push({
				label: $r.find('.po-label').val(), pin: $r.find('.po-pin').val(),
				battery: $r.find('.po-battery').val(), ac: $r.find('.po-ac').val()
			});
		});
		var $btn = $('#powerSave').prop('disabled', true);
		$.post(powerAjax, { action: 'save', config: JSON.stringify(cfg) }, function(res) {
			if (powerCheckLogin(res)) { return; }
			if (res.status === 'invalid') {
				$('#powerErrors').html('<div class="alert alert-danger"><ul>' + res.errors.map(function(m) {
					return '<li>' + powerEscape(m) + '</li>';
				}).join('') + '</ul></div>');
				return;
			}
			$('#powerErrors').empty();
			if (res.status === 'success') {
				orpNotify('success', powerText.saved, powerText.savedText);
			} else {
				orpNotify('error', powerText.error, res.msg || '');
			}
			setTimeout(powerPoll, 1500);
		}, 'json').always(function() { $btn.prop('disabled', false); });
	});
});


function powerPoll() {
	$.getJSON(powerAjax, { action: 'state' }, function(res) {
		if (powerCheckLogin(res)) { return; }
		var st = res.state, html;
		if (!$('#pmEnabled').is(':checked') && !st) {
			html = '<p class="text-muted">' + powerEscape(powerText.disabled) + '</p>';
		} else if (!st || res.service !== 'active') {
			html = '<div class="alert alert-warning">' + powerEscape(powerText.notRunning) + '</div>';
		} else {
			var bat = st.state === 'battery';
			html = '<div class="power-badge ' + (bat ? 'power-battery' : 'power-ac') + '">'
				+ '<i class="fa ' + (bat ? 'fa-battery-quarter' : 'fa-plug') + '"></i> '
				+ powerEscape(bat ? powerText.battery : powerText.ac)
				+ ' <small>' + powerEscape(powerText.since) + ' ' + powerEscape(new Date(st.since * 1000).toLocaleString()) + '</small>'
				+ (st.test ? ' <span class="label label-danger">' + powerEscape(powerText.test) + '</span>' : '')
				+ '</div>';
		}
		$('#powerStatus').html(html);
	});
}


function powerCheckLogin(res) {
	if (res && res.login === 'timeout') {
		orpNotify('error', notify_LoggedOutTitle, notify_LoggedOutText);
		setTimeout(function() { window.location.href = '/index.php'; }, 2000);
		return true;
	}
	return false;
}


function powerEscape(s) {
	return String(s).replace(/[&<>"']/g, function(c) {
		return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
	});
}
