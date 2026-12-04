<?php
#####################################################################################################
# SVXLink User Options
#
# Hand-written SVXLink settings that survive every "Rebuild" from the web UI.
# The file uses the SVXLink INI format:
#
#   [SimplexLogic]       section, created if the UI does not generate it
#   KEY=VALUE            sets a key, replaces the value the UI generated
#   KEY+=VALUE           appends to a comma separated list (e.g. MODULES, LINKS)
#   KEY=                 empty value: removes a key the UI generated
#   # or ;               comment
#
# The options are merged into the generated files in Functions::write_config():
# svxlink.conf gets every section, svxlink.d/Module*.conf only the sections it contains.
#####################################################################################################

class SVXLinkUserOptions {

	const DEFAULT_PATH = '/etc/openrepeater/useroptions.conf';
	const MAX_SIZE = 65536;

	public static function path() {
		return getenv('ORP_USEROPTIONS') ?: self::DEFAULT_PATH;
	}

	public static function read() {
		$text = @file_get_contents(self::path());
		return ($text === false) ? '' : $text;
	}

	// Validate and write. Returns ['ok' => bool, 'errors' => [...]]
	public static function save($text) {
		$text = str_replace("\r\n", "\n", (string)$text);
		if (strlen($text) > self::MAX_SIZE) {
			return ['ok' => false, 'errors' => [['line' => 0, 'msg' => 'File is too large']]];
		}
		$parsed = self::parse($text);
		if (!empty($parsed['errors'])) {
			return ['ok' => false, 'errors' => $parsed['errors']];
		}
		if ($text !== '' && substr($text, -1) !== "\n") { $text .= "\n"; }
		if (@file_put_contents(self::path(), $text) === false) {
			return ['ok' => false, 'errors' => [['line' => 0, 'msg' => 'Could not write ' . self::path()]]];
		}
		return ['ok' => true, 'errors' => []];
	}

	// Returns ['sections' => [name => [[op, key, value], ...]], 'errors' => [[line, msg], ...]]
	public static function parse($text) {
		$sections = [];
		$errors = [];
		$current = null;
		foreach (explode("\n", str_replace("\r\n", "\n", (string)$text)) as $i => $raw) {
			$lineNo = $i + 1;
			$line = trim($raw);
			if ($line === '' || $line[0] === '#' || $line[0] === ';') { continue; }

			if (preg_match('/^\[([A-Za-z0-9_.\-]+)\]$/', $line, $m)) {
				$current = $m[1];
				if (!isset($sections[$current])) { $sections[$current] = []; }
				continue;
			}
			if ($line[0] === '[') {
				$errors[] = ['line' => $lineNo, 'msg' => 'Invalid section name (letters, digits, _ . - only)'];
				continue;
			}
			if (!preg_match('/^([A-Za-z0-9_]+)\s*(\+?=)(.*)$/', $line, $m)) {
				$errors[] = ['line' => $lineNo, 'msg' => 'Expected KEY=VALUE, KEY+=VALUE or [SECTION]'];
				continue;
			}
			if ($current === null) {
				$errors[] = ['line' => $lineNo, 'msg' => 'Key outside of a [SECTION]'];
				continue;
			}
			$sections[$current][] = [($m[2] === '+=') ? 'append' : 'set', $m[1], trim($m[3])];
		}
		return ['sections' => $sections, 'errors' => $errors];
	}

	// Merge the user options into a generated config array (section => [key => value]).
	// $addMissing: also add sections that are not in $data.
	public static function apply(array $data, $addMissing) {
		$parsed = self::parse(self::read());
		if (!empty($parsed['errors'])) { return $data; } // never write half-applied options

		foreach ($parsed['sections'] as $section => $ops) {
			if (!isset($data[$section])) {
				if (!$addMissing) { continue; }
				$data[$section] = [];
			}
			foreach ($ops as list($op, $key, $value)) {
				if ($op === 'append' && isset($data[$section][$key]) && trim($data[$section][$key]) !== '') {
					$data[$section][$key] = rtrim(trim($data[$section][$key]), ',') . ',' . $value;
				} else {
					$data[$section][$key] = $value; // empty value: build_ini() leaves the key out
				}
			}
		}
		return $data;
	}

	public static function has_options() {
		$parsed = self::parse(self::read());
		return !empty($parsed['sections']);
	}
}
