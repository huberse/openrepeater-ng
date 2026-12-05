<?php
// First setup: callsign, web password, radio interface (see wizard/index.php)
// --------------------------------------------------------
// SESSION CHECK TO SEE IF USER IS LOGGED IN.
session_start();
header('Content-Type: application/json; charset=UTF-8');
if ((!isset($_SESSION['username'])) || (!isset($_SESSION['userID']))){
	echo '{"login":"timeout"}';
	exit;
}
// --------------------------------------------------------

################################################################################
# AUTOLOAD CLASSES
require_once(rtrim($_SERVER['DOCUMENT_ROOT'], '/') . '/includes/autoloadClasses.php');
################################################################################

function respond($data) {
	echo json_encode($data);
	exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { respond(['status' => 'error', 'msg' => 'POST required']); }

$errors = [];
$call = strtoupper(trim((string)($_POST['callsign'] ?? '')));
if (!preg_match('#^[A-Z0-9]{1,3}[0-9][A-Z0-9]{0,4}(/[A-Z0-9]{1,4})?$#', $call)) {
	$errors[] = _('Please enter a valid callsign (e.g. HB9XYZ).');
}
$pw = (string)($_POST['password'] ?? '');
if (strlen($pw) < 8) { $errors[] = _('The password must have at least 8 characters.'); }
elseif ($pw !== (string)($_POST['password2'] ?? '')) { $errors[] = _('The passwords do not match.'); }
elseif ($pw === 'openrepeater') { $errors[] = _('Please choose a password other than the default.'); }
$board = $_POST['board'] ?? 'none';
if (!AudioBoards::exists($board)) { $errors[] = 'invalid board'; }
if (($_POST['agree'] ?? '') !== '1') { $errors[] = _('Please confirm that you are responsible for operating the repeater.'); }
if ($errors) { respond(['status' => 'invalid', 'errors' => $errors]); }

$Database = new Database();
$Users = new Users();

// Radio interface
$before = AudioBoards::state();
if ($board === 'usvxcard') {
	$r = AudioBoards::set('usvxcard');
	if ($r !== true) { respond(['status' => 'error', 'msg' => $r]); }
	AudioBoards::configure_port('usvxcard', $_POST['sql_active'] ?? 'high');
} elseif ($before['board'] === 'usvxcard') {
	// back from the µSvxCard to a USB sound card
	$r = AudioBoards::set('none');
	if ($r !== true) { respond(['status' => 'error', 'msg' => $r]); }
	AudioBoards::configure_usb_port();
}

if (!$Users->setPassword((int)$_SESSION['userID'], $pw)) { respond(['status' => 'error', 'msg' => 'password could not be saved']); }
$Database->update_settings(['callSign' => $call]);
$Database->set_update_flag(true);

// Logged in with a callsign from now on: the other pages open normally
$_SESSION['callsign'] = $call;
session_write_close();

$after = AudioBoards::state();
respond(['status' => 'success', 'reboot_required' => $after['reboot_required']]);
