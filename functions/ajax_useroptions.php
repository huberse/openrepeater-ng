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

$action = $_REQUEST['action'] ?? 'read';

switch ($action) {
	case 'read':
		$text = SVXLinkUserOptions::read();
		respond([
			'status' => 'success',
			'path' => SVXLinkUserOptions::path(),
			'content' => $text,
			'errors' => SVXLinkUserOptions::parse($text)['errors'],
		]);

	case 'validate':
		if ($_SERVER['REQUEST_METHOD'] !== 'POST') { respond(['status' => 'error', 'msg' => 'POST required']); }
		$errors = SVXLinkUserOptions::parse((string)($_POST['content'] ?? ''))['errors'];
		respond(['status' => empty($errors) ? 'success' : 'invalid', 'errors' => $errors]);

	case 'save':
		if ($_SERVER['REQUEST_METHOD'] !== 'POST') { respond(['status' => 'error', 'msg' => 'POST required']); }
		$result = SVXLinkUserOptions::save((string)($_POST['content'] ?? ''));
		if (!$result['ok']) { respond(['status' => 'invalid', 'errors' => $result['errors']]); }
		$Database = new Database();
		$Database->set_update_flag(true);
		respond(['status' => 'success']);

	default:
		respond(['status' => 'error', 'msg' => 'unknown action']);
}
