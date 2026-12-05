<?php
// --------------------------------------------------------
// SESSION CHECK TO SEE IF USER IS LOGGED IN.
session_start();
if ((!isset($_SESSION['username'])) || (!isset($_SESSION['userID']))){
	header('location: ../index.php');
	exit;
}
// --------------------------------------------------------

$customJS = 'page-wizard.js';
$customCSS = 'page-wizard.css';

include('../includes/header.php');

$currentCall = $settings['callSign'] ?? '';
$boardState = AudioBoards::state();
$currentBoard = ($boardState['board'] === 'usvxcard') ? 'usvxcard' : 'none';
?>
        <!-- page content -->
        <div class="right_col" role="main">
          <div class="">
            <div class="page-title">
              <div class="title_full">
                <h3><i class="fa fa-magic"></i> <?=_('First Setup')?></h3>
              </div>
            </div>

            <div class="clearfix"></div>

            <div class="row">
              <div class="col-md-8 col-sm-12 col-xs-12">
                <div class="x_panel">
                  <div class="x_content">
                    <p><?=_('Welcome to OpenRepeater. These few settings get the controller on the air. Everything else (identification, courtesy tones, modules, levels) can be set afterwards in the menu.')?></p>

                    <form id="setupForm" class="form-horizontal" autocomplete="off">
                      <h4><span class="setup-step">1</span> <?=_('Callsign')?></h4>
                      <div class="form-group">
                        <label class="control-label col-sm-4" for="setupCall"><?=_('Repeater callsign')?></label>
                        <div class="col-sm-5">
                          <input id="setupCall" type="text" class="form-control setup-call" maxlength="12" value="<?= htmlspecialchars($currentCall) ?>" placeholder="HB9XYZ" required>
                        </div>
                      </div>

                      <h4><span class="setup-step">2</span> <?=_('Web login password')?></h4>
                      <p class="text-muted"><?=_('Replaces the default password of the user')?> <strong><?= htmlspecialchars($_SESSION['username']) ?></strong>.</p>
                      <div class="form-group">
                        <label class="control-label col-sm-4" for="setupPw1"><?=_('New password')?></label>
                        <div class="col-sm-5"><input id="setupPw1" type="password" class="form-control" minlength="8" autocomplete="new-password" required></div>
                      </div>
                      <div class="form-group">
                        <label class="control-label col-sm-4" for="setupPw2"><?=_('Repeat password')?></label>
                        <div class="col-sm-5"><input id="setupPw2" type="password" class="form-control" minlength="8" autocomplete="new-password" required></div>
                      </div>

                      <h4><span class="setup-step">3</span> <?=_('Radio interface')?></h4>
                      <div class="form-group">
                        <div class="col-sm-offset-1 col-sm-11">
                          <div class="radio"><label><input type="radio" name="setupBoard" value="none" <?= $currentBoard === 'none' ? 'checked' : '' ?>>
                            <strong><?=_('USB sound card')?></strong> <span class="text-muted">(CM108 style: <?=_('audio')?> plughw:1, PTT HID GPIO3, COS HID VOL_DN)</span></label></div>
                          <div class="radio"><label><input type="radio" name="setupBoard" value="usvxcard" <?= $currentBoard === 'usvxcard' ? 'checked' : '' ?>>
                            <strong>F5SWB/F8ASB µSvxCard</strong> <span class="text-muted">(WM8960, PTT GPIO 17, <?=_('squelch')?> GPIO 23, <?=_('needs one reboot')?>)</span></label></div>
                        </div>
                      </div>
                      <div class="form-group setup-sql">
                        <label class="control-label col-sm-4" for="setupSql"><?=_('Squelch input active')?></label>
                        <div class="col-sm-5">
                          <select id="setupSql" class="form-control">
                            <option value="high"><?=_('High (3.3 V = squelch open)')?></option>
                            <option value="low"><?=_('Low (0 V = squelch open)')?></option>
                          </select>
                        </div>
                      </div>
                      <p class="text-muted"><?=_('Other interfaces and further ports can be set up under Interface after this setup.')?></p>

                      <h4><span class="setup-step">4</span> <?=_('Operating responsibly')?></h4>
                      <div class="setup-terms"><?php include('includes/agreement.php'); ?></div>
                      <div class="checkbox"><label><input type="checkbox" id="setupAgree" required> <?=_('I have read this and I am responsible for the operation of this repeater.')?></label></div>

                      <div id="setupErrors"></div>
                      <button id="setupSave" type="submit" class="btn btn-success btn-lg"><i class="fa fa-check"></i> <?=_('Save and start the repeater')?></button>
                    </form>
                    <div id="setupDone" style="display:none;"></div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
        <!-- /page content -->

<script>
	var setupText = {
		working: '<?=_('Saving and building the configuration...')?>',
		doneTitle: '<?=_('Setup complete')?>',
		doneRunning: '<?=_('The configuration was built and SVXLink is running.')?>',
		doneNotRunning: '<?=_('The configuration was built, but SVXLink is not running yet. Check the log on the dashboard.')?>',
		rebootNeeded: '<?=_('The µSvxCard was enabled. Reboot once to activate it, then set the levels under Audio Levels.')?>',
		reboot: '<?=_('Reboot now')?>',
		rebooting: '<?=_('Rebooting... reload this page in about a minute.')?>',
		dashboard: '<?=_('Go to the dashboard')?>',
		pwMismatch: '<?=_('The passwords do not match.')?>',
		error: '<?=_('Error')?>'
	};
</script>

<?php include('../includes/footer.php'); ?>
