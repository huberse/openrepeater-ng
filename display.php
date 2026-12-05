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

$customJS = 'page-display.js'; // 'file1.js, file2.js, ... '
$customCSS = 'page-display.css'; // 'file1.css, file2.css, ... '

include('includes/header.php');

$nx = NextionDisplay::get_config();
$ports = NextionDisplay::port_options();
if (!isset($ports[$nx['port']])) { $ports[$nx['port']] = $nx['port']; }
$fieldLabels = [
	'rx' => [_('RX lamp (squelch open)'), '1 / 0'],
	'tx' => [_('TX lamp (transmitter on)'), '1 / 0'],
	'status' => [_('Status text'), _('started/stopped, battery, shutdown')],
	'connection' => [_('Last connection'), _('EchoLink connect/disconnect, reflector talker')],
	'cpu' => [_('CPU load'), '0-100 %'],
	'ip' => [_('IP address'), _('every minute and on refresh')],
	'temp' => [_('CPU temperature'), '°C'],
	'power' => [_('Power state'), _('AC / ON BATTERY')],
	'time' => [_('Time'), 'HH:MM'],
];
$actionLabels = [
	'refresh' => _('Refresh display (IP, all values)'),
	'shutdown' => _('Shut down the Pi'),
	'reboot' => _('Reboot the Pi'),
	'svxlink_restart' => _('Restart SVXLink'),
	'svxlink_stop' => _('Stop SVXLink'),
	'svxlink_start' => _('Start SVXLink'),
];
?>

        <!-- page content -->
        <div class="right_col" role="main">
          <div class="">
            <div class="page-title">
              <div class="title_full">
                <h3><i class="fa fa-desktop"></i> <?=_('Nextion Display')?></h3>
              </div>
            </div>

            <div class="clearfix"></div>

            <div class="row">
              <div class="col-md-12 col-xs-12">
                <div class="x_panel">
                  <div class="x_content">
                    <div id="nxStatus"><i class="fa fa-spinner fa-spin"></i></div>
                  </div>
                </div>
              </div>
            </div>

            <form id="nxForm" class="form-horizontal">
            <div class="row">
              <div class="col-md-6 col-sm-12 col-xs-12">
                <div class="x_panel">
                  <div class="x_title"><h4><i class="fa fa-plug"></i> <?=_('Connection')?></h4></div>
                  <div class="x_content">
                    <div class="form-group">
                      <label class="control-label col-sm-4"><?=_('Enable display')?></label>
                      <div class="col-sm-8"><input type="checkbox" id="nxEnabled" <?= $nx['enabled'] ? 'checked' : '' ?>></div>
                    </div>
                    <div class="form-group">
                      <label class="control-label col-sm-4" for="nxPort"><?=_('Serial port')?></label>
                      <div class="col-sm-8">
                        <select id="nxPort" class="form-control">
                          <?php foreach ($ports as $p => $label): ?>
                          <option value="<?= htmlspecialchars($p) ?>" <?= $p === $nx['port'] ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                          <?php endforeach; ?>
                        </select>
                        <span class="help-block"><?=_('The GPIO UART is set up automatically when you save (Bluetooth and the serial console are switched off). This needs one reboot.')?></span>
                      </div>
                    </div>
                    <div class="form-group">
                      <label class="control-label col-sm-4" for="nxBaud"><?=_('Baud rate')?></label>
                      <div class="col-sm-8">
                        <select id="nxBaud" class="form-control">
                          <?php foreach (NextionDisplay::BAUDS as $b): ?>
                          <option value="<?= $b ?>" <?= $b == $nx['baud'] ? 'selected' : '' ?>><?= $b ?></option>
                          <?php endforeach; ?>
                        </select>
                      </div>
                    </div>
                    <div class="form-group">
                      <label class="control-label col-sm-4" for="nxRadioPort"><?=_('Port for RX/TX lamps')?></label>
                      <div class="col-sm-8"><input type="number" min="1" max="16" id="nxRadioPort" class="form-control" value="<?= (int)$nx['radio_port'] ?>"></div>
                    </div>
                    <div class="form-group">
                      <label class="control-label col-sm-4" for="nxPageReady"><?=_('Page when ready')?></label>
                      <div class="col-sm-8">
                        <input type="text" id="nxPageReady" class="form-control" value="<?= htmlspecialchars($nx['page_ready']) ?>">
                        <span class="help-block"><?=_('Shown as soon as SVXLink runs (instead of a fixed boot timer in the HMI). Empty: no page switch.')?></span>
                      </div>
                    </div>
                    <div class="form-group">
                      <label class="control-label col-sm-4" for="nxPageShutdown"><?=_('Page at power off')?></label>
                      <div class="col-sm-8">
                        <input type="text" id="nxPageShutdown" class="form-control" value="<?= htmlspecialchars($nx['page_shutdown']) ?>">
                        <span class="help-block"><?=_('Shown at the end of a system shutdown, when it is safe to remove power.')?></span>
                      </div>
                    </div>
                  </div>
                </div>
              </div>

              <div class="col-md-6 col-sm-12 col-xs-12">
                <div class="x_panel">
                  <div class="x_title"><h4><i class="fa fa-hand-pointer-o"></i> <?=_('Touch Buttons')?></h4></div>
                  <div class="x_content">
                    <p class="text-muted"><?=_('In the Nextion editor, send a code in the touch event of the button, e.g.')?> <code>prints 99,2</code> <?=_('or')?> <code>printh 63</code>.</p>
                    <table class="table table-condensed nx-buttons">
                      <thead><tr><th><?=_('Code')?></th><th><?=_('Action')?></th></tr></thead>
                      <tbody>
                      <?php for ($i = 0; $i < NextionDisplay::MAX_BUTTONS; $i++): $b = $nx['buttons'][$i] ?? ['code' => '', 'action' => 'refresh']; ?>
                        <tr class="nx-button">
                          <td><input type="number" min="0" max="255" class="form-control input-sm nb-code" value="<?= htmlspecialchars((string)$b['code']) ?>"></td>
                          <td><select class="form-control input-sm nb-action">
                            <?php foreach ($actionLabels as $k => $l): ?>
                            <option value="<?= $k ?>" <?= $b['action'] === $k ? 'selected' : '' ?>><?= $l ?></option>
                            <?php endforeach; ?>
                          </select></td>
                        </tr>
                      <?php endfor; ?>
                      </tbody>
                    </table>
                  </div>
                </div>
              </div>
            </div>

            <div class="row">
              <div class="col-md-12 col-xs-12">
                <div class="x_panel">
                  <div class="x_title"><h4><i class="fa fa-list"></i> <?=_('Display Objects')?></h4></div>
                  <div class="x_content">
                    <p class="text-muted"><?=_('Object and attribute in your HMI that shows each value. Empty: not sent. For objects on another page than the current one, set them to "global" in the editor and write Page.object.txt.')?></p>
                    <table class="table table-condensed nx-objects">
                      <thead><tr><th><?=_('Value')?></th><th><?=_('Object')?></th><th><?=_('Content')?></th></tr></thead>
                      <tbody>
                      <?php foreach ($fieldLabels as $field => $l): ?>
                        <tr>
                          <td><?= $l[0] ?></td>
                          <td><input type="text" class="form-control input-sm nx-object" data-field="<?= $field ?>" value="<?= htmlspecialchars($nx['objects'][$field] ?? '') ?>" placeholder="<?= in_array($field, ['rx','tx','cpu','temp']) ? 'j0.val' : 't0.txt' ?>"></td>
                          <td class="text-muted"><?= $l[1] ?></td>
                        </tr>
                      <?php endforeach; ?>
                      </tbody>
                    </table>
                    <h5><?=_('Status texts')?></h5>
                    <table class="table table-condensed nx-objects">
                      <tbody>
                      <?php foreach (['started' => _('SVXLink started'), 'stopped' => _('SVXLink stopped'), 'battery' => _('On battery'), 'mains' => _('Mains power back'), 'shutdown' => _('Shutting down'), 'reboot' => _('Rebooting')] as $k => $l): ?>
                        <tr><td><?= $l ?></td><td><input type="text" maxlength="60" class="form-control input-sm nx-text" data-key="<?= $k ?>" value="<?= htmlspecialchars($nx['texts'][$k]) ?>"></td></tr>
                      <?php endforeach; ?>
                      </tbody>
                    </table>
                    <div id="nxErrors"></div>
                    <button type="submit" id="nxSave" class="btn btn-primary"><i class="fa fa-save"></i> <?=_('Save & Apply')?></button>
                    <button type="button" id="nxReboot" class="btn btn-warning" style="display:none;"><i class="fa fa-power-off"></i> <?=_('Reboot now')?></button>
                    <button type="button" id="nxUartOff" class="btn btn-default pull-right" style="display:none;"><?=_('Release GPIO UART (Bluetooth on)')?></button>
                  </div>
                </div>
              </div>
            </div>
            </form>

          </div>
        </div>
        <!-- /page content -->

<script>
	var nxText = {
		running: '<?=_('Display service is running.')?>',
		stopped: '<?=_('Display service is not running.')?>',
		disabled: '<?=_('Display is not enabled.')?>',
		uartReboot: '<?=_('The GPIO UART was set up. Reboot to activate it.')?>',
		uartActive: '<?=_('GPIO UART active.')?>',
		saved: '<?=_('Saved')?>',
		savedText: '<?=_('The display service was restarted.')?>',
		error: '<?=_('Error')?>',
		rebootConfirm: '<?=_('Reboot the repeater now? It is offline for about a minute.')?>',
		rebooting: '<?=_('Rebooting...')?>',
		uartOffConfirm: '<?=_('Switch the GPIO UART back to Bluetooth? The display on GPIO 14/15 stops working after the next reboot.')?>'
	};
</script>

<?php include('includes/footer.php'); ?>

<?php
// --------------------------------------------------------
// SESSION CHECK TO SEE IF USER IS LOGGED IN.
 } // close ELSE to end login check from top of page
// --------------------------------------------------------
?>
