<?php
#####################################################################################################
# Audio interface boards (I2S HATs) that can be enabled from the UI, see install/scripts/orp_hat
#####################################################################################################

class AudioBoards {

	const BOARDS = [
		'none' => null,
		'usvxcard' => [
			'label' => 'F5SWB/F8ASB µSvxCard (WM8960)',
			'card_id' => 'seeed2micvoicec',
			'audio' => 'alsa:plughw:0|0',  // on-board audio is switched off, so the board is card 0
			'ptt_gpio' => '17',
			'sql_gpio' => '23',
		],
	];

	// Port options that belong to other port types and must go when the type changes
	const FOREIGN_KEYS = ['hidrawDev', 'hidrawRX_cos', 'hidrawRX_cos_invert', 'hidrawTX_ptt', 'hidrawTX_ptt_invert',
		'serialDev', 'serialRX_cos', 'serialRX_cos_invert', 'serialTX_ptt', 'serialTX_ptt_invert',
		'rxMode', 'rxGPIO', 'rxGPIO_active', 'txGPIO', 'txGPIO_active'];

	public static function exists($board) {
		return array_key_exists($board, self::BOARDS);
	}

	// Enable/disable a board in config.txt. Returns true or an error text.
	public static function set($board) {
		if (!self::exists($board)) { return 'invalid board'; }
		$out = trim((string)shell_exec('sudo /usr/sbin/orp_helper hat set ' . escapeshellarg($board) . ' 2>&1'));
		return ($out === 'OK') ? true : 'orp_hat: ' . $out;
	}

	// Configured board (config.txt), whether a reboot is pending and whether the card is present
	public static function state($mixer = null) {
		$mixer = $mixer ?: new AlsaMixer();
		$out = trim((string)shell_exec('sudo /usr/sbin/orp_helper hat get 2>/dev/null'));
		$parts = explode(' ', $out);
		$board = self::exists($parts[0]) ? $parts[0] : 'unknown';
		$present = [];
		foreach ($mixer->get_cards() as $c) { $present[] = $c['id']; }
		$detected = 'none';
		foreach (self::BOARDS as $key => $def) {
			if ($def && in_array($def['card_id'], $present, true)) { $detected = $key; }
		}
		return [
			'board' => $board,
			'detected' => $detected,
			'init_pending' => in_array('pending', $parts, true),
			'reboot_required' => ($board !== 'unknown' && $board !== $detected),
		];
	}

	private static function port1($db) {
		$ports = $db->get_ports();
		$port = (array)($ports[1] ?? ['portNum' => 1, 'portLabel' => 'Port 1', 'portEnabled' => 1, 'portDuplex' => 'full', 'linkGroup' => []]);
		foreach (self::FOREIGN_KEYS as $k) { unset($port[$k]); }
		$port['portNum'] = 1;
		return $port;
	}

	// Point port 1 at the board: audio device, PTT and squelch GPIO
	public static function configure_port($board, $sqlActive = 'high') {
		$def = self::BOARDS[$board] ?? null;
		if (!$def) { return; }
		$db = new Database();
		$port = self::port1($db);
		$port['rxAudioDev'] = $def['audio'];
		$port['txAudioDev'] = $def['audio'];
		$port['portType'] = 'GPIO';
		$port['rxMode'] = 'cos';
		$port['rxGPIO'] = $def['sql_gpio'];
		$port['rxGPIO_active'] = ($sqlActive === 'low') ? 'low' : 'high';
		$port['txGPIO'] = $def['ptt_gpio'];
		$port['txGPIO_active'] = 'high';
		$db->update_ports_table([1 => $port]);
		$db->set_update_flag(true);
	}

	// Port 1 as the image default: USB sound card (CM108), PTT/COS through hidraw
	public static function configure_usb_port() {
		$db = new Database();
		$port = self::port1($db);
		$port['rxAudioDev'] = 'alsa:plughw:1|0';
		$port['txAudioDev'] = 'alsa:plughw:1|0';
		$port['portType'] = 'HiDraw';
		$port['hidrawDev'] = '/dev/hidraw0';
		$port['hidrawRX_cos'] = 'VOL_DN';
		$port['hidrawTX_ptt'] = 'GPIO3';
		$db->update_ports_table([1 => $port]);
		$db->set_update_flag(true);
	}
}
