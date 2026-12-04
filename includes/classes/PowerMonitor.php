<?php
#####################################################################################################
# Power monitor (emergency / battery operation) settings
# The daemon is install/scripts/orp_powermon (service orp-powermon).
#####################################################################################################

class PowerMonitor {

	const ACTIONS = ['none', 'high', 'low', 'pulse', 'pulse_low'];
	const MAX_OUTPUTS = 6;

	public static function config_path() {
		return getenv('ORP_POWERMON_CONFIG') ?: '/etc/openrepeater/powermon.json';
	}

	public static function state_path() {
		return (getenv('ORP_POWERMON_RUN') ?: '/run/orp-powermon') . '/state.json';
	}

	public static function defaults() {
		return [
			'enabled' => false,
			'chip' => 'gpiochip0',
			'input_pin' => '',
			'input_bias' => 'pullup',
			'battery_level' => 'low',
			'debounce' => 5,
			'pulse_ms' => 500,
			'outputs' => [],
			'webhook' => '',
			'notify_on_start' => false,
		];
	}

	public static function get_config() {
		$cfg = json_decode((string)@file_get_contents(self::config_path()), true);
		return array_merge(self::defaults(), is_array($cfg) ? $cfg : []);
	}

	// Current state written by the daemon, or null if it is not running/configured
	public static function get_state() {
		$state = json_decode((string)@file_get_contents(self::state_path()), true);
		return is_array($state) ? $state : null;
	}

	// Validate input from the form. Returns [config, errors]
	public static function validate($in, $usedPins = []) {
		$errors = [];
		$cfg = self::defaults();
		$cfg['enabled'] = !empty($in['enabled']);
		$cfg['input_bias'] = in_array($in['input_bias'] ?? '', ['pullup', 'pulldown', 'none'], true) ? $in['input_bias'] : 'pullup';
		$cfg['battery_level'] = (($in['battery_level'] ?? '') === 'high') ? 'high' : 'low';
		$cfg['debounce'] = max(0, min(600, (float)($in['debounce'] ?? 5)));
		$cfg['pulse_ms'] = max(50, min(10000, (int)($in['pulse_ms'] ?? 500)));
		$cfg['notify_on_start'] = !empty($in['notify_on_start']);

		$pins = [];
		$checkPin = function($value, $what) use (&$errors, &$pins, $usedPins) {
			$value = trim((string)$value);
			if (!preg_match('/^\d{1,2}$/', $value) || (int)$value > 27) {
				$errors[] = $what . ': ' . _('GPIO number 0-27 required');
				return null;
			}
			$pin = (int)$value;
			if (in_array($pin, $pins, true)) { $errors[] = $what . ': ' . sprintf(_('GPIO %d is used twice'), $pin); }
			if (isset($usedPins[$pin])) { $errors[] = $what . ': ' . sprintf(_('GPIO %d is already used by %s'), $pin, $usedPins[$pin]); }
			$pins[] = $pin;
			return $pin;
		};

		$inputPin = trim((string)($in['input_pin'] ?? ''));
		if ($inputPin !== '' || $cfg['enabled']) {
			$cfg['input_pin'] = $checkPin($inputPin, _('AC fail input'));
		}

		foreach (array_slice((array)($in['outputs'] ?? []), 0, self::MAX_OUTPUTS) as $i => $o) {
			if (trim((string)($o['pin'] ?? '')) === '') { continue; }
			$label = trim(mb_substr(strip_tags((string)($o['label'] ?? '')), 0, 40));
			$pin = $checkPin($o['pin'], sprintf(_('Output %d'), $i + 1));
			$battery = in_array($o['battery'] ?? '', self::ACTIONS, true) ? $o['battery'] : 'none';
			$ac = in_array($o['ac'] ?? '', self::ACTIONS, true) ? $o['ac'] : 'none';
			$cfg['outputs'][] = ['pin' => $pin, 'label' => $label, 'battery' => $battery, 'ac' => $ac];
		}

		$webhook = trim((string)($in['webhook'] ?? ''));
		if ($webhook !== '' && !preg_match('#^https?://[^\s]+$#', $webhook)) {
			$errors[] = _('Webhook must be an http:// or https:// URL');
		}
		$cfg['webhook'] = $webhook;

		return [$cfg, $errors];
	}

	public static function save($cfg) {
		return @file_put_contents(self::config_path(), json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n") !== false;
	}

	public static function helper($args) {
		$cmd = 'sudo /usr/sbin/orp_helper powermon';
		foreach ($args as $a) { $cmd .= ' ' . escapeshellarg($a); }
		return trim((string)shell_exec($cmd . ' 2>&1'));
	}

	// GPIO pins used by ports and other functions (pin => description)
	public static function used_pins() {
		$used = [];
		$db = new Database();
		foreach ((array)$db->get_gpios() as $row) {
			if (is_numeric($row['gpio_num'] ?? null)) { $used[(int)$row['gpio_num']] = $row['description']; }
		}
		return $used;
	}
}
