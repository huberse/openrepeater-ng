/*
 * RSSI meter / DTMF signal report page
 */

var rssiAjax = '/functions/ajax_rssi.php';
var rssiCurrentRaw = null;

$(function() {
	rssiCalibration.forEach(function(p) { rssiAddRow(p.raw, p.dbm); });
	if (!rssiCalibration.length) { rssiAddRow('', ''); rssiAddRow('', ''); }

	$('#rsSource').on('change', rssiSourceFields);
	rssiSourceFields();
	$('#rsCommand').on('input', function() { $('#rsCommandExample').text($(this).val() + '#'); });

	$('#rsCalAdd').on('click', function() { rssiAddRow('', ''); });
	$('#rsCalSort').on('click', rssiSortRows);
	$('#rsCalCapture').on('click', function() {
		if (rssiCurrentRaw === null) { orpNotify('error', rssiText.error, rssiText.noValue); return; }
		// reuse an empty row if there is one
		var $empty = $('#rsCalBody tr').filter(function() {
			return $(this).find('.rc-raw').val() === '' && $(this).find('.rc-dbm').val() === '';
		}).first();
		if ($empty.length) {
			$empty.find('.rc-raw').val(rssiCurrentRaw);
			$empty.find('.rc-dbm').focus();
		} else {
			rssiAddRow(rssiCurrentRaw, '').find('.rc-dbm').focus();
		}
	});
	$('#rsCalBody').on('click', '.rc-remove', function() { $(this).closest('tr').remove(); });

	$('#rssiForm').on('submit', function(e) {
		e.preventDefault();
		var cfg = {
			enabled: $('#rsEnabled').is(':checked'),
			source: $('#rsSource').val(),
			i2c_bus: $('#rsBus').val(),
			i2c_address: $('#rsAddress').val(),
			channel: $('#rsChannel').val(),
			range: $('#rsRange').val(),
			file: $('#rsFile').val(),
			average_ms: $('#rsAverage').val(),
			report_enabled: $('#rsReport').is(':checked'),
			report_command: $('#rsCommand').val(),
			report_mode: $('#rsMode').val(),
			s9_dbm: $('#rsS9').val(),
			db_per_s: $('#rsDbPerS').val(),
			calibration: []
		};
		$('#rsCalBody tr').each(function() {
			cfg.calibration.push({ raw: $(this).find('.rc-raw').val(), dbm: $(this).find('.rc-dbm').val() });
		});
		var $btn = $('#rssiSave').prop('disabled', true);
		$.post(rssiAjax, { action: 'save', config: JSON.stringify(cfg) }, function(res) {
			if (rssiCheckLogin(res)) { return; }
			if (res.status === 'invalid') {
				$('#rssiErrors').html('<div class="alert alert-danger"><ul>' + res.errors.map(function(m) {
					return '<li>' + rssiEscape(m) + '</li>';
				}).join('') + '</ul></div>');
				return;
			}
			$('#rssiErrors').empty();
			if (res.status === 'success') {
				$('#rsCalBody').empty();
				res.config.calibration.forEach(function(p) { rssiAddRow(p.raw, p.dbm); });
				if (res.rebuild) {
					rebuildActive();
					orpNotify('success', rssiText.saved, rssiText.savedText + ' ' + rssiText.rebuildText);
				} else {
					orpNotify('success', rssiText.saved, rssiText.savedText);
				}
			} else {
				orpNotify('error', rssiText.error, res.msg || '');
			}
			setTimeout(rssiPoll, 1500);
		}, 'json').always(function() { $btn.prop('disabled', false); });
	});

	rssiPoll();
	setInterval(rssiPoll, 1000);
});


function rssiSourceFields() {
	var file = $('#rsSource').val() === 'file';
	$('.rs-i2c').toggle(!file);
	$('.rs-file').toggle(file);
}


function rssiAddRow(raw, dbm) {
	var $tr = $('<tr>'
		+ '<td><input type="number" step="any" class="form-control input-sm rc-raw"></td>'
		+ '<td><input type="number" step="0.1" min="-200" max="30" class="form-control input-sm rc-dbm" placeholder="-100"></td>'
		+ '<td><button type="button" class="btn btn-default btn-xs rc-remove" title="' + rssiEscape(rssiText.remove) + '"><i class="fa fa-times"></i></button></td>'
		+ '</tr>');
	$tr.find('.rc-raw').val(raw);
	$tr.find('.rc-dbm').val(dbm);
	$('#rsCalBody').append($tr);
	return $tr;
}


function rssiSortRows() {
	var rows = $('#rsCalBody tr').get().sort(function(a, b) {
		var ra = parseFloat($(a).find('.rc-raw').val()), rb = parseFloat($(b).find('.rc-raw').val());
		if (isNaN(ra)) { return 1; }
		if (isNaN(rb)) { return -1; }
		return ra - rb;
	});
	$('#rsCalBody').append(rows);
}


function rssiPoll() {
	$.getJSON(rssiAjax, { action: 'state' }, function(res) {
		if (rssiCheckLogin(res)) { return; }
		var st = res.state, html;
		rssiCurrentRaw = null;
		if (!$('#rsEnabled').is(':checked') && !st) {
			html = '<p class="text-muted">' + rssiEscape(rssiText.disabled) + '</p>';
		} else if (!st || res.service !== 'active') {
			html = '<div class="alert alert-warning">' + rssiEscape(rssiText.notRunning) + '</div>';
		} else if (st.error && st.raw === null) {
			html = '<div class="alert alert-danger">' + rssiEscape(rssiText.adcError) + ': ' + rssiEscape(st.error) + '</div>';
		} else {
			rssiCurrentRaw = st.raw;
			var cal = st.dbm !== null;
			html = '<div class="rssi-badge' + (cal ? '' : ' rssi-uncal') + '">'
				+ (cal ? rssiEscape(st.dbm.toFixed(1)) + ' dBm' : rssiEscape(rssiText.notCalibrated)) + '</div>'
				+ '<div class="rssi-detail"><span><strong>' + rssiEscape(rssiText.raw) + ':</strong> ' + rssiEscape(st.raw) + '</span>'
				+ (st.volts !== null ? '<span><strong>' + rssiEscape(rssiText.volts) + ':</strong> ' + rssiEscape(st.volts.toFixed(3)) + ' V</span>' : '')
				+ '</div>';
		}
		$('#rssiLive').html(html);

		var reports = res.reports || [];
		$('#rsReports').html(reports.length ? reports.map(function(r) {
			return '<tr><td>' + rssiEscape(new Date(r.time * 1000).toLocaleString()) + '</td>'
				+ '<td>' + rssiEscape(r.raw === null ? '' : r.raw) + '</td>'
				+ '<td>' + rssiEscape(r.dbm === null ? rssiText.notCal : r.dbm.toFixed(1)) + '</td>'
				+ '<td>' + rssiEscape(r.samples) + '</td></tr>';
		}).join('') : '<tr><td colspan="4" class="text-muted">' + rssiEscape(rssiText.noReports) + '</td></tr>');
	});
}


function rssiCheckLogin(res) {
	if (res && res.login === 'timeout') {
		orpNotify('error', notify_LoggedOutTitle, notify_LoggedOutText);
		setTimeout(function() { window.location.href = '/index.php'; }, 2000);
		return true;
	}
	return false;
}


function rssiEscape(s) {
	return String(s).replace(/[&<>"']/g, function(c) {
		return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
	});
}
