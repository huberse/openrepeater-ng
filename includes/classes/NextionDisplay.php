<?php
#####################################################################################################
# Nextion display settings (service orp-nextion, script install/scripts/orp_nextion)
#####################################################################################################

class NextionDisplay {

	const FIELDS = ['rx', 'tx', 'status', 'connection', 'cpu', 'ip', 'temp', 'power', 'time'];
	const ACTIONS = ['refresh', 'shutdown', 'reboot', 'svxlink_restart', 'svxlink_stop', 'svxlink_start'];
	const BAUDS = [2400, 4800, 9600, 19200, 38400, 57600, 115200, 230400];
	const MAX_BUTTONS = 8;

	public static function config_path() {
		return getenv('ORP_NEXTION_CONFIG') ?: '/etc/openrepeater/nextion.json';
	}

	public static function defaults() {
		return [
			'enabled' => false,
			'port' => '/dev/serial0',
			'baud' => 9600,
			'radio_port' => 1,
			'objects' => [
				'rx' => 'brx.val', 'tx' => 'btx.val', 'status' => 'tstatus.txt',
				'connection' => 'tconnection.txt', 'cpu' => 'jcpu.val', 'ip' => 'tip.txt',
				'temp' => '', 'power' => '', 'time' => '',
			],
			'page_ready' => 'Main',
			'page_shutdown' => 'Safe',
			'buttons' => [['code' => 42, 'action' => 'refresh'], ['code' => 99, 'action' => 'shutdown']],
			'texts' => [
				'started' => 'Repeater started', 'stopped' => 'Repeater stopped',
				'battery' => 'ON BATTERY', 'mains' => 'Mains power restored',
				'shutdown' => 'Shutting down...', 'reboot' => 'Rebooting...',
			],
		];
	}

	public static function get_config() {
		$cfg = json_decode((string)@file_get_contents(self::config_path()), true);
		$def = self::defaults();
		if (!is_array($cfg)) { return $def; }
		$out = array_merge($def, $cfg);
		$out['objects'] = array_merge($def['objects'], (array)($cfg['objects'] ?? []));
		$out['texts'] = array_merge($def['texts'], (array)($cfg['texts'] ?? []));
		if (!isset($cfg['buttons'])) { $out['buttons'] = $def['buttons']; }
		return $out;
	}

	// Serial ports to offer: GPIO UART plus USB adapters that are plugged in
	public static function port_options() {
		$ports = ['/dev/serial0' => _('GPIO UART (GPIO 14/15, µSvxCard display connector)')];
		foreach (array_merge(glob('/dev/ttyUSB*') ?: [], glob('/dev/ttyACM*') ?: [], glob('/dev/serial/by-id/*') ?: []) as $p) {
			$ports[$p] = $p;
		}
		return $ports;
	}

	public static function validate($in) {
		$errors = [];
		$cfg = self::defaults();
		$cfg['enabled'] = !empty($in['enabled']);

		$port = trim((string)($in['port'] ?? ''));
		if (!preg_match('#^/dev/[A-Za-z0-9._/:\-]+$#', $port) || strpos($port, '..') !== false) {
			$errors[] = _('Invalid serial port');
		}
		$cfg['port'] = $port;
		$baud = (int)($in['baud'] ?? 9600);
		$cfg['baud'] = in_array($baud, self::BAUDS, true) ? $baud : 9600;
		$cfg['radio_port'] = max(1, min(16, (int)($in['radio_port'] ?? 1)));

		foreach (self::FIELDS as $field) {
			$v = trim((string)($in['objects'][$field] ?? ''));
			if ($v !== '' && !preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)*\.(txt|val|pco|bco|pic|picc)$/', $v)) {
				$errors[] = sprintf(_('Invalid object for "%s": use e.g. t0.txt, Main.t0.txt or j0.val'), $field);
			}
			$cfg['objects'][$field] = $v;
		}
		foreach (['page_ready', 'page_shutdown'] as $k) {
			$v = trim((string)($in[$k] ?? ''));
			if ($v !== '' && !preg_match('/^[A-Za-z0-9_]{1,32}$/', $v)) { $errors[] = _('Invalid page name') . ': ' . $v; }
			$cfg[$k] = $v;
		}

		foreach (array_keys($cfg['texts']) as $k) {
			$v = trim(str_replace(['"', '\\', "\n", "\r"], ["'", '/', ' ', ' '], (string)($in['texts'][$k] ?? '')));
			if ($v !== '') { $cfg['texts'][$k] = mb_substr($v, 0, 60); }
		}

		$cfg['buttons'] = [];
		$codes = [];
		foreach (array_slice((array)($in['buttons'] ?? []), 0, self::MAX_BUTTONS) as $b) {
			$code = trim((string)($b['code'] ?? ''));
			if ($code === '') { continue; }
			if (!preg_match('/^\d{1,3}$/', $code) || (int)$code > 255) { $errors[] = _('Button code must be 0-255'); continue; }
			if (in_array((int)$code, $codes, true)) { $errors[] = sprintf(_('Button code %d is used twice'), (int)$code); }
			$codes[] = (int)$code;
			$action = in_array($b['action'] ?? '', self::ACTIONS, true) ? $b['action'] : 'refresh';
			$cfg['buttons'][] = ['code' => (int)$code, 'action' => $action];
		}
		return [$cfg, $errors];
	}

	public static function save($cfg) {
		return @file_put_contents(self::config_path(), json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n") !== false;
	}

	public static function helper($args) {
		$cmd = 'sudo /usr/sbin/orp_helper';
		foreach ($args as $a) { $cmd .= ' ' . escapeshellarg($a); }
		return trim((string)shell_exec($cmd . ' 2>&1'));
	}

	// GPIO UART: configured in config.txt, and active (serial0 -> ttyAMA0 without Bluetooth)?
	public static function uart_state() {
		$configured = self::helper(['uart', 'get']) === 'on';
		$target = @readlink('/dev/serial0');
		$active = ($target !== false && basename($target) === 'ttyAMA0' && !file_exists('/sys/class/bluetooth/hci0'));
		return ['configured' => $configured, 'active' => $active, 'reboot_required' => ($configured && !$active)];
	}
}
