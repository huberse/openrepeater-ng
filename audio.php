<?php
// --------------------------------------------------------
// SESSION CHECK TO SEE IF USER IS LOGGED IN.
session_start();
if ((!isset($_SESSION['username'])) || (!isset($_SESSION['userID']))){
	header('location: index.php'); // If they aren't logged in, send them to login page.
} elseif (!isset($_SESSION['callsign'])) {
	header('location: wizard/index.php'); // If they are logged in, but they haven't set a callsign then send them to setup wizard.
} else { // If they are logged in and have set a callsign, show the page.
// --------------------------------------------------------

$customJS = 'page-audio.js'; // 'file1.js, file2.js, ... '
$customCSS = 'page-audio.css'; // 'file1.css, file2.css, ... '

include('includes/header.php');

// Which sound cards are used by enabled SVXLink ports? (e.g. "alsa:plughw:1|0")
$usedCards = [];
foreach ((array)$Database->get_ports() as $port) {
	if (empty($port['portEnabled'])) { continue; }
	foreach (['rxAudioDev' => 'RX', 'txAudioDev' => 'TX'] as $field => $dirLabel) {
		if (preg_match('/hw:(\d+)/', $port[$field] ?? '', $m)) {
			$usedCards[(int)$m[1]][] = $port['portLabel'] . ' (' . $dirLabel . ')';
		}
	}
}
?>

        <!-- page content -->
        <div class="right_col" role="main">
          <div class="">
            <div class="page-title">
              <div class="title_full">
                <h3><i class="fa fa-sliders"></i> <?=_('Audio Levels')?></h3>
              </div>
            </div>

            <div class="clearfix"></div>

            <div class="row">
              <div class="col-md-12 col-xs-12">
                <div class="x_panel">
                  <div class="x_title">
                    <h4 class="navbar-left"><?=_('Sound Card')?></h4>
                    <div class="navbar-right">
                      <button id="mixerReload" class="btn btn-default btn-sm" type="button"><i class="fa fa-refresh"></i> <?=_('Reload')?></button>
                      <button id="mixerStore" class="btn btn-success btn-sm" type="button"><i class="fa fa-save"></i> <?=_('Save as Boot Default')?></button>
                    </div>
                    <div class="clearfix"></div>
                  </div>
                  <div class="x_content">
                    <ul id="cardTabs" class="nav nav-tabs bar_tabs" role="tablist"></ul>
                    <div id="cardInfo" class="mixer-cardinfo"></div>
                    <div id="mixerHints"></div>
                    <div id="mixerControls" class="mixer-controls">
                      <p class="text-muted"><i class="fa fa-spinner fa-spin"></i> <?=_('Loading sound cards...')?></p>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <div class="row">
              <div class="col-md-12 col-xs-12">
                <div class="x_panel">
                  <div class="x_title"><h4><?=_('Notes')?></h4></div>
                  <div class="x_content">
                    <ul>
                      <li><?=_('Changes take effect immediately, also while SVXLink is running. Adjust TX level while keying the transmitter and listening on a second radio.')?></li>
                      <li><?=_('"Save as Boot Default" stores the current levels so they are restored after a reboot.')?></li>
                      <li><?=_('USB sound cards (CM108 and similar): set "Mic" capture for RX audio, "Speaker" playback for TX audio. Turn the "Mic" playback switch off (otherwise RX audio loops back into the transmitter) and turn "Auto Gain Control" off.')?></li>
                    </ul>
                  </div>
                </div>
              </div>
            </div>

          </div>
        </div>
        <!-- /page content -->

<script>
	var mixerUsedCards = <?= json_encode((object)$usedCards) ?>;
	var mixerText = {
		playback: '<?=_('Playback')?>',
		capture: '<?=_('Capture')?>',
		volume: '<?=_('Volume')?>',
		on: '<?=_('On')?>',
		off: '<?=_('Off')?>',
		noCards: '<?=_('No sound cards found.')?>',
		noControls: '<?=_('This sound card has no adjustable controls.')?>',
		usedBy: '<?=_('Used by SVXLink')?>',
		saved: '<?=_('Audio levels saved')?>',
		savedText: '<?=_('The current levels will be restored at boot.')?>',
		error: '<?=_('Error')?>',
		errorText: '<?=_('The mixer setting could not be changed.')?>',
		hintLoopback: '<?=_('"Mic" playback is switched on. RX audio is routed straight back to the output and may be transmitted.')?>',
		hintAgc: '<?=_('"Auto Gain Control" is on. For repeater use it should normally be off.')?>'
	};
</script>

<?php include('includes/footer.php'); ?>

<?php
// --------------------------------------------------------
// SESSION CHECK TO SEE IF USER IS LOGGED IN.
 } // close ELSE to end login check from top of page
// --------------------------------------------------------
?>
