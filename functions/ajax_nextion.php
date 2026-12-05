<?php
// --------------------------------------------------------
// SESSION CHECK TO SEE IF USER IS LOGGED IN.
session_start();
header('Content-Type: application/json; charset=UTF-8');
if ((!isset($_SESSION['username'])) || (!isset($_SESSION['userID']))){
	echo '{"login":"timeout"}';
	exit;
}
session_write_close();
// --------------------------------------------------------

################################################################################
# AUTOLOAD CLASSES
require_once(rtrim($_SERVER['DOCUMENT_ROOT'], '/') . '/includes/autoloadClasses.php');
################################################################################

function respond($data) {
	echo json_encode($data);
	exit;
}

$action = $_REQUEST['action'] ?? 'state';

switch ($action) {
	case 'state':
		respond(['status' => 'success', 'service' => NextionDisplay::helper(['nextion', 'status']), 'uart' => NextionDisplay::uart_state()]);

	case 'save':
		if ($_SERVER['REQUEST_METHOD'] !== 'POST') { respond(['status' => 'error', 'msg' => 'POST required']); }
		$in = json_decode((string)($_POST['config'] ?? ''), true);
		if (!is_array($in)) { respond(['status' => 'error', 'msg' => 'invalid data']); }
		list($cfg, $errors) = NextionDisplay::validate($in);
		if ($errors) { respond(['status' => 'invalid', 'errors' => $errors]); }
		if (!NextionDisplay::save($cfg)) { respond(['status' => 'error', 'msg' => 'could not write ' . NextionDisplay::config_path()]); }

		// The GPIO UART needs config.txt changes (and a reboot)
		$uartChanged = false;
		if ($cfg['enabled'] && $cfg['port'] === '/dev/serial0' && !NextionDisplay::uart_state()['configured']) {
			$out = NextionDisplay::helper(['uart', 'set', 'on']);
			if ($out !== 'OK') { respond(['status' => 'error', 'msg' => 'uart: ' . $out]); }
			$uartChanged = true;
		}
		$out = NextionDisplay::helper(['nextion', 'restart']);
		respond(['status' => ($out === 'OK') ? 'success' : 'error', 'msg' => $out, 'uart_changed' => $uartChanged, 'uart' => NextionDisplay::uart_state()]);

	case 'uart_off':
		if ($_SERVER['REQUEST_METHOD'] !== 'POST') { respond(['status' => 'error', 'msg' => 'POST required']); }
		$out = NextionDisplay::helper(['uart', 'set', 'off']);
		respond(['status' => ($out === 'OK') ? 'success' : 'error', 'msg' => $out, 'uart' => NextionDisplay::uart_state()]);

	default:
		respond(['status' => 'error', 'msg' => 'unknown action']);
}
