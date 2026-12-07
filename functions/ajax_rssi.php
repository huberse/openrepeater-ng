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
		respond(['status' => 'success', 'state' => RssiMeter::get_state(), 'service' => RssiMeter::helper(['status']),
			'reports' => RssiMeter::get_reports(30)]);

	case 'save':
		if ($_SERVER['REQUEST_METHOD'] !== 'POST') { respond(['status' => 'error', 'msg' => 'POST required']); }
		$in = json_decode((string)($_POST['config'] ?? ''), true);
		if (!is_array($in)) { respond(['status' => 'error', 'msg' => 'invalid data']); }
		list($cfg, $errors) = RssiMeter::validate($in, RssiMeter::module_ids());
		if ($errors) { respond(['status' => 'invalid', 'errors' => $errors]); }
		$old = RssiMeter::get_config();
		if (!RssiMeter::save($cfg)) { respond(['status' => 'error', 'msg' => 'could not write ' . RssiMeter::config_path()]); }
		// the report command lives in the SVXLink TCL: rebuild needed when it changes
		$tclChanged = RssiMeter::tcl_procs($old) !== RssiMeter::tcl_procs($cfg);
		if ($tclChanged) {
			$Database = new Database();
			$Database->set_update_flag(true);
		}
		$out = RssiMeter::helper(['restart']);
		respond(['status' => ($out === 'OK') ? 'success' : 'error', 'msg' => $out, 'config' => $cfg, 'rebuild' => $tclChanged]);

	default:
		respond(['status' => 'error', 'msg' => 'unknown action']);
}
