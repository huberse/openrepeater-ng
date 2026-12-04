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
		respond(['status' => 'success', 'state' => PowerMonitor::get_state(), 'service' => PowerMonitor::helper(['status'])]);

	case 'save':
		if ($_SERVER['REQUEST_METHOD'] !== 'POST') { respond(['status' => 'error', 'msg' => 'POST required']); }
		$in = json_decode((string)($_POST['config'] ?? ''), true);
		if (!is_array($in)) { respond(['status' => 'error', 'msg' => 'invalid data']); }
		list($cfg, $errors) = PowerMonitor::validate($in, PowerMonitor::used_pins());
		if ($errors) { respond(['status' => 'invalid', 'errors' => $errors]); }
		if (!PowerMonitor::save($cfg)) { respond(['status' => 'error', 'msg' => 'could not write ' . PowerMonitor::config_path()]); }
		$out = PowerMonitor::helper(['restart']);
		respond(['status' => ($out === 'OK') ? 'success' : 'error', 'msg' => $out, 'config' => $cfg]);

	case 'test':
		if ($_SERVER['REQUEST_METHOD'] !== 'POST') { respond(['status' => 'error', 'msg' => 'POST required']); }
		$mode = $_POST['mode'] ?? '';
		if (!in_array($mode, ['battery', 'ac', 'off'], true)) { respond(['status' => 'error', 'msg' => 'invalid mode']); }
		$out = PowerMonitor::helper(['test', $mode]);
		respond(['status' => ($out === 'OK') ? 'success' : 'error', 'msg' => $out]);

	default:
		respond(['status' => 'error', 'msg' => 'unknown action']);
}
