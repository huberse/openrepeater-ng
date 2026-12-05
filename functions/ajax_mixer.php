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
			respond(['status' => 'success'] + AudioBoards::state($mixer));

		case 'board_set':
			if ($_SERVER['REQUEST_METHOD'] !== 'POST') { respond(['status' => 'error', 'msg' => 'POST required']); }
			$board = $_POST['board'] ?? '';
			if (!AudioBoards::exists($board)) { respond(['status' => 'error', 'msg' => 'invalid board']); }
			$result = AudioBoards::set($board);
			if ($result !== true) { respond(['status' => 'error', 'msg' => $result]); }

			$portUpdated = false;
			if ($board !== 'none' && ($_POST['configure_port'] ?? '') === '1') {
				AudioBoards::configure_port($board, $_POST['sql_active'] ?? 'high');
				$portUpdated = true;
			}
			respond(['status' => 'success', 'port_updated' => $portUpdated] + AudioBoards::state($mixer));

		default:
			respond(['status' => 'error', 'msg' => 'unknown action']);
	}
} catch (InvalidArgumentException $e) {
	respond(['status' => 'error', 'msg' => $e->getMessage()]);
}
