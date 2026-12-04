/*
 * Custom SVXLink config (useroptions.conf) editor
 */

var uoAjax = '/functions/ajax_useroptions.php';
var uoSavedContent = '';

$(function() {
	uoLoad();

	$('#uoReload').on('click', uoLoad);
	$('#uoSave').on('click', function() { uoSave(false); });
	$('#uoSaveRebuild').on('click', function() { uoSave(true); });

	$('#uoEditor').on('input', uoUpdateState);

	// Tab key inserts a tab instead of leaving the textarea
	$('#uoEditor').on('keydown', function(e) {
		if (e.key === 'Tab') {
			e.preventDefault();
			var el = this, s = el.selectionStart;
			el.value = el.value.substring(0, s) + '\t' + el.value.substring(el.selectionEnd);
			el.selectionStart = el.selectionEnd = s + 1;
			uoUpdateState();
		}
		if ((e.ctrlKey || e.metaKey) && e.key === 's') { e.preventDefault(); uoSave(false); }
	});

	$(window).on('beforeunload', function() {
		if ($('#uoEditor').val() !== uoSavedContent) { return uoText.leave; }
	});
});


function uoCheckLogin(res) {
	if (res && res.login === 'timeout') {
		orpNotify('error', notify_LoggedOutTitle, notify_LoggedOutText);
		setTimeout(function() { window.location.href = '/index.php'; }, 2000);
		return true;
	}
	return false;
}


function uoLoad() {
	$.getJSON(uoAjax, { action: 'read' }, function(res) {
		if (uoCheckLogin(res)) { return; }
		$('#uoPath').text(res.path);
		uoSavedContent = res.content;
		$('#uoEditor').val(res.content).prop('disabled', false);
		uoShowErrors(res.errors);
		uoUpdateState();
	});
}


function uoSave(rebuild) {
	var content = $('#uoEditor').val();
	$('#uoSave, #uoSaveRebuild').prop('disabled', true);
	$.post(uoAjax, { action: 'save', content: content }, function(res) {
		if (uoCheckLogin(res)) { return; }
		if (res.status === 'success') {
			uoSavedContent = content;
			uoShowErrors([]);
			uoUpdateState();
			if (rebuild && $('#orp_restart_btn').length) {
				$('#orp_restart_btn').show().trigger('click');
			} else {
				rebuildActive();
				orpNotify('success', uoText.saved, uoText.savedText);
			}
		} else if (res.status === 'invalid') {
			uoShowErrors(res.errors);
		} else {
			orpNotify('error', uoText.error, res.msg || '');
		}
	}, 'json').always(function() { $('#uoSave, #uoSaveRebuild').prop('disabled', false); });
}


function uoShowErrors(errors) {
	if (!errors || !errors.length) { $('#uoErrors').empty(); return; }
	var html = '<div class="alert alert-danger"><strong>' + uoEscape(uoText.invalid) + '</strong><ul>';
	errors.forEach(function(e) {
		html += '<li>' + (e.line ? uoEscape(uoText.line) + ' ' + e.line + ': ' : '') + uoEscape(e.msg) + '</li>';
	});
	$('#uoErrors').html(html + '</ul></div>');
}


function uoUpdateState() {
	var dirty = $('#uoEditor').val() !== uoSavedContent;
	$('#uoState').text(dirty ? uoText.unsaved : uoText.upToDate).toggleClass('uo-dirty', dirty);
}


function uoEscape(s) {
	return String(s).replace(/[&<>"']/g, function(c) {
		return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
	});
}
