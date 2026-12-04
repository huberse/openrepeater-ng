<?php
#####################################################################################################
# AlsaMixer Class
#
# Reads and sets ALSA simple mixer controls through `amixer`. The web server user (www-data)
# must be a member of the "audio" group; no sudo is needed for reading or setting levels.
# Persisting the levels across reboots (alsactl store) goes through orp_helper.
#####################################################################################################

class AlsaMixer {

	private $amixer;

	public function __construct() {
		// ORP_AMIXER allows a stub binary during development/testing.
		$this->amixer = getenv('ORP_AMIXER') ?: '/usr/bin/amixer';
	}


	###############################################
	# Sound Cards
	###############################################

	// Returns [ ['card' => 1, 'id' => 'Device', 'name' => 'USB PnP Sound Device', 'usb' => true], ... ]
	public function get_cards() {
		$file = getenv('ORP_ASOUND_CARDS') ?: '/proc/asound/cards';
		$raw = @file_get_contents($file);
		if ($raw === false) { return []; }
		return self::parse_cards($raw);
	}

	public static function parse_cards($raw) {
		$cards = [];
		$lines = explode("\n", $raw);
		for ($i = 0; $i < count($lines); $i++) {
			// " 1 [Device         ]: USB-Audio - USB PnP Sound Device"
			if (preg_match('/^\s*(\d+)\s+\[([^\]]+)\]:\s*(\S+)\s+-\s+(.*)$/', $lines[$i], $m)) {
				$detail = isset($lines[$i + 1]) ? trim($lines[$i + 1]) : '';
				$cards[] = [
					'card' => (int)$m[1],
					'id' => trim($m[2]),
					'driver' => trim($m[3]),
					'name' => trim($m[4]),
					'detail' => $detail,
					'usb' => (stripos($m[3], 'USB') !== false),
				];
			}
		}
		return $cards;
	}


	###############################################
	# Read Controls
	###############################################

	public function get_controls($card) {
		$card = (int)$card;
		$output = $this->run(['-c', (string)$card, 'scontents'], $exitCode);
		if ($exitCode !== 0) { return false; }
		return self::parse_scontents($output);
	}

	// Parse the output of `amixer scontents` into an array of controls.
	public static function parse_scontents($raw) {
		$controls = [];
		$cur = null;

		foreach (explode("\n", $raw) as $line) {
			if (preg_match("/^Simple mixer control '(.*)',(\d+)$/", $line, $m)) {
				if ($cur) { $controls[] = self::finish_control($cur); }
				$cur = [
					'name' => $m[1],
					'index' => (int)$m[2],
					'caps' => [],
					'limits' => [],
					'items' => [],
					'item' => null,
					'channels' => ['playback' => [], 'capture' => [], 'common' => []],
				];
				continue;
			}
			if (!$cur) { continue; }

			if (preg_match('/^\s+Capabilities:\s*(.*)$/', $line, $m)) {
				$cur['caps'] = preg_split('/\s+/', trim($m[1]));
			} elseif (preg_match('/^\s+(Playback|Capture) channels:/', $line)) {
				// Channel names also appear on the value lines; nothing to do here.
			} elseif (preg_match('/^\s+Limits:\s*(.*)$/', $line, $m)) {
				$cur['limits'] = self::parse_limits($m[1]);
			} elseif (preg_match("/^\s+Items:\s*(.*)$/", $line, $m)) {
				preg_match_all("/'([^']*)'/", $m[1], $items);
				$cur['items'] = $items[1];
			} elseif (preg_match("/^\s+Item0:\s*'(.*)'$/", $line, $m)) {
				$cur['item'] = $m[1];
			} elseif (preg_match('/^\s+([A-Za-z][A-Za-z0-9 ]*?):\s*(.+)$/', $line, $m)) {
				self::parse_channel_line($cur, $m[1], $m[2]);
			}
		}
		if ($cur) { $controls[] = self::finish_control($cur); }

		return $controls;
	}

	private static function parse_limits($text) {
		$limits = [];
		// "Playback 0 - 151 Capture 0 - 16" or "0 - 31"
		if (preg_match_all('/(?:(Playback|Capture)\s+)?(-?\d+)\s*-\s*(-?\d+)/', $text, $mm, PREG_SET_ORDER)) {
			foreach ($mm as $m) {
				$dir = $m[1] ? strtolower($m[1]) : 'common';
				$limits[$dir] = ['min' => (int)$m[2], 'max' => (int)$m[3]];
			}
		}
		return $limits;
	}

	private static function parse_channel_line(&$cur, $channel, $text) {
		$dir = 'common';
		$entry = [];
		$tokens = preg_split('/\s+/', trim($text));

		$flush = function() use (&$cur, &$entry, &$dir, $channel) {
			if (!empty($entry)) {
				$cur['channels'][$dir][] = array_merge(['channel' => $channel], $entry);
			}
			$entry = [];
		};

		foreach ($tokens as $tok) {
			if ($tok === 'Playback' || $tok === 'Capture') {
				$flush();
				$dir = strtolower($tok);
			} elseif (preg_match('/^-?\d+$/', $tok)) {
				$entry['value'] = (int)$tok;
			} elseif (preg_match('/^\[(\d+)%\]$/', $tok, $m)) {
				$entry['percent'] = (int)$m[1];
			} elseif (preg_match('/^\[(-?[\d.]+)dB\]$/', $tok, $m)) {
				$entry['db'] = (float)$m[1];
			} elseif ($tok === '[on]' || $tok === '[off]') {
				$entry['on'] = ($tok === '[on]');
			}
		}
		$flush();
	}

	private static function finish_control($c) {
		$caps = $c['caps'];
		$has = function($cap) use ($caps) { return in_array($cap, $caps, true); };

		$out = [
			'name' => $c['name'],
			'index' => $c['index'],
			'playback' => null,
			'capture' => null,
			'enum' => null,
		];

		foreach (['playback' => 'p', 'capture' => 'c'] as $dir => $prefix) {
			$hasVol = $has($prefix . 'volume') || ($has('volume') && $dir === 'playback');
			$hasSw = $has($prefix . 'switch') || ($has('switch') && $dir === 'playback');
			if (!$hasVol && !$hasSw) { continue; }

			$channels = $c['channels'][$dir];
			if (empty($channels) && $dir === 'playback') { $channels = $c['channels']['common']; }
			$limits = $c['limits'][$dir] ?? ($c['limits']['common'] ?? null);

			$first = $channels[0] ?? [];
			$out[$dir] = [
				'volume' => $hasVol && $limits !== null,
				'switch' => $hasSw,
				'min' => $limits['min'] ?? 0,
				'max' => $limits['max'] ?? 0,
				'value' => $first['value'] ?? null,
				'percent' => $first['percent'] ?? null,
				'db' => $first['db'] ?? null,
				'on' => $first['on'] ?? null,
				'channels' => array_map(function($ch) { return $ch['channel']; }, $channels),
			];
		}

		if (!empty($c['items'])) {
			$out['enum'] = ['items' => $c['items'], 'current' => $c['item']];
		}

		return $out;
	}


	###############################################
	# Set Controls
	###############################################

	// $dir: playback|capture ; $value: integer raw value
	public function set_volume($card, $name, $index, $dir, $value) {
		$this->validate_dir($dir);
		return $this->sset($card, $name, $index, [$dir, (string)(int)$value]);
	}

	public function set_switch($card, $name, $index, $dir, $on) {
		$this->validate_dir($dir);
		if ($dir === 'capture') {
			$arg = $on ? 'cap' : 'nocap';
		} else {
			$arg = $on ? 'unmute' : 'mute';
		}
		return $this->sset($card, $name, $index, [$dir, $arg]);
	}

	public function set_enum($card, $name, $index, $item) {
		$controls = $this->get_controls($card);
		$valid = false;
		foreach ((array)$controls as $ctl) {
			if ($ctl['name'] === $name && $ctl['index'] === (int)$index && $ctl['enum'] && in_array($item, $ctl['enum']['items'], true)) {
				$valid = true;
			}
		}
		if (!$valid) { return false; }
		return $this->sset($card, $name, $index, [$item]);
	}

	private function sset($card, $name, $index, $params) {
		$control = "'" . str_replace("'", '', $name) . "'," . (int)$index;
		$args = array_merge(['-c', (string)(int)$card, '--', 'sset', $control], $params);
		$this->run($args, $exitCode);
		return $exitCode === 0;
	}

	private function validate_dir($dir) {
		if ($dir !== 'playback' && $dir !== 'capture') {
			throw new InvalidArgumentException('Invalid direction');
		}
	}


	###############################################
	# Persist
	###############################################

	// Save current levels so alsa-restore.service applies them at boot.
	public function store() {
		$result = shell_exec('sudo /usr/sbin/orp_helper alsa store 2>&1');
		return trim((string)$result) === 'OK';
	}


	###############################################
	# Helper
	###############################################

	private function run($args, &$exitCode) {
		$cmd = escapeshellcmd($this->amixer);
		foreach ($args as $arg) { $cmd .= ' ' . escapeshellarg($arg); }
		$output = [];
		exec($cmd . ' 2>&1', $output, $exitCode);
		return implode("\n", $output);
	}

}
