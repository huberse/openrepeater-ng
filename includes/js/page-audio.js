/*
 * Audio Levels (ALSA mixer) page
 */

var mixerAjax = '/functions/ajax_mixer.php';
var mixerCurrentCard = null;
var mixerSendTimers = {};

$(function() {
	loadCards();
	loadBoard();

	$('#boardSelect').on('change', updateBoardForm);

	$('#boardForm').on('submit', function(e) {
		e.preventDefault();
		var $btn = $('#boardApply').prop('disabled', true);
		$.post(mixerAjax, {
			action: 'board_set',
			board: $('#boardSelect').val(),
			configure_port: $('#boardConfigurePort').is(':checked') ? '1' : '0',
			sql_active: $('#boardSqlActive').val()
		}, function(res) {
			if (checkLogin(res)) { return; }
			if (res.status !== 'success') {
				orpNotify('error', mixerText.error, res.msg || mixerText.errorText);
				return;
			}
			orpNotify('success', mixerText.boardApplied, res.port_updated ? mixerText.boardPortUpdated : (res.reboot_required ? mixerText.boardReboot : ''));
			if (res.port_updated && typeof rebuildActive === 'function') { rebuildActive(); }
			renderBoard(res);
		}, 'json').always(function() { $btn.prop('disabled', false); });
	});

	$('#boardReboot').on('click', function() {
		if (!confirm(mixerText.boardRebootConfirm)) { return; }
		$(this).prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> ' + escapeHtml(mixerText.boardRebooting));
		$.post('/functions/ajax_system.php', { post_service: 'system', post_option: 'restart' });
	});

	$('#mixerReload').on('click', function() {
		if (mixerCurrentCard !== null) { loadControls(mixerCurrentCard); } else { loadCards(); }
	});

	$('#mixerStore').on('click', function() {
		var $btn = $(this).prop('disabled', true);
		$.post(mixerAjax, { action: 'store' }, function(res) {
			if (checkLogin(res)) { return; }
			if (res.status === 'success') {
				orpNotify('success', mixerText.saved, mixerText.savedText);
			} else {
				orpNotify('error', mixerText.error, res.msg || mixerText.errorText);
			}
		}, 'json').always(function() { $btn.prop('disabled', false); });
	});

	// Slider moved: update label immediately, send to backend debounced
	$('#mixerControls').on('input change', 'input.mixer-slider', function(e) {
		var $s = $(this);
		updateSliderLabel($s, null);
		var key = $s.data('name') + '|' + $s.data('index') + '|' + $s.data('dir');
		clearTimeout(mixerSendTimers[key]);
		var delay = (e.type === 'change') ? 0 : 120;
		mixerSendTimers[key] = setTimeout(function() {
			sendSetting($s, 'volume', $s.val());
		}, delay);
	});

	$('#mixerControls').on('click', 'button.mixer-switch', function() {
		var $b = $(this);
		var newState = $b.hasClass('is-on') ? '0' : '1';
		sendSetting($b, 'switch', newState);
	});

	$('#mixerControls').on('change', 'select.mixer-enum', function() {
		sendSetting($(this), 'enum', $(this).val());
	});
});


function checkLogin(res) {
	if (res && res.login === 'timeout') {
		orpNotify('error', notify_LoggedOutTitle, notify_LoggedOutText);
		return true;
	}
	return false;
}


function loadCards() {
	$.getJSON(mixerAjax, { action: 'cards' }, function(res) {
		if (checkLogin(res)) { return; }
		var $tabs = $('#cardTabs').empty();
		if (!res.cards || res.cards.length === 0) {
			$('#mixerControls').html('<p class="text-muted">' + mixerText.noCards + '</p>');
			return;
		}

		// Prefer the card used by SVXLink, then the first USB card, then the first card.
		var preferred = res.cards[0].card;
		var usb = res.cards.filter(function(c) { return c.usb; });
		if (usb.length) { preferred = usb[0].card; }
		res.cards.forEach(function(c) { if (mixerUsedCards[c.card]) { preferred = c.card; } });
		if (mixerCurrentCard !== null && res.cards.some(function(c) { return c.card === mixerCurrentCard; })) {
			preferred = mixerCurrentCard;
		}

		res.cards.forEach(function(c) {
			var badge = mixerUsedCards[c.card] ? ' <i class="fa fa-check-circle text-success" title="' + escapeHtml(mixerText.usedBy) + '"></i>' : '';
			var icon = c.usb ? 'fa-usb' : 'fa-volume-up';
			var $li = $('<li role="presentation"></li>');
			var $a = $('<a href="#" role="tab"></a>')
				.html('<i class="fa ' + icon + '"></i> ' + c.card + ': ' + escapeHtml(c.name) + badge)
				.on('click', function(e) { e.preventDefault(); selectCard(c); });
			$li.append($a).data('card', c);
			$tabs.append($li);
		});

		var initial = res.cards.filter(function(c) { return c.card === preferred; })[0];
		selectCard(initial);
	});
}


function selectCard(card) {
	mixerCurrentCard = card.card;
	$('#cardTabs li').each(function() {
		$(this).toggleClass('active', $(this).data('card').card === card.card);
	});

	var info = '<strong>' + escapeHtml(card.name) + '</strong> <span class="text-muted">(' + escapeHtml(card.id) + ', plughw:' + card.card + ')</span>';
	if (card.detail) { info += '<br><small class="text-muted">' + escapeHtml(card.detail) + '</small>'; }
	if (mixerUsedCards[card.card]) {
		info += '<br><span class="label label-success">' + escapeHtml(mixerText.usedBy) + '</span> ' +
			mixerUsedCards[card.card].map(escapeHtml).join(', ');
	}
	$('#cardInfo').html(info);
	loadControls(card.card);
}


function loadControls(cardNum) {
	$('#mixerControls').html('<p class="text-muted"><i class="fa fa-spinner fa-spin"></i></p>');
	$.getJSON(mixerAjax, { action: 'controls', card: cardNum }, function(res) {
		if (checkLogin(res)) { return; }
		if (res.status !== 'success') {
			$('#mixerControls').html('<div class="alert alert-danger">' + escapeHtml(res.msg || mixerText.errorText) + '</div>');
			return;
		}
		renderControls(res.controls);
	});
}


function renderControls(controls) {
	var $wrap = $('#mixerControls').empty();
	if (!controls.length) {
		$wrap.html('<p class="text-muted">' + mixerText.noControls + '</p>');
		$('#mixerHints').empty();
		return;
	}
	controls.forEach(function(ctl) {
		$wrap.append(buildControl(ctl));
	});
	updateHints(controls);
}


function controlId(ctl) {
	return 'ctl-' + (ctl.name + '-' + ctl.index).replace(/[^A-Za-z0-9_-]/g, '_');
}


function buildControl(ctl) {
	var $c = $('<div class="mixer-control"></div>').attr('id', controlId(ctl));
	var title = escapeHtml(ctl.name) + (ctl.index > 0 ? ' ' + ctl.index : '');
	$c.append('<div class="mixer-title" title="' + title + '">' + title + '</div>');

	['playback', 'capture'].forEach(function(dir) {
		var d = ctl[dir];
		if (!d) { return; }
		var $grp = $('<div class="mixer-group"></div>').addClass('mixer-' + dir);
		$grp.append('<div class="mixer-dir"><i class="fa ' + (dir === 'playback' ? 'fa-volume-up' : 'fa-microphone') + '"></i> ' + mixerText[dir] + '</div>');

		if (d.volume) {
			var $slider = $('<input type="range" class="mixer-slider">')
				.attr({ min: d.min, max: d.max, step: 1 })
				.val(d.value !== null ? d.value : d.min)
				.data({ name: ctl.name, index: ctl.index, dir: dir, min: d.min, max: d.max });
			$grp.append($('<div class="mixer-slider-wrap"></div>').append($slider));
			$grp.append('<div class="mixer-value"></div>');
			updateSliderLabel($slider, d.db);
		}
		if (d.switch) {
			var $btn = $('<button type="button" class="btn btn-xs mixer-switch"></button>')
				.data({ name: ctl.name, index: ctl.index, dir: dir });
			setSwitchState($btn, d.on);
			$grp.append($btn);
		}
		$c.append($grp);
	});

	if (ctl.enum) {
		var $sel = $('<select class="form-control input-sm mixer-enum"></select>').data({ name: ctl.name, index: ctl.index });
		ctl.enum.items.forEach(function(item) {
			$sel.append($('<option></option>').val(item).text(item).prop('selected', item === ctl.enum.current));
		});
		$c.append($('<div class="mixer-group mixer-enum-group"></div>').append($sel));
	}

	return $c;
}


function updateSliderLabel($s, db) {
	var min = Number($s.data('min')), max = Number($s.data('max')), val = Number($s.val());
	var pct = max > min ? Math.round((val - min) * 100 / (max - min)) : 0;
	var text = pct + '%';
	if (db !== null && db !== undefined) {
		$s.data('db', db);
		text += ' <small>' + db.toFixed(1) + ' dB</small>';
	} else if ($s.data('db') !== undefined) {
		text += ' <small class="text-muted">…</small>';
	}
	$s.closest('.mixer-group').find('.mixer-value').html(text);
	$s.css('--pct', pct + '%');
}


function setSwitchState($btn, on) {
	$btn.toggleClass('is-on btn-success', !!on).toggleClass('btn-default', !on)
		.html('<i class="fa ' + (on ? 'fa-toggle-on' : 'fa-toggle-off') + '"></i> ' + (on ? mixerText.on : mixerText.off));
}


function sendSetting($el, type, value) {
	var data = {
		action: 'set',
		card: mixerCurrentCard,
		name: $el.data('name'),
		index: $el.data('index'),
		dir: $el.data('dir') || '',
		type: type,
		value: value
	};
	$.post(mixerAjax, data, function(res) {
		if (checkLogin(res)) { return; }
		if (res.status !== 'success') {
			orpNotify('error', mixerText.error, res.msg || mixerText.errorText);
			loadControls(mixerCurrentCard);
			return;
		}
		if (res.control) { refreshControl(res.control); }
	}, 'json');
}


// Update one control's widgets in place with the values amixer reports back.
function refreshControl(ctl) {
	var $c = $('#' + controlId(ctl));
	['playback', 'capture'].forEach(function(dir) {
		var d = ctl[dir];
		if (!d) { return; }
		var $grp = $c.find('.mixer-' + dir);
		var $s = $grp.find('input.mixer-slider');
		// Don't fight with the user while they are dragging
		if ($s.length && !$s.is(':active') && d.value !== null) { $s.val(d.value); }
		if ($s.length) { updateSliderLabel($s, d.db); }
		if (d.switch) { setSwitchState($grp.find('button.mixer-switch'), d.on); }
	});
	// Re-evaluate hints from the current DOM state
	var all = [];
	$('#mixerControls .mixer-control').each(function() { all.push(domControlState($(this))); });
	updateHints(all);
}


function domControlState($c) {
	var name = $c.find('.mixer-title').text();
	var st = { name: name.replace(/ \d+$/, ''), playback: null, capture: null };
	['playback', 'capture'].forEach(function(dir) {
		var $b = $c.find('.mixer-' + dir + ' button.mixer-switch');
		if ($b.length) { st[dir] = { switch: true, on: $b.hasClass('is-on') }; }
	});
	return st;
}


function updateHints(controls) {
	var hints = [];
	controls.forEach(function(ctl) {
		if (/^mic$/i.test(ctl.name) && ctl.playback && ctl.playback.switch && ctl.playback.on) {
			hints.push(mixerText.hintLoopback);
		}
		if (/auto gain/i.test(ctl.name) && ctl.playback && ctl.playback.switch && ctl.playback.on) {
			hints.push(mixerText.hintAgc);
		}
		// WM8960 (µSvxCard): analog paths from the inputs straight to the output mixer
		if (/Output Mixer (Boost Bypass|[LR]INPUT3)$/.test(ctl.name) && ctl.playback && ctl.playback.switch && ctl.playback.on
			&& hints.indexOf(mixerText.hintBypass) < 0) {
			hints.push(mixerText.hintBypass);
		}
	});
	$('#mixerHints').html(hints.map(function(h) {
		return '<div class="alert alert-warning mixer-hint"><i class="fa fa-exclamation-triangle"></i> ' + escapeHtml(h) + '</div>';
	}).join(''));
}


function escapeHtml(s) {
	return String(s).replace(/[&<>"']/g, function(c) {
		return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
	});
}


/* Audio interface board (I2S HAT) */

function loadBoard() {
	$.getJSON(mixerAjax, { action: 'board_get' }, function(res) {
		if (checkLogin(res)) { return; }
		if (res.status === 'success') { renderBoard(res); }
	});
}

function renderBoard(st) {
	var names = mixerText.boardNames;
	if (st.board !== 'unknown') { $('#boardSelect').val(st.board); }
	updateBoardForm();
	var html = '<p><strong>' + escapeHtml(mixerText.boardConfigured) + ':</strong> ' + escapeHtml(names[st.board] || st.board)
		+ ' &nbsp; <strong>' + escapeHtml(mixerText.boardDetected) + ':</strong> ' + escapeHtml(names[st.detected] || st.detected) + '</p>';
	if (st.reboot_required) {
		html += '<div class="alert alert-warning"><i class="fa fa-exclamation-triangle"></i> ' + escapeHtml(mixerText.boardReboot) + '</div>';
		if (st.init_pending) { html += '<p class="text-muted">' + escapeHtml(mixerText.boardInitPending) + '</p>'; }
	} else if (st.board !== 'none') {
		html += '<div class="alert alert-success"><i class="fa fa-check"></i> ' + escapeHtml(mixerText.boardOk) + '</div>';
	}
	$('#boardStatus').html(html);
	$('#boardReboot').toggle(!!st.reboot_required);
}

function updateBoardForm() {
	$('.board-port-options').toggle($('#boardSelect').val() !== 'none');
}
