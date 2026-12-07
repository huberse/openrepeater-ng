/*
 * Live Dashboard
 *
 * Polls /functions/ajax_live.php for new SVXLink log lines and derives the
 * repeater state (squelch, PTT, modules, EchoLink, reflector) from them.
 */

var liveAjax = '/functions/ajax_live.php';
var liveSvcAjax = '/functions/ajax_system.php';

var live = {
	offset: -1,
	inode: 0,
	paused: false,
	pending: [],          // lines received while paused
	pollMs: 1000,
	failCount: 0,
	maxLogLines: 500,
	rx: {},               // name -> {open, since, info}
	tx: {},               // name -> {on, since}
	repeaterUp: {},       // logic -> bool
	modules: {},          // logic -> module name
	echolink: {},         // callsign -> state
	tg: null,
	heard: [],            // [{time, who, source, start, end}]
	talkers: {},          // TG talker callsign -> start
	timers: {}
};

$(function() {
	Object.keys(liveRadios.rx || {}).forEach(function(n) { live.rx[n] = { open: false, since: null }; });
	Object.keys(liveRadios.tx || {}).forEach(function(n) { live.tx[n] = { on: false, since: null }; });
	renderLamps();

	pollLog();
	pollService();
	pollStats();
	setInterval(pollService, 5000);
	setInterval(pollStats, 10000);
	setInterval(renderTimers, 1000);

	$('#livePause').on('click', function() {
		live.paused = !live.paused;
		$(this).toggleClass('btn-warning', live.paused)
			.html(live.paused ? '<i class="fa fa-play"></i> ' + liveText.paused : '<i class="fa fa-pause"></i> ' + liveText.pause);
		if (!live.paused) {
			live.pending.forEach(function(l) { appendLogLine(l); });
			live.pending = [];
			scrollLog();
		}
	});
	$('#liveClear').on('click', function() { $('#liveLog').empty(); });
	$('#liveEventsOnly').on('change', function() {
		$('#liveLog').toggleClass('events-only', this.checked);
		scrollLog();
	});

	$('.live-svc').on('click', function() {
		var op = $(this).data('op');
		if (op === 'stop' && !confirm(liveText.svcConfirmStop)) { return; }
		$('.live-svc').prop('disabled', true);
		$('#liveService').attr('class', 'label label-default').text('…');
		$.post(liveSvcAjax, { post_service: 'svxlink', post_option: op })
			.always(function() {
				$('.live-svc').prop('disabled', false);
				setTimeout(pollService, 500);
			});
	});

	// Stop polling while the tab is hidden, resume when visible again.
	document.addEventListener('visibilitychange', function() {
		if (!document.hidden) { pollLog(); pollService(); pollStats(); }
	});
});


/*****************************************************************************/
/* POLLING */

var livePollTimer = null;

function pollLog() {
	clearTimeout(livePollTimer);
	if (document.hidden) { return; }
	$.getJSON(liveAjax, { log: 1, offset: live.offset, inode: live.inode })
		.done(function(res) {
			if (res.login === 'timeout') { window.location = '/index.php'; return; }
			live.failCount = 0;
			var log = res.log;
			if (!log.available) {
				$('#liveNoLog').show();
			} else {
				$('#liveNoLog').hide();
				var history = (live.offset < 0) || log.reset;
				live.offset = log.offset;
				live.inode = log.inode;
				handleLines(log.lines, history);
			}
		})
		.fail(function() { live.failCount++; })
		.always(function() {
			var delay = live.failCount ? Math.min(30000, live.pollMs * Math.pow(2, live.failCount)) : live.pollMs;
			livePollTimer = setTimeout(pollLog, delay);
		});
}

function pollService() {
	if (document.hidden) { return; }
	$.getJSON(liveAjax, { service: 1 }, function(res) {
		if (!res.service) { return; }
		var map = {
			active: 'label-success', inactive: 'label-default', failed: 'label-danger',
			activating: 'label-warning', deactivating: 'label-warning'
		};
		$('#liveService').attr('class', 'label ' + (map[res.service] || 'label-default'))
			.text(liveText[res.service] || res.service);
	});
}

function pollStats() {
	if (document.hidden) { return; }
	$.getJSON(liveAjax, { stats: 1 }, function(res) {
		var s = res.stats;
		if (!s) { return; }
		$('#sysHost').text(s.hostname || '–');
		$('#sysIp').text((s.ips && s.ips.length) ? s.ips.join(', ') : '–');
		$('#sysUptime').text(s.uptime !== null ? formatUptime(s.uptime) : '–');

		if (s.cpu_temp !== null) {
			var cls = s.cpu_temp >= 80 ? 'text-danger' : (s.cpu_temp >= 70 ? 'text-warning' : '');
			$('#sysTemp').attr('class', cls).text(s.cpu_temp.toFixed(1) + ' °C');
		}
		$('#sysWifi').text(s.wifi ? (s.wifi.level + ' dBm (' + s.wifi.iface + ')') : '–');

		if (s.load) {
			var pct = Math.min(100, Math.round(s.load[0] * 100 / (s.cores || 1)));
			$('#sysLoad').css('width', pct + '%').toggleClass('progress-bar-danger', pct > 85);
			$('#sysLoadTxt').text(s.load.map(function(v) { return v.toFixed(2); }).join(' / '));
		}
		if (s.mem) { setBar('#sysMem', s.mem.used, s.mem.total); }
		if (s.disk) { setBar('#sysDisk', s.disk.used, s.disk.total); }

		$('#sysRssiRow').toggle(!!(s.rssi && s.rssi.raw !== null));
		if (s.rssi && s.rssi.raw !== null) {
			$('#sysRssi').text(s.rssi.dbm !== null ? s.rssi.dbm.toFixed(1) + ' dBm' : 'raw ' + s.rssi.raw);
		}

		$('#sysPowerRow').toggle(!!(s.power && s.power.state));
		if (s.power && s.power.state) {
			var bat = s.power.state === 'battery';
			$('#sysPower').attr('class', bat ? 'text-danger' : 'text-success')
				.html('<i class="fa ' + (bat ? 'fa-battery-quarter' : 'fa-plug') + '"></i> '
					+ escapeHtml(bat ? liveText.powerBattery : liveText.powerAc)
					+ (s.power.test ? ' (' + escapeHtml(liveText.powerTest) + ')' : ''));
		}

		var warn = [];
		if (s.throttled) {
			if (s.throttled.undervoltage_now) { warn.push(liveText.undervoltageNow); }
			else if (s.throttled.undervoltage_since_boot) { warn.push(liveText.undervoltageBoot); }
			if (s.throttled.throttled_now) { warn.push(liveText.throttledNow); }
		}
		$('#liveThrottle').toggle(warn.length > 0)
			.html(warn.map(function(w) { return '<i class="fa fa-bolt"></i> ' + escapeHtml(w); }).join('<br>'));
	});
}

function setBar(sel, used, total) {
	var pct = total ? Math.round(used * 100 / total) : 0;
	$(sel).css('width', pct + '%').toggleClass('progress-bar-danger', pct > 90);
	$(sel + 'Txt').text(formatBytes(used) + ' / ' + formatBytes(total) + ' (' + pct + '%)');
}


/*****************************************************************************/
/* LOG PARSING */

// "Fri Dec  4 10:00:00 2026: RX_Port1: The squelch is OPEN (siglev=12)"
var reTimestamp = /^(.*?\d{1,2}:\d{2}:\d{2}[^:]*?): (.*)$/;

var liveRules = [
	{ re: /^(\S+): The squelch is (OPEN|CLOSED)(?: \((.*)\))?/, fn: function(m, t, h) { setRx(m[1], m[2] === 'OPEN', m[3], t, h); return 'rx'; } },
	{ re: /^(\S+): Turning the transmitter (ON|OFF)/, fn: function(m, t, h) { setTx(m[1], m[2] === 'ON', t, h); return 'tx'; } },
	{ re: /^(\S+): Activating module (\S+?)\.*$/, fn: function(m) { live.modules[m[1]] = m[2]; renderActivity(); return 'module'; } },
	{ re: /^(\S+): Deactivating module (\S+?)\.*$/, fn: function(m) { delete live.modules[m[1]]; renderActivity(); return 'module'; } },
	{ re: /^(\S+): (?:.*)Activating repeater/, fn: function(m) { live.repeaterUp[m[1]] = true; renderActivity(); return 'logic'; } },
	{ re: /^(\S+): (?:.*)Deactivating repeater/, fn: function(m) { live.repeaterUp[m[1]] = false; renderActivity(); return 'logic'; } },
	{ re: /^(\S+): digit=(\S)/, fn: function(m) { $('#liveDtmf').text(m[2]); return 'dtmf'; } },
	{ re: /^(\S+): EchoLink QSO state changed to (\w+)/, fn: function(m, t, h) { setEcholink(m[1], m[2], t, h); return 'echolink'; } },
	{ re: /^(\S+): Talker start on TG #(\d+): (\S+)/, fn: function(m, t, h) { talkerStart(m[3], m[2], t, h); return 'reflector'; } },
	{ re: /^(\S+): Talker stop on TG #(\d+): (\S+)/, fn: function(m, t, h) { talkerStop(m[3], m[2], t, h); return 'reflector'; } },
	{ re: /^(\S+): Selecting TG #(\d+)/, fn: function(m) { live.tg = m[2] === '0' ? null : m[2]; renderActivity(); return 'reflector'; } },
	{ re: /\*\*\* ?(ERROR|WARNING)|ERROR:|WARNING:/i, fn: function(m) { return /WARN/i.test(m[0]) ? 'warning' : 'error'; } },
	{ re: /^SvxLink v|Starting logic|Loading module|Loading RX|Loading TX/, fn: function() { return 'startup'; } }
];

function handleLines(lines, history) {
	if (history) {
		$('#liveLog').empty();
		resetState();
	}
	lines.forEach(function(raw) {
		if (!raw) { return; }
		var ts = null, msg = raw;
		var m = reTimestamp.exec(raw);
		if (m) { ts = m[1]; msg = m[2]; }
		var time = history ? parseLogTime(ts) : new Date();
		var cls = '';
		for (var i = 0; i < liveRules.length; i++) {
			var mm = liveRules[i].re.exec(msg);
			if (mm) { cls = liveRules[i].fn(mm, time, history) || ''; break; }
		}
		if (/^SvxLink v/.test(msg)) { resetState(); }
		var line = { ts: ts, msg: msg, cls: cls };
		if (live.paused) { live.pending.push(line); } else { appendLogLine(line); }
	});
	trimLog();
	if (!live.paused) { scrollLog(); }
	renderLamps();
	renderActivity();
	renderHeard();
}

function resetState() {
	Object.keys(live.rx).forEach(function(n) { live.rx[n] = { open: false, since: null }; });
	Object.keys(live.tx).forEach(function(n) { live.tx[n] = { on: false, since: null }; });
	live.repeaterUp = {};
	live.modules = {};
	live.echolink = {};
	live.talkers = {};
	live.tg = null;
}

// Best effort: browsers parse the C locale "%c" format ("Fri Dec  4 10:00:00 2026").
function parseLogTime(ts) {
	if (!ts) { return null; }
	var d = new Date(ts.replace(/\s+/g, ' '));
	return isNaN(d.getTime()) ? null : d;
}


/*****************************************************************************/
/* STATE CHANGES */

function setRx(name, open, info, time, history) {
	var r = live.rx[name] || (live.rx[name] = { open: false, since: null });
	if (open && !r.open) {
		r.since = time;
	} else if (!open && r.open && r.since) {
		addHeard(liveText.local, labelFor('rx', name), r.since, time);
	}
	r.open = open;
	r.info = info ? info.replace(/^siglev=/, '') : null;
	if (!history) { renderLamps(); }
}

function setTx(name, on, time, history) {
	var t = live.tx[name] || (live.tx[name] = { on: false, since: null });
	if (on !== t.on) { t.since = time; }
	t.on = on;
	if (!history) { renderLamps(); }
}

function setEcholink(call, state, time, history) {
	if (state === 'DISCONNECTED') {
		var e = live.echolink[call];
		if (e && e.since) { addHeard(call, 'EchoLink', e.since, time); }
		delete live.echolink[call];
	} else {
		live.echolink[call] = { state: state, since: (live.echolink[call] || {}).since || time };
	}
	if (!history) { renderActivity(); renderHeard(); }
}

function talkerStart(call, tg, time, history) {
	live.talkers[call] = { tg: tg, start: time };
	addHeard(call, 'TG ' + tg, time, null);
	if (!history) { renderHeard(); }
}

function talkerStop(call, tg, time, history) {
	var t = live.talkers[call];
	delete live.talkers[call];
	// Close the open entry for this talker
	for (var i = 0; i < live.heard.length; i++) {
		var h = live.heard[i];
		if (h.who === call && h.source === 'TG ' + tg && !h.end) { h.end = time; break; }
	}
	if (!history) { renderHeard(); }
}

function addHeard(who, source, start, end) {
	live.heard.unshift({ who: who, source: source, start: start, end: end });
	if (live.heard.length > 25) { live.heard.length = 25; }
}

function labelFor(kind, name) {
	var l = (liveRadios[kind] || {})[name];
	return l ? l : name;
}


/*****************************************************************************/
/* RENDERING */

function renderLamps() {
	var $rx = $('#liveRx').empty();
	Object.keys(live.rx).forEach(function(n) {
		var r = live.rx[n];
		var info = r.open && r.info ? ' <small>(' + escapeHtml(r.info) + ')</small>' : '';
		$rx.append(lamp(n, labelFor('rx', n), r.open, 'rx', (r.open ? liveText.open : liveText.closed) + info, r.open ? r.since : null));
	});
	var $tx = $('#liveTx').empty();
	Object.keys(live.tx).forEach(function(n) {
		var t = live.tx[n];
		$tx.append(lamp(n, labelFor('tx', n), t.on, 'tx', t.on ? liveText.on : liveText.off, t.on ? t.since : null));
	});
	if (!Object.keys(live.rx).length) { $rx.html('<span class="text-muted">–</span>'); }
	if (!Object.keys(live.tx).length) { $tx.html('<span class="text-muted">–</span>'); }
	renderTimers();
}

function lamp(id, label, active, kind, stateHtml, since) {
	var $l = $('<div class="live-lamp"></div>').addClass(kind).toggleClass('active', !!active);
	$l.append('<span class="live-dot"></span>');
	$l.append($('<span class="live-lamp-name"></span>').text(label));
	$l.append('<span class="live-lamp-state">' + stateHtml + '</span>');
	var $timer = $('<span class="live-lamp-timer"></span>');
	if (since) { $timer.attr('data-since', since.getTime()); }
	$l.append($timer);
	return $l;
}

function renderTimers() {
	var now = Date.now();
	$('.live-lamp-timer[data-since]').each(function() {
		var s = Math.max(0, Math.round((now - Number($(this).attr('data-since'))) / 1000));
		$(this).text(formatDuration(s));
	});
	$('.live-heard-running[data-since]').each(function() {
		var s = Math.max(0, Math.round((now - Number($(this).attr('data-since'))) / 1000));
		$(this).text(formatDuration(s));
	});
}

function renderActivity() {
	var logics = Object.keys(live.repeaterUp);
	var up = logics.some(function(l) { return live.repeaterUp[l]; });
	$('#liveRepeater').text(logics.length ? (up ? liveText.up : liveText.down) : liveText.none)
		.toggleClass('text-success', up);

	var mods = Object.keys(live.modules).map(function(l) { return live.modules[l]; });
	$('#liveModule').text(mods.length ? mods.join(', ') : liveText.none);

	var el = Object.keys(live.echolink).filter(function(c) { return live.echolink[c].state === 'CONNECTED'; });
	$('#liveEcholink').text(el.length ? el.join(', ') : liveText.none);

	$('#liveTg').text(live.tg ? '#' + live.tg : liveText.none);
}

function renderHeard() {
	var $tb = $('#liveHeard');
	if (!live.heard.length) { return; }
	$tb.empty();
	live.heard.forEach(function(h) {
		var time = h.start ? pad(h.start.getHours()) + ':' + pad(h.start.getMinutes()) + ':' + pad(h.start.getSeconds()) : '–';
		var dur;
		if (h.end && h.start) {
			dur = formatDuration(Math.max(0, Math.round((h.end - h.start) / 1000)));
		} else if (h.start) {
			dur = '<span class="live-heard-running text-success" data-since="' + h.start.getTime() + '"></span>';
		} else {
			dur = '–';
		}
		$tb.append('<tr' + (!h.end ? ' class="live-heard-active"' : '') + '><td>' + time + '</td><td><strong>' + escapeHtml(h.who) +
			'</strong> <small class="text-muted">' + escapeHtml(h.source) + '</small></td><td class="text-right">' + dur + '</td></tr>');
	});
	renderTimers();
}

function appendLogLine(line) {
	var $row = $('<div class="live-line"></div>');
	if (line.cls) { $row.addClass('ev ev-' + line.cls); }
	if (line.ts) {
		var short = line.ts.match(/\d{1,2}:\d{2}:\d{2}/);
		$row.append($('<span class="live-ts"></span>').text(short ? short[0] : line.ts).attr('title', line.ts));
	}
	$row.append($('<span class="live-msg"></span>').text(line.msg));
	$('#liveLog').append($row);
}

function trimLog() {
	var $lines = $('#liveLog .live-line');
	if ($lines.length > live.maxLogLines) { $lines.slice(0, $lines.length - live.maxLogLines).remove(); }
}

function scrollLog() {
	var el = document.getElementById('liveLog');
	if (el) { el.scrollTop = el.scrollHeight; }
}


/*****************************************************************************/
/* FORMATTING */

function pad(n) { return (n < 10 ? '0' : '') + n; }

function formatDuration(s) {
	if (s < 60) { return s + 's'; }
	if (s < 3600) { return Math.floor(s / 60) + ':' + pad(s % 60); }
	return Math.floor(s / 3600) + ':' + pad(Math.floor(s / 60) % 60) + ':' + pad(s % 60);
}

function formatUptime(s) {
	var d = Math.floor(s / 86400), h = Math.floor(s / 3600) % 24, m = Math.floor(s / 60) % 60;
	return (d ? d + liveText.days + ' ' : '') + pad(h) + ':' + pad(m);
}

function formatBytes(b) {
	var u = ['B', 'KB', 'MB', 'GB', 'TB'], i = 0;
	while (b >= 1024 && i < u.length - 1) { b /= 1024; i++; }
	return b.toFixed(i >= 3 ? 1 : 0) + ' ' + u[i];
}

function escapeHtml(s) {
	return String(s).replace(/[&<>"']/g, function(c) {
		return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
	});
}
