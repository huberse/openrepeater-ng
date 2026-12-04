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

$customJS = 'page-custom-config.js'; // 'file1.js, file2.js, ... '
$customCSS = 'page-custom-config.css'; // 'file1.css, file2.css, ... '

include('includes/header.php');

// Section names of the current configuration, as a reference for the user
$logicSections = [];
foreach ((array)$Database->get_ports() as $port) {
	if (empty($port['portEnabled'])) { continue; }
	$n = $port['portNum'];
	$logic = (($port['portDuplex'] ?? 'full') === 'half') ? 'ORP_HalfDuplexLogic_Port' : 'ORP_FullDuplexLogic_Port';
	$logicSections[] = $logic . $n;
	$logicSections[] = 'RX_Port' . $n;
	$logicSections[] = 'TX_Port' . $n;
}
?>

        <!-- page content -->
        <div class="right_col" role="main">
          <div class="">
            <div class="page-title">
              <div class="title_full">
                <h3><i class="fa fa-file-code-o"></i> <?=_('Custom SVXLink Config')?></h3>
              </div>
            </div>

            <div class="clearfix"></div>

            <div class="row">
              <div class="col-md-8 col-sm-12 col-xs-12">
                <div class="x_panel">
                  <div class="x_title">
                    <h4 class="navbar-left"><code id="uoPath">useroptions.conf</code></h4>
                    <div class="navbar-right">
                      <button id="uoReload" class="btn btn-default btn-sm" type="button"><i class="fa fa-undo"></i> <?=_('Revert')?></button>
                      <button id="uoSave" class="btn btn-primary btn-sm" type="button"><i class="fa fa-save"></i> <?=_('Save')?></button>
                      <button id="uoSaveRebuild" class="btn btn-success btn-sm" type="button"><i class="fa fa-refresh"></i> <?=_('Save & Rebuild')?></button>
                    </div>
                    <div class="clearfix"></div>
                  </div>
                  <div class="x_content">
                    <div id="uoErrors"></div>
                    <textarea id="uoEditor" class="form-control uo-editor" spellcheck="false" autocomplete="off" wrap="off" disabled></textarea>
                    <p id="uoState" class="text-muted uo-state"></p>
                  </div>
                </div>
              </div>

              <div class="col-md-4 col-sm-12 col-xs-12">
                <div class="x_panel">
                  <div class="x_title"><h4><?=_('How it works')?></h4></div>
                  <div class="x_content uo-help">
                    <p><?=_('Settings written here are merged into the SVXLink configuration every time it is rebuilt. Changes made elsewhere in the web UI never remove them, and these values win over the generated ones.')?></p>
<pre>[SECTION]
KEY=VALUE     <?=_('set or replace')?>

KEY+=VALUE    <?=_('append to a list')?>

KEY=          <?=_('remove a generated key')?>

# ; <?=_('comment')?></pre>
                    <p><?=_('Sections that the UI does not generate are added to svxlink.conf. Module sections (e.g. [ModuleEchoLink]) also go into the module file.')?></p>
                    <p><strong><?=_('Sections of this repeater')?>:</strong></p>
                    <ul class="uo-sections">
                      <li><code>GLOBAL</code></li>
                      <?php foreach ($logicSections as $sec): ?>
                      <li><code><?= htmlspecialchars($sec) ?></code></li>
                      <?php endforeach; ?>
                    </ul>
                    <p class="text-muted"><?=_('The generated files can be viewed under Log & Files. A wrong setting can stop SVXLink from starting: check the log on the Dashboard after a rebuild.')?></p>
                  </div>
                </div>
              </div>
            </div>

          </div>
        </div>
        <!-- /page content -->

<script>
	var uoText = {
		saved: '<?=_('Custom config saved')?>',
		savedText: '<?=_('Rebuild the configuration to apply it.')?>',
		error: '<?=_('Error')?>',
		invalid: '<?=_('Not saved, please fix these lines:')?>',
		line: '<?=_('Line')?>',
		unsaved: '<?=_('Unsaved changes')?>',
		upToDate: '<?=_('Saved')?>',
		leave: '<?=_('You have unsaved changes.')?>'
	};
</script>

<?php include('includes/footer.php'); ?>

<?php
// --------------------------------------------------------
// SESSION CHECK TO SEE IF USER IS LOGGED IN.
 } // close ELSE to end login check from top of page
// --------------------------------------------------------
?>
