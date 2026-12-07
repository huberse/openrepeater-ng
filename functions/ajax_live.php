<?php
// --------------------------------------------------------
// Live dashboard data: SVXLink log tail, service state and system stats.
// --------------------------------------------------------
session_start();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
if ((!isset($_SESSION['username'])) || (!isset($_SESSION['userID']))){
	echo '{"login":"timeout"}';
	exit;
}
session_write_close(); // polling must not hold the session lock

define('LOG_FILE', getenv('ORP_SVXLINK_LOG') ?: '/var/log/svxlink');
define('HISTORY_LINES', 400);     // lines returned on first load
define('MAX_CHUNK', 256 * 1024);  // max bytes returned per poll

$out = ['status' => 'success'];

###############################################
# Log tail
###############################################
if (isset($_GET['log'])) {
	clearstatcache();
	$fh = @fopen(LOG_FILE, 'r');
	if (!$fh) {
		$out['log'] = ['available' => false, 'lines' => [], 'offset' => 0, 'inode' => 0];
	} else {
		$st = fstat($fh);
		$size = $st['size'];
		$inode = $st['ino'];
		$offset = isset($_GET['offset']) ? (int)$_GET['offset'] : -1;
		$clientInode = isset($_GET['inode']) ? (int)$_GET['inode'] : 0;
		$reset = false;

		// First request, log rotated (new inode) or truncated: send recent history.
		if ($offset < 0 || $clientInode !== $inode || $offset > $size) {
			$reset = ($offset >= 0);
			$lines = tail_lines($fh, $size, HISTORY_LINES);
			$newOffset = $size;
		} else {
			$len = min($size - $offset, MAX_CHUNK);
			$lines = [];
			$newOffset = $offset;
			if ($len > 0) {
				fseek($fh, $offset);
				$data = fread($fh, $len);
				// Only hand out complete lines; keep a partial last line for the next poll.
				$lastNl = strrpos($data, "\n");
				if ($lastNl !== false) {
					$data = substr($data, 0, $lastNl + 1);
					$newOffset = $offset + strlen($data);
					$lines = explode("\n", rtrim($data, "\n"));
				}
			}
		}
		fclose($fh);
		$out['log'] = [
			'available' => true,
			'reset' => $reset,
			'offset' => $newOffset,
			'inode' => $inode,
			'lines' => array_map('clean_line', $lines),
		];
	}
}

###############################################
# SVXLink service state
###############################################
if (isset($_GET['service'])) {
	$state = trim((string)shell_exec('systemctl is-active svxlink 2>/dev/null'));
	$out['service'] = $state !== '' ? $state : 'unknown';
}

###############################################
# System stats (read straight from /proc and /sys, no sudo)
###############################################
if (isset($_GET['stats'])) {
	$out['stats'] = system_stats();
}

echo json_encode($out, JSON_INVALID_UTF8_SUBSTITUTE);
exit;


###############################################
# Helpers
###############################################

function clean_line($line) {
	// Strip control characters, keep it short
	$line = preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/', '', $line);
	return mb_substr($line, 0, 500);
}

// Read the last $count lines of an open file without loading the whole file.
function tail_lines($fh, $size, $count) {
	$block = 8192;
	$pos = $size;
	$buffer = '';
	while ($pos > 0 && substr_count($buffer, "\n") <= $count) {
		$read = min($block, $pos);
		$pos -= $read;
		fseek($fh, $pos);
		$buffer = fread($fh, $read) . $buffer;
		if (strlen($buffer) > 4 * 1024 * 1024) { break; }
	}
	$lines = explode("\n", rtrim($buffer, "\n"));
	if ($pos > 0) { array_shift($lines); } // first line is probably partial
	return array_slice($lines, -$count);
}

function system_stats() {
	$stats = [];

	// CPU temperature
	$t = @file_get_contents('/sys/class/thermal/thermal_zone0/temp');
	$stats['cpu_temp'] = ($t !== false) ? round((int)$t / 1000, 1) : null;

	// Load average and cores
	$load = @file_get_contents('/proc/loadavg');
	$stats['load'] = $load ? array_map('floatval', array_slice(explode(' ', $load), 0, 3)) : null;
	$cpuinfo = @file_get_contents('/proc/cpuinfo');
	$stats['cores'] = $cpuinfo ? max(1, preg_match_all('/^processor\s*:/m', $cpuinfo)) : 1;

	// Memory
	$mem = [];
	foreach (explode("\n", (string)@file_get_contents('/proc/meminfo')) as $line) {
		if (preg_match('/^(\w+):\s+(\d+)/', $line, $m)) { $mem[$m[1]] = (int)$m[2] * 1024; }
	}
	if (isset($mem['MemTotal'])) {
		$avail = $mem['MemAvailable'] ?? ($mem['MemFree'] ?? 0);
		$stats['mem'] = ['total' => $mem['MemTotal'], 'used' => $mem['MemTotal'] - $avail];
	}

	// Disk (root filesystem)
	$total = @disk_total_space('/');
	$free = @disk_free_space('/');
	if ($total) { $stats['disk'] = ['total' => $total, 'used' => $total - $free]; }

	// Uptime
	$up = @file_get_contents('/proc/uptime');
	$stats['uptime'] = $up ? (int)floatval($up) : null;

	// Hostname and IP addresses
	$stats['hostname'] = gethostname();
	$ips = trim((string)shell_exec('hostname -I 2>/dev/null'));
	$stats['ips'] = $ips !== '' ? preg_split('/\s+/', $ips) : [];

	// WiFi signal (if connected)
	$stats['wifi'] = null;
	foreach (explode("\n", (string)@file_get_contents('/proc/net/wireless')) as $line) {
		if (preg_match('/^\s*(\w+):\s+\d+\s+([\d.]+)\.?\s+(-?[\d.]+)/', $line, $m)) {
			$stats['wifi'] = ['iface' => $m[1], 'quality' => (int)$m[2], 'level' => (int)$m[3]];
		}
	}

	// Raspberry Pi power/thermal throttling flags (www-data must be in group "video")
	$stats['throttled'] = null;
	if (is_executable('/usr/bin/vcgencmd')) {
		$th = trim((string)shell_exec('/usr/bin/vcgencmd get_throttled 2>/dev/null'));
		if (preg_match('/throttled=(0x[0-9a-fA-F]+)/', $th, $m)) {
			$v = hexdec($m[1]);
			$stats['throttled'] = [
				'raw' => $m[1],
				'undervoltage_now' => (bool)($v & 0x1),
				'throttled_now' => (bool)($v & 0x4),
				'undervoltage_since_boot' => (bool)($v & 0x10000),
				'throttled_since_boot' => (bool)($v & 0x40000),
			];
		}
	}

	// Power monitor (emergency operation), written by orp_powermon
	$power = json_decode((string)@file_get_contents((getenv('ORP_POWERMON_RUN') ?: '/run/orp-powermon') . '/state.json'), true);
	$stats['power'] = is_array($power) ? ['state' => $power['state'] ?? null, 'since' => $power['since'] ?? null, 'test' => !empty($power['test'])] : null;

	// RSSI meter, written by orp_rssi (only when it is running and has a value)
	$rssi = json_decode((string)@file_get_contents((getenv('ORP_RSSI_RUN') ?: '/run/orp-rssi') . '/state.json'), true);
	$stats['rssi'] = (is_array($rssi) && isset($rssi['raw']) && time() - (int)($rssi['updated'] ?? 0) < 10)
		? ['raw' => $rssi['raw'], 'dbm' => $rssi['dbm'] ?? null] : null;

	return $stats;
}
