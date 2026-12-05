/*
 * First setup (replaces the unfinished wizard of OpenRepeater 3.0.x)
 */

$(function() {
	function toggleSql() { $('.setup-sql').toggle($('input[name=setupBoard]:checked').val() === 'usvxcard'); }
	$('input[name=setupBoard]').on('change', toggleSql);
	toggleSql();

	$('#setupCall').on('input', function() { this.value = this.value.toUpperCase(); });

	$('#setupForm').on('submit', function(e) {
		e.preventDefault();
		if ($('#setupPw1').val() !== $('#setupPw2').val()) { showErrors([setupText.pwMismatch]); return; }
		var $btn = $('#setupSave').prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> ' + esc(setupText.working));
		$.post('/functions/ajax_setup.php', {
			callsign: $('#setupCall').val(),
			password: $('#setupPw1').val(),
			password2: $('#setupPw2').val(),
			board: $('input[name=setupBoard]:checked').val(),
			sql_active: $('#setupSql').val(),
			agree: $('#setupAgree').is(':checked') ? '1' : '0'
		}, null, 'json').done(function(res) {
			if (res.login === 'timeout') { window.location.href = '/index.php'; return; }
			if (res.status !== 'success') { showErrors(res.errors || [res.msg || setupText.error]); resetBtn(); return; }
			// Build the SVXLink configuration with the new settings
			$.post('/functions/ajax_svxlink_update.php').always(function(out) {
				var running = false;
				try { running = JSON.parse(out).svxlink === 'active'; } catch (err) { /* keep false */ }
				showDone(res.reboot_required, running);
			});
		}).fail(function() { showErrors([setupText.error]); resetBtn(); });

		function resetBtn() { $btn.prop('disabled', false).html('<i class="fa fa-check"></i> ' + esc($btn.data('label') || 'OK')); }
	});
	$('#setupSave').data('label', $('#setupSave').text().trim());
});

function showErrors(list) {
	$('#setupErrors').html('<div class="alert alert-danger"><ul>' + list.map(function(m) { return '<li>' + esc(m) + '</li>'; }).join('') + '</ul></div>');
}

function showDone(rebootRequired, running) {
	var html = '<div class="alert alert-success"><h4><i class="fa fa-check"></i> ' + esc(setupText.doneTitle) + '</h4>';
	if (rebootRequired) {
		html += '<p>' + esc(setupText.rebootNeeded) + '</p></div><button id="setupReboot" class="btn btn-warning btn-lg"><i class="fa fa-power-off"></i> ' + esc(setupText.reboot) + '</button>';
	} else {
		html += '<p>' + esc(running ? setupText.doneRunning : setupText.doneNotRunning) + '</p></div>';
	}
	html += ' <a href="/dashboard.php" class="btn btn-primary btn-lg">' + esc(setupText.dashboard) + '</a>';
	$('#setupForm').hide();
	$('#setupDone').html(html).show();
	$('#setupReboot').on('click', function() {
		$(this).prop('disabled', true).text(setupText.rebooting);
		$.post('/functions/ajax_system.php', { post_service: 'system', post_option: 'restart' });
	});
}

function esc(s) {
	return String(s).replace(/[&<>"']/g, function(c) {
		return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
	});
}
