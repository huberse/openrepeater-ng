<?php
// --------------------------------------------------------
// SESSION CHECK TO SEE IF USER IS LOGGED IN.
session_start();
header('Content-Type: application/json; charset=UTF-8');
if ((!isset($_SESSION['username'])) || (!isset($_SESSION['userID']))){
	echo '{"login":"timeout"}';
	exit;
}
session_write_close(); // don't block other requests while amixer runs
// --------------------------------------------------------

################################################################################
# AUTOLOAD CLASSES
require_once(rtrim($_SERVER['DOCUMENT_ROOT'], '/') . '/includes/autoloadClasses.php');
################################################################################

$mixer = new AlsaMixer();

function respond($data) {
	echo json_encode($data);
	exit;
}

// I2S audio boards that can be enabled from the UI (see install/scripts/orp_hat)
const AUDIO_BOARDS = [
	'none' => null,
	'usvxcard' => [
		'label' => 'F5SWB/F8ASB µSvxCard (WM8960)',
		'card_id' => 'seeed2micvoicec',
		'audio' => 'alsa:plughw:0|0',  // on-board audio is switched off, so the board is card 0
		'ptt_gpio' => '17',
		'sql_gpio' => '23',
	],
];

// Configured board (config.txt), whether a reboot is pending and whether the card is present
function board_state($mixer) {
	$out = trim((string)shell_exec('sudo /usr/sbin/orp_helper hat get 2>/dev/null'));
	$parts = explode(' ', $out);
	$board = array_key_exists($parts[0], AUDIO_BOARDS) ? $parts[0] : 'unknown';
	$present = [];
	foreach ($mixer->get_cards() as $c) { $present[] = $c['id']; }
	$detected = 'none';
	foreach (AUDIO_BOARDS as $key => $def) {
		if ($def && in_array($def['card_id'], $present, true)) { $detected = $key; }
	}
	return [
		'board' => $board,
		'detected' => $detected,
		'init_pending' => in_array('pending', $parts, true),
		'reboot_required' => ($board !== 'unknown' && $board !== $detected),
	];
}

// Point port 1 at the board: audio device, PTT and squelch GPIO
function configure_board_port($def, $sqlActive) {
	$db = new Database();
	$ports = $db->get_ports();
	$port = $ports[1] ?? ['portNum' => 1, 'portLabel' => 'Port 1', 'portEnabled' => 1, 'portDuplex' => 'full', 'linkGroup' => [1]];
	$port = (array)$port;
	foreach (['hidrawDev', 'hidrawRX_cos', 'hidrawRX_cos_invert', 'hidrawTX_ptt', 'hidrawTX_ptt_invert', 'serialDev', 'serialRX_cos', 'serialRX_cos_invert', 'serialTX_ptt', 'serialTX_ptt_invert'] as $k) {
		unset($port[$k]);
	}
	$port['portNum'] = 1;
	$port['rxAudioDev'] = $def['audio'];
	$port['txAudioDev'] = $def['audio'];
	$port['portType'] = 'GPIO';
	$port['rxMode'] = 'cos';
	$port['rxGPIO'] = $def['sql_gpio'];
	$port['rxGPIO_active'] = $sqlActive;
	$port['txGPIO'] = $def['ptt_gpio'];
	$port['txGPIO_active'] = 'high';
	$db->update_ports_table([1 => $port]);
	$db->set_update_flag(true);
}

$action = $_REQUEST['action'] ?? '';

try {
	switch ($action) {

		case 'cards':
			respond(['status' => 'success', 'cards' => $mixer->get_cards()]);

		case 'controls':
			$card = filter_var($_GET['card'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 31]]);
			if ($card === false || $card === null) { respond(['status' => 'error', 'msg' => 'invalid card']); }
			$controls = $mixer->get_controls($card);
			if ($controls === false) { respond(['status' => 'error', 'msg' => 'amixer failed']); }
			respond(['status' => 'success', 'card' => $card, 'controls' => $controls]);

		case 'set':
			if ($_SERVER['REQUEST_METHOD'] !== 'POST') { respond(['status' => 'error', 'msg' => 'POST required']); }
			$card = filter_var($_POST['card'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 31]]);
			$index = filter_var($_POST['index'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 63]]);
			$name = (string)($_POST['name'] ?? '');
			$type = $_POST['type'] ?? '';
			$dir = $_POST['dir'] ?? '';
			if ($card === false || $card === null || $index === false || $name === '' || strlen($name) > 64) {
				respond(['status' => 'error', 'msg' => 'invalid parameters']);
			}

			if ($type === 'volume') {
				$value = filter_var($_POST['value'] ?? null, FILTER_VALIDATE_INT);
				if ($value === false || $value === null) { respond(['status' => 'error', 'msg' => 'invalid value']); }
				$ok = $mixer->set_volume($card, $name, $index, $dir, $value);
			} elseif ($type === 'switch') {
				$ok = $mixer->set_switch($card, $name, $index, $dir, ($_POST['value'] ?? '') === '1');
			} elseif ($type === 'enum') {
				$ok = $mixer->set_enum($card, $name, $index, (string)($_POST['value'] ?? ''));
			} else {
				respond(['status' => 'error', 'msg' => 'invalid type']);
			}

			if (!$ok) { respond(['status' => 'error', 'msg' => 'amixer failed']); }

			// Return the fresh state of this control so the UI shows real values (dB, percent).
			$fresh = null;
			foreach ((array)$mixer->get_controls($card) as $ctl) {
				if ($ctl['name'] === $name && $ctl['index'] === $index) { $fresh = $ctl; }
			}
			respond(['status' => 'success', 'control' => $fresh]);

		case 'store':
			if ($_SERVER['REQUEST_METHOD'] !== 'POST') { respond(['status' => 'error', 'msg' => 'POST required']); }
			respond(['status' => $mixer->store() ? 'success' : 'error']);

		case 'board_get':
			respond(['status' => 'success'] + board_state($mixer));

		case 'board_set':
			if ($_SERVER['REQUEST_METHOD'] !== 'POST') { respond(['status' => 'error', 'msg' => 'POST required']); }
			$board = $_POST['board'] ?? '';
			if (!array_key_exists($board, AUDIO_BOARDS)) { respond(['status' => 'error', 'msg' => 'invalid board']); }
			$out = trim((string)shell_exec('sudo /usr/sbin/orp_helper hat set ' . escapeshellarg($board) . ' 2>&1'));
			if ($out !== 'OK') { respond(['status' => 'error', 'msg' => 'orp_hat: ' . $out]); }

			$portUpdated = false;
			if ($board !== 'none' && ($_POST['configure_port'] ?? '') === '1') {
				$sqlActive = (($_POST['sql_active'] ?? '') === 'low') ? 'low' : 'high';
				configure_board_port(AUDIO_BOARDS[$board], $sqlActive);
				$portUpdated = true;
			}
			respond(['status' => 'success', 'port_updated' => $portUpdated] + board_state($mixer));

		default:
			respond(['status' => 'error', 'msg' => 'unknown action']);
	}
} catch (InvalidArgumentException $e) {
	respond(['status' => 'error', 'msg' => $e->getMessage()]);
}
