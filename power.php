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

$customJS = 'page-power.js'; // 'file1.js, file2.js, ... '
$customCSS = 'page-power.css'; // 'file1.css, file2.css, ... '

include('includes/header.php');

$powerConfig = PowerMonitor::get_config();
$usedPins = PowerMonitor::used_pins();
$actionLabels = [
	'none' => _('Unchanged'),
	'high' => _('High'),
	'low' => _('Low'),
	'pulse' => _('Pulse high'),
	'pulse_low' => _('Pulse low'),
];
?>

        <!-- page content -->
        <div class="right_col" role="main">
          <div class="">
            <div class="page-title">
              <div class="title_full">
                <h3><i class="fa fa-battery-three-quarters"></i> <?=_('Power / Emergency Operation')?></h3>
              </div>
            </div>

            <div class="clearfix"></div>

            <div class="row">
              <div class="col-md-12 col-xs-12">
                <div class="x_panel">
                  <div class="x_title"><h4><?=_('Status')?></h4></div>
                  <div class="x_content">
                    <div id="powerStatus" class="power-status"><i class="fa fa-spinner fa-spin"></i></div>
                    <div class="power-test">
                      <strong><?=_('Test without pulling the plug')?>:</strong>
                      <button type="button" class="btn btn-warning btn-sm power-test-btn" data-mode="battery"><i class="fa fa-battery-quarter"></i> <?=_('Simulate battery')?></button>
                      <button type="button" class="btn btn-success btn-sm power-test-btn" data-mode="ac"><i class="fa fa-plug"></i> <?=_('Simulate AC')?></button>
                      <button type="button" class="btn btn-default btn-sm power-test-btn" data-mode="off"><i class="fa fa-times"></i> <?=_('End test')?></button>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <form id="powerForm" class="form-horizontal">
            <div class="row">
              <div class="col-md-6 col-sm-12 col-xs-12">
                <div class="x_panel">
                  <div class="x_title"><h4><i class="fa fa-sign-in"></i> <?=_('AC Fail Input')?></h4></div>
                  <div class="x_content">
                    <div class="form-group">
                      <label class="control-label col-sm-5"><?=_('Enable power monitor')?></label>
                      <div class="col-sm-7"><input type="checkbox" id="pmEnabled" class="power-check" <?= $powerConfig['enabled'] ? 'checked' : '' ?>></div>
                    </div>
                    <div class="form-group">
                      <label class="control-label col-sm-5" for="pmInputPin"><?=_('Input GPIO')?></label>
                      <div class="col-sm-7"><input type="number" min="0" max="27" id="pmInputPin" class="form-control" value="<?= htmlspecialchars((string)$powerConfig['input_pin']) ?>" placeholder="e.g. 22"></div>
                    </div>
                    <div class="form-group">
                      <label class="control-label col-sm-5" for="pmBatteryLevel"><?=_('On battery when input is')?></label>
                      <div class="col-sm-7">
                        <select id="pmBatteryLevel" class="form-control">
                          <option value="low" <?= $powerConfig['battery_level'] === 'low' ? 'selected' : '' ?>><?=_('Low (contact to GND)')?></option>
                          <option value="high" <?= $powerConfig['battery_level'] === 'high' ? 'selected' : '' ?>><?=_('High (3.3 V)')?></option>
                        </select>
                      </div>
                    </div>
                    <div class="form-group">
                      <label class="control-label col-sm-5" for="pmBias"><?=_('Internal resistor')?></label>
                      <div class="col-sm-7">
                        <select id="pmBias" class="form-control">
                          <option value="pullup" <?= $powerConfig['input_bias'] === 'pullup' ? 'selected' : '' ?>><?=_('Pull-up')?></option>
                          <option value="pulldown" <?= $powerConfig['input_bias'] === 'pulldown' ? 'selected' : '' ?>><?=_('Pull-down')?></option>
                          <option value="none" <?= $powerConfig['input_bias'] === 'none' ? 'selected' : '' ?>><?=_('None (external)')?></option>
                        </select>
                      </div>
                    </div>
                    <div class="form-group">
                      <label class="control-label col-sm-5" for="pmDebounce"><?=_('Delay (seconds)')?></label>
                      <div class="col-sm-7">
                        <input type="number" min="0" max="600" step="0.5" id="pmDebounce" class="form-control" value="<?= htmlspecialchars((string)$powerConfig['debounce']) ?>">
                        <span class="help-block"><?=_('The input must stay in the new state this long before ORP switches. Avoids switching on short mains dips.')?></span>
                      </div>
                    </div>
                    <p class="text-muted"><?=_('Use an optocoupler or a relay contact between the power supply alarm output and the Pi. GPIO inputs take 3.3 V maximum.')?></p>
                  </div>
                </div>
              </div>

              <div class="col-md-6 col-sm-12 col-xs-12">
                <div class="x_panel">
                  <div class="x_title"><h4><i class="fa fa-bell"></i> <?=_('Notification (Node-RED etc.)')?></h4></div>
                  <div class="x_content">
                    <div class="form-group">
                      <label class="control-label col-sm-4" for="pmWebhook"><?=_('Webhook URL')?></label>
                      <div class="col-sm-8">
                        <input type="url" id="pmWebhook" class="form-control" value="<?= htmlspecialchars($powerConfig['webhook']) ?>" placeholder="http://127.0.0.1:1880/orp-power">
                        <span class="help-block"><?=_('Each change is sent as HTTP POST with JSON. In Node-RED use an "http in" node (method POST) and an "http response" node.')?>
                        <code class="power-json">{"event":"power","state":"battery","since":1733300000,"test":false,"host":"openrepeater"}</code></span>
                      </div>
                    </div>
                    <div class="form-group">
                      <label class="control-label col-sm-4"><?=_('Also at start')?></label>
                      <div class="col-sm-8"><label><input type="checkbox" id="pmNotifyStart" <?= $powerConfig['notify_on_start'] ? 'checked' : '' ?>> <?=_('Send the state when the monitor starts (always sent when starting on battery)')?></label></div>
                    </div>
                    <p class="text-muted"><?=_('Other ways to use the state:')?></p>
                    <ul class="text-muted">
                      <li><?=_('File')?> <code>/run/orp-powermon/state.json</code></li>
                      <li><?=_('Scripts in')?> <code>/etc/openrepeater/power-hook.d/</code> <?=_('(executable, get "battery" or "ac" as argument, run as user svxlink)')?></li>
                    </ul>
                  </div>
                </div>
              </div>
            </div>

            <div class="row">
              <div class="col-md-12 col-xs-12">
                <div class="x_panel">
                  <div class="x_title"><h4><i class="fa fa-sign-out"></i> <?=_('Outputs')?></h4></div>
                  <div class="x_content">
                    <p class="text-muted"><?=_('Set GPIO outputs when the power state changes, e.g. switch the radio to a low power channel on battery. A pulse switches the output for the pulse time and back. On start, the outputs are set for the current state.')?></p>
                    <table class="table table-condensed power-outputs">
                      <thead><tr><th><?=_('Label')?></th><th><?=_('GPIO')?></th><th><?=_('On battery')?></th><th><?=_('On AC')?></th></tr></thead>
                      <tbody>
                      <?php for ($i = 0; $i < PowerMonitor::MAX_OUTPUTS; $i++): $o = $powerConfig['outputs'][$i] ?? ['label' => '', 'pin' => '', 'battery' => 'none', 'ac' => 'none']; ?>
                        <tr class="power-output">
                          <td><input type="text" maxlength="40" class="form-control input-sm po-label" value="<?= htmlspecialchars($o['label']) ?>" placeholder="<?= $i == 0 ? _('e.g. GM950 TX channel 2 (5 W)') : '' ?>"></td>
                          <td><input type="number" min="0" max="27" class="form-control input-sm po-pin" value="<?= htmlspecialchars((string)$o['pin']) ?>"></td>
                          <?php foreach (['battery', 'ac'] as $state): ?>
                          <td><select class="form-control input-sm po-<?= $state ?>">
                            <?php foreach ($actionLabels as $k => $l): ?>
                            <option value="<?= $k ?>" <?= $o[$state] === $k ? 'selected' : '' ?>><?= $l ?></option>
                            <?php endforeach; ?>
                          </select></td>
                          <?php endforeach; ?>
                        </tr>
                      <?php endfor; ?>
                      </tbody>
                    </table>
                    <div class="form-inline">
                      <label for="pmPulse"><?=_('Pulse time (ms)')?></label>
                      <input type="number" min="50" max="10000" step="50" id="pmPulse" class="form-control input-sm" value="<?= (int)$powerConfig['pulse_ms'] ?>">
                    </div>
                    <?php if ($usedPins): ?>
                    <p class="text-muted power-used"><?=_('GPIOs used elsewhere')?>:
                      <?php foreach ($usedPins as $pin => $desc): ?><span class="label label-default"><?= (int)$pin ?>: <?= htmlspecialchars($desc) ?></span> <?php endforeach; ?>
                    </p>
                    <?php endif; ?>
                    <div id="powerErrors"></div>
                    <button type="submit" id="powerSave" class="btn btn-primary"><i class="fa fa-save"></i> <?=_('Save & Apply')?></button>
                  </div>
                </div>
              </div>
            </div>
            </form>

          </div>
        </div>
        <!-- /page content -->

<script>
	var powerText = {
		ac: '<?=_('Mains (AC)')?>',
		battery: '<?=_('On battery')?>',
		since: '<?=_('since')?>',
		test: '<?=_('TEST MODE')?>',
		disabled: '<?=_('Power monitor is not enabled.')?>',
		notRunning: '<?=_('Power monitor service is not running.')?>',
		saved: '<?=_('Saved')?>',
		savedText: '<?=_('The power monitor was restarted with the new settings.')?>',
		error: '<?=_('Error')?>'
	};
</script>

<?php include('includes/footer.php'); ?>

<?php
// --------------------------------------------------------
// SESSION CHECK TO SEE IF USER IS LOGGED IN.
 } // close ELSE to end login check from top of page
// --------------------------------------------------------
?>
