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

$customJS = 'page-rssi.js'; // 'file1.js, file2.js, ... '
$customCSS = 'page-rssi.css'; // 'file1.css, file2.css, ... '

include('includes/header.php');

$rssiConfig = RssiMeter::get_config();
$e = function($v) { return htmlspecialchars((string)$v); };
$sel = function($a, $b) { return ((string)$a === (string)$b) ? ' selected' : ''; };
?>

        <!-- page content -->
        <div class="right_col" role="main">
          <div class="">
            <div class="page-title">
              <div class="title_full">
                <h3><i class="fa fa-signal"></i> <?=_('Signal Report (RSSI)')?></h3>
              </div>
            </div>

            <div class="clearfix"></div>

            <div class="row">
              <div class="col-md-12 col-xs-12">
                <div class="x_panel">
                  <div class="x_title"><h4><?=_('Live Value')?></h4></div>
                  <div class="x_content">
                    <div id="rssiLive" class="rssi-live"><i class="fa fa-spinner fa-spin"></i></div>
                  </div>
                </div>
              </div>
            </div>

            <form id="rssiForm" class="form-horizontal">
            <div class="row">
              <div class="col-md-6 col-sm-12 col-xs-12">
                <div class="x_panel">
                  <div class="x_title"><h4><i class="fa fa-microchip"></i> <?=_('RSSI Input (ADC)')?></h4></div>
                  <div class="x_content">
                    <div class="form-group">
                      <label class="control-label col-sm-5"><?=_('Enable RSSI meter')?></label>
                      <div class="col-sm-7"><input type="checkbox" id="rsEnabled" <?= $rssiConfig['enabled'] ? 'checked' : '' ?>></div>
                    </div>
                    <div class="form-group">
                      <label class="control-label col-sm-5" for="rsSource"><?=_('ADC')?></label>
                      <div class="col-sm-7">
                        <select id="rsSource" class="form-control">
                          <option value="ads1115"<?= $sel($rssiConfig['source'], 'ads1115') ?>>ADS1115 (I2C, 16 bit)</option>
                          <option value="ads1015"<?= $sel($rssiConfig['source'], 'ads1015') ?>>ADS1015 (I2C, 12 bit)</option>
                          <option value="file"<?= $sel($rssiConfig['source'], 'file') ?>><?=_('File (IIO kernel driver, e.g. MCP3008)')?></option>
                        </select>
                      </div>
                    </div>
                    <div class="rs-i2c">
                      <div class="form-group">
                        <label class="control-label col-sm-5" for="rsAddress"><?=_('I2C bus / address')?></label>
                        <div class="col-sm-7 form-inline">
                          <input type="number" min="0" max="20" id="rsBus" class="form-control rs-small" value="<?= (int)$rssiConfig['i2c_bus'] ?>">
                          <select id="rsAddress" class="form-control">
                            <?php foreach (['0x48' => 'ADDR→GND', '0x49' => 'ADDR→VDD', '0x4a' => 'ADDR→SDA', '0x4b' => 'ADDR→SCL'] as $a => $l): ?>
                            <option value="<?= $a ?>"<?= $sel(strtolower($rssiConfig['i2c_address']), $a) ?>><?= $a ?> (<?= $l ?>)</option>
                            <?php endforeach; ?>
                          </select>
                        </div>
                      </div>
                      <div class="form-group">
                        <label class="control-label col-sm-5" for="rsChannel"><?=_('Input')?></label>
                        <div class="col-sm-7">
                          <select id="rsChannel" class="form-control">
                            <?php for ($c = 0; $c < 4; $c++): ?><option value="<?= $c ?>"<?= $sel($rssiConfig['channel'], $c) ?>>AIN<?= $c ?></option><?php endfor; ?>
                          </select>
                        </div>
                      </div>
                      <div class="form-group">
                        <label class="control-label col-sm-5" for="rsRange"><?=_('Measuring range')?></label>
                        <div class="col-sm-7">
                          <select id="rsRange" class="form-control">
                            <?php foreach (RssiMeter::RANGES as $r): ?><option value="<?= $r ?>"<?= $sel(number_format((float)$rssiConfig['range'], 3), $r) ?>>± <?= $r ?> V</option><?php endforeach; ?>
                          </select>
                          <span class="help-block"><?=_('The input voltage must stay between GND and the supply voltage of the ADC (3.3 V on the Pi). Use a voltage divider if the RSSI output goes higher.')?></span>
                        </div>
                      </div>
                    </div>
                    <div class="form-group rs-file">
                      <label class="control-label col-sm-5" for="rsFile"><?=_('File')?></label>
                      <div class="col-sm-7"><input type="text" id="rsFile" class="form-control" value="<?= $e($rssiConfig['file']) ?>" placeholder="/sys/bus/iio/devices/iio:device0/in_voltage0_raw"></div>
                    </div>
                    <div class="form-group">
                      <label class="control-label col-sm-5" for="rsAverage"><?=_('Averaging (ms)')?></label>
                      <div class="col-sm-7">
                        <input type="number" min="0" max="5000" step="50" id="rsAverage" class="form-control" value="<?= (int)$rssiConfig['average_ms'] ?>">
                        <span class="help-block"><?=_('Mean over this time. The ADC is read 10 times per second.')?></span>
                      </div>
                    </div>
                  </div>
                </div>

                <div class="x_panel">
                  <div class="x_title"><h4><i class="fa fa-tty"></i> <?=_('DTMF Signal Report')?></h4></div>
                  <div class="x_content">
                    <p class="text-muted"><?=_('The RSSI is measured for every DTMF digit, while the user is still transmitting, and stored. When the command is complete (after the squelch has closed), the repeater announces the median of these measurements.')?></p>
                    <div class="form-group">
                      <label class="control-label col-sm-5"><?=_('Enable signal report')?></label>
                      <div class="col-sm-7"><input type="checkbox" id="rsReport" <?= $rssiConfig['report_enabled'] ? 'checked' : '' ?>></div>
                    </div>
                    <div class="form-group">
                      <label class="control-label col-sm-5" for="rsCommand"><?=_('DTMF command')?></label>
                      <div class="col-sm-7">
                        <input type="text" maxlength="6" id="rsCommand" class="form-control rs-small" value="<?= $e($rssiConfig['report_command']) ?>">
                        <span class="help-block"><?=_('Send it followed by #, e.g.')?> <code id="rsCommandExample"><?= $e($rssiConfig['report_command']) ?>#</code>. <?=_('With a module active, prefix it with *.')?></span>
                      </div>
                    </div>
                    <div class="form-group">
                      <label class="control-label col-sm-5" for="rsMode"><?=_('Announcement')?></label>
                      <div class="col-sm-7">
                        <select id="rsMode" class="form-control">
                          <option value="dbm"<?= $sel($rssiConfig['report_mode'], 'dbm') ?>><?=_('dBm ("minus 87 dBm")')?></option>
                          <option value="sunit"<?= $sel($rssiConfig['report_mode'], 'sunit') ?>><?=_('S units ("S 7", "S 9 and 20 dB")')?></option>
                          <option value="both"<?= $sel($rssiConfig['report_mode'], 'both') ?>><?=_('S units and dBm')?></option>
                        </select>
                        <span class="help-block"><?=_('Without a calibration table the raw value is announced.')?></span>
                      </div>
                    </div>
                    <div class="form-group">
                      <label class="control-label col-sm-5" for="rsS9"><?=_('S9 = dBm / dB per S unit')?></label>
                      <div class="col-sm-7 form-inline">
                        <input type="number" min="-150" max="0" step="1" id="rsS9" class="form-control rs-small" value="<?= $e($rssiConfig['s9_dbm']) ?>">
                        <input type="number" min="1" max="20" step="0.5" id="rsDbPerS" class="form-control rs-small" value="<?= $e($rssiConfig['db_per_s']) ?>">
                        <span class="help-block"><?=_('IARU: S9 = -93 dBm above 30 MHz (-73 dBm below), 6 dB per S unit.')?></span>
                      </div>
                    </div>
                  </div>
                </div>
              </div>

              <div class="col-md-6 col-sm-12 col-xs-12">
                <div class="x_panel">
                  <div class="x_title"><h4><i class="fa fa-table"></i> <?=_('Calibration (raw value → dBm)')?></h4></div>
                  <div class="x_content">
                    <p class="text-muted"><?=_('Feed a known signal into the receiver (signal generator, attenuator), wait until the live value is stable and press "Add current value". Then enter the generator level in dBm. Between the points the value is interpolated linearly, outside of them the first or last point is used. At least 2 points are needed; more points along the curve make it more accurate.')?></p>
                    <table class="table table-condensed rssi-cal">
                      <thead><tr><th><?=_('Raw value')?></th><th><?=_('dBm')?></th><th></th></tr></thead>
                      <tbody id="rsCalBody"></tbody>
                    </table>
                    <button type="button" id="rsCalCapture" class="btn btn-info btn-sm"><i class="fa fa-crosshairs"></i> <?=_('Add current value')?></button>
                    <button type="button" id="rsCalAdd" class="btn btn-default btn-sm"><i class="fa fa-plus"></i> <?=_('Add row')?></button>
                    <button type="button" id="rsCalSort" class="btn btn-default btn-sm"><i class="fa fa-sort-numeric-asc"></i> <?=_('Sort')?></button>
                  </div>
                </div>

                <div class="x_panel">
                  <div class="x_title"><h4><i class="fa fa-history"></i> <?=_('Last Signal Reports')?></h4></div>
                  <div class="x_content">
                    <table class="table table-condensed table-striped rssi-reports">
                      <thead><tr><th><?=_('Time')?></th><th><?=_('Raw value')?></th><th><?=_('dBm')?></th><th><?=_('Samples')?></th></tr></thead>
                      <tbody id="rsReports"></tbody>
                    </table>
                    <p class="text-muted"><?=_('Stored in')?> <code><?= $e(RssiMeter::reports_path()) ?></code></p>
                  </div>
                </div>
              </div>
            </div>

            <div class="row">
              <div class="col-md-12 col-xs-12">
                <div id="rssiErrors"></div>
                <button type="submit" id="rssiSave" class="btn btn-primary"><i class="fa fa-save"></i> <?=_('Save & Apply')?></button>
              </div>
            </div>
            </form>

          </div>
        </div>
        <!-- /page content -->

<script>
	var rssiCalibration = <?= json_encode(array_values($rssiConfig['calibration'])) ?>;
	var rssiText = {
		raw: '<?=_('Raw')?>',
		volts: '<?=_('Voltage')?>',
		notCalibrated: '<?=_('not calibrated')?>',
		disabled: '<?=_('RSSI meter is not enabled.')?>',
		notRunning: '<?=_('RSSI meter service is not running.')?>',
		adcError: '<?=_('ADC error')?>',
		noValue: '<?=_('No current value to add.')?>',
		noReports: '<?=_('No signal reports yet.')?>',
		notCal: '<?=_('n/a')?>',
		remove: '<?=_('Remove')?>',
		saved: '<?=_('Saved')?>',
		savedText: '<?=_('The RSSI meter was restarted with the new settings.')?>',
		rebuildText: '<?=_('Press "Rebuild" to apply the DTMF command to SVXLink.')?>',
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
