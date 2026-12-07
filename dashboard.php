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
?>

<?php
$customJS = 'page-dashboard.js'; // 'file1.js, file2.js, ... '
$customCSS = 'page-dashboard.css'; // 'file1.css, file2.css, ... '

include('includes/header.php');

// Pre-populate receivers/transmitters from the enabled ports, labelled like SVXLink names them.
$liveRadios = ['rx' => [], 'tx' => []];
foreach ((array)$Database->get_ports() as $port) {
	if (empty($port['portEnabled'])) { continue; }
	$liveRadios['rx']['RX_Port' . $port['portNum']] = $port['portLabel'];
	$liveRadios['tx']['TX_Port' . $port['portNum']] = $port['portLabel'];
}
?>

        <!-- page content -->
        <div class="right_col" role="main">
          <div class="">
            <div class="page-title">
              <div class="title_full">
                <h3><i class="fa fa-tachometer"></i> <?=_('Dashboard')?> <small id="liveCallsign"><?= htmlspecialchars($settings['callSign'] ?? '') ?></small></h3>
              </div>
            </div>

            <div class="clearfix"></div>

            <div id="liveNoLog" class="alert alert-info" style="display:none;">
              <i class="fa fa-info-circle"></i> <?=_('The SVXLink log file is not available yet. Live status appears as soon as SVXLink has been started.')?>
            </div>
            <div id="liveThrottle" class="alert alert-danger" style="display:none;"></div>

            <!-- Status tiles -->
            <div class="row live-tiles">

              <div class="col-lg-3 col-sm-6 col-xs-12">
                <div class="x_panel live-tile">
                  <div class="live-tile-label"><?=_('SVXLink Service')?></div>
                  <div class="live-tile-value"><span id="liveService" class="label label-default">…</span></div>
                  <div class="live-tile-actions btn-group btn-group-xs">
                    <button type="button" class="btn btn-default live-svc" data-op="start"><i class="fa fa-play"></i> <?=_('Start')?></button>
                    <button type="button" class="btn btn-default live-svc" data-op="restart"><i class="fa fa-refresh"></i> <?=_('Restart')?></button>
                    <button type="button" class="btn btn-default live-svc" data-op="stop"><i class="fa fa-stop"></i> <?=_('Stop')?></button>
                  </div>
                </div>
              </div>

              <div class="col-lg-3 col-sm-6 col-xs-12">
                <div class="x_panel live-tile">
                  <div class="live-tile-label"><i class="fa fa-download"></i> <?=_('Receive (Squelch)')?></div>
                  <div id="liveRx" class="live-lamps"></div>
                </div>
              </div>

              <div class="col-lg-3 col-sm-6 col-xs-12">
                <div class="x_panel live-tile">
                  <div class="live-tile-label"><i class="fa fa-upload"></i> <?=_('Transmit (PTT)')?></div>
                  <div id="liveTx" class="live-lamps"></div>
                </div>
              </div>

              <div class="col-lg-3 col-sm-6 col-xs-12">
                <div class="x_panel live-tile">
                  <div class="live-tile-label"><i class="fa fa-plug"></i> <?=_('Activity')?></div>
                  <div class="live-kv"><span><?=_('Repeater')?></span><strong id="liveRepeater">–</strong></div>
                  <div class="live-kv"><span><?=_('Module')?></span><strong id="liveModule">–</strong></div>
                  <div class="live-kv"><span><?=_('EchoLink')?></span><strong id="liveEcholink">–</strong></div>
                  <div class="live-kv"><span><?=_('Reflector TG')?></span><strong id="liveTg">–</strong></div>
                  <div class="live-kv"><span><?=_('Last DTMF')?></span><strong id="liveDtmf">–</strong></div>
                </div>
              </div>

            </div>

            <div class="row">

              <!-- Live log -->
              <div class="col-md-8 col-xs-12">
                <div class="x_panel">
                  <div class="x_title">
                    <h4 class="navbar-left"><i class="fa fa-terminal"></i> <?=_('Live Log')?></h4>
                    <div class="navbar-right live-log-tools">
                      <label class="live-check"><input type="checkbox" id="liveEventsOnly"> <?=_('Events only')?></label>
                      <button type="button" id="livePause" class="btn btn-default btn-xs"><i class="fa fa-pause"></i> <?=_('Pause')?></button>
                      <button type="button" id="liveClear" class="btn btn-default btn-xs"><i class="fa fa-eraser"></i> <?=_('Clear')?></button>
                    </div>
                    <div class="clearfix"></div>
                  </div>
                  <div class="x_content">
                    <div id="liveLog" class="live-log"></div>
                  </div>
                </div>
              </div>

              <div class="col-md-4 col-xs-12">

                <!-- Last heard -->
                <div class="x_panel">
                  <div class="x_title"><h4><i class="fa fa-headphones"></i> <?=_('Last Heard')?></h4></div>
                  <div class="x_content">
                    <table class="table table-condensed live-heard">
                      <thead><tr><th><?=_('Time')?></th><th><?=_('Station / Source')?></th><th class="text-right"><?=_('Duration')?></th></tr></thead>
                      <tbody id="liveHeard"><tr class="live-empty"><td colspan="3" class="text-muted"><?=_('Nothing heard yet')?></td></tr></tbody>
                    </table>
                  </div>
                </div>

                <!-- System -->
                <div class="x_panel">
                  <div class="x_title"><h4><i class="fa fa-server"></i> <?=_('System')?></h4></div>
                  <div class="x_content">
                    <div class="live-kv"><span><?=_('Hostname')?></span><strong id="sysHost">–</strong></div>
                    <div class="live-kv"><span><?=_('IP Address')?></span><strong id="sysIp">–</strong></div>
                    <div class="live-kv"><span><?=_('Uptime')?></span><strong id="sysUptime">–</strong></div>
                    <div class="live-kv"><span><?=_('CPU Temperature')?></span><strong id="sysTemp">–</strong></div>
                    <div class="live-kv"><span><?=_('WiFi Signal')?></span><strong id="sysWifi">–</strong></div>
                    <div class="live-kv" id="sysRssiRow" style="display:none;"><span><?=_('RX Signal (RSSI)')?></span><strong id="sysRssi">–</strong></div>
                    <div class="live-kv" id="sysPowerRow" style="display:none;"><span><?=_('Power')?></span><strong id="sysPower">–</strong></div>
                    <div class="live-bar-label"><span><?=_('CPU Load')?></span><span id="sysLoadTxt"></span></div>
                    <div class="progress progress-sm"><div id="sysLoad" class="progress-bar progress-bar-success" style="width:0%"></div></div>
                    <div class="live-bar-label"><span><?=_('Memory')?></span><span id="sysMemTxt"></span></div>
                    <div class="progress progress-sm"><div id="sysMem" class="progress-bar progress-bar-info" style="width:0%"></div></div>
                    <div class="live-bar-label"><span><?=_('Disk')?></span><span id="sysDiskTxt"></span></div>
                    <div class="progress progress-sm"><div id="sysDisk" class="progress-bar progress-bar-info" style="width:0%"></div></div>
                  </div>
                </div>

              </div>
            </div>

          </div>
        </div>
        <!-- /page content -->

<script>
	var liveRadios = <?= json_encode($liveRadios, JSON_FORCE_OBJECT) ?>;
	var liveText = {
		open: '<?=_('OPEN')?>',
		closed: '<?=_('closed')?>',
		on: '<?=_('ON AIR')?>',
		off: '<?=_('off')?>',
		up: '<?=_('active')?>',
		down: '<?=_('idle')?>',
		none: '–',
		connected: '<?=_('connected')?>',
		active: '<?=_('running')?>',
		inactive: '<?=_('stopped')?>',
		failed: '<?=_('FAILED')?>',
		activating: '<?=_('starting')?>',
		deactivating: '<?=_('stopping')?>',
		unknown: '<?=_('unknown')?>',
		paused: '<?=_('Resume')?>',
		pause: '<?=_('Pause')?>',
		local: '<?=_('Local RF')?>',
		undervoltageNow: '<?=_('Under-voltage detected right now! Use a proper 5.1V/3A power supply, otherwise the Pi may crash or corrupt the SD card.')?>',
		undervoltageBoot: '<?=_('Under-voltage has occurred since the last boot. Check the power supply.')?>',
		powerAc: '<?=_('Mains (AC)')?>',
		powerBattery: '<?=_('ON BATTERY')?>',
		powerTest: '<?=_('test')?>',
		throttledNow: '<?=_('The CPU is currently throttled (temperature or power).')?>',
		svcConfirmStop: '<?=_('Stop SVXLink? The repeater will go off the air.')?>',
		days: '<?=_('d')?>'
	};
</script>

<?php include('includes/footer.php'); ?>

<?php
// --------------------------------------------------------
// SESSION CHECK TO SEE IF USER IS LOGGED IN.
 } // close ELSE to end login check from top of page
// --------------------------------------------------------
?>
