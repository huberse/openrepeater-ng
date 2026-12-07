<?php
#####################################################################################################
# RSSI meter / DTMF signal report
#
# The daemon install/scripts/orp_rssi (service orp-rssi) reads the RSSI output of the receiver
# through an ADC and keeps the current value in /run/orp-rssi/current. SVXLink samples that file
# for every DTMF digit (tcl_procs() below), i.e. while the user still transmits. When the report
# command arrives (only after the squelch has closed), the median of these samples is announced
# and stored in /var/lib/orp-rssi/reports.log.
#####################################################################################################

class RssiMeter {

	const SOURCES = ['ads1115', 'ads1015', 'file'];
	const RANGES = ['6.144', '4.096', '2.048', '1.024', '0.512', '0.256'];
	const MODES = ['dbm', 'sunit', 'both'];
	const MAX_POINTS = 32;

	public static function config_path() {
		return getenv('ORP_RSSI_CONFIG') ?: '/etc/openrepeater/rssi.json';
	}

	public static function state_path() {
		return (getenv('ORP_RSSI_RUN') ?: '/run/orp-rssi') . '/state.json';
	}

	public static function reports_path() {
		return (getenv('ORP_RSSI_STATE') ?: '/var/lib/orp-rssi') . '/reports.log';
	}

	public static function defaults() {
		return [
			'enabled' => false,
			'source' => 'ads1115',
			'i2c_bus' => 1,
			'i2c_address' => '0x48',
			'channel' => 0,
			'range' => '4.096',
			'file' => '',
			'average_ms' => 300,
			'calibration' => [],
			'report_enabled' => false,
			'report_command' => '47',
			'report_mode' => 'dbm',
			's9_dbm' => -93,
			'db_per_s' => 6,
		];
	}

	public static function get_config() {
		$cfg = json_decode((string)@file_get_contents(self::config_path()), true);
		return array_merge(self::defaults(), is_array($cfg) ? $cfg : []);
	}

	public static function get_state() {
		$state = json_decode((string)@file_get_contents(self::state_path()), true);
		return is_array($state) ? $state : null;
	}

	// Last reports, newest first: [time, raw, dbm|null, samples, command]
	public static function get_reports($limit = 50) {
		$lines = @file(self::reports_path(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
		$out = [];
		foreach (array_reverse(array_slice((array)$lines, -$limit)) as $line) {
			$p = preg_split('/\s+/', trim($line));
			if (count($p) < 4 || !is_numeric($p[0])) { continue; }
			$out[] = [
				'time' => (int)$p[0],
				'raw' => is_numeric($p[1]) ? (float)$p[1] : null,
				'dbm' => is_numeric($p[2]) ? (float)$p[2] : null,
				'samples' => (int)$p[3],
				'command' => $p[4] ?? '',
			];
		}
		return $out;
	}

	// Validate input from the form. Returns [config, errors]
	public static function validate($in, $moduleIds = []) {
		$errors = [];
		$cfg = self::defaults();
		$cfg['enabled'] = !empty($in['enabled']);
		$cfg['source'] = in_array($in['source'] ?? '', self::SOURCES, true) ? $in['source'] : 'ads1115';
		$cfg['i2c_bus'] = max(0, min(20, (int)($in['i2c_bus'] ?? 1)));
		$addr = strtolower(trim((string)($in['i2c_address'] ?? '0x48')));
		if (!in_array($addr, ['0x48', '0x49', '0x4a', '0x4b'], true)) {
			$errors[] = _('I2C address must be 0x48, 0x49, 0x4A or 0x4B');
			$addr = '0x48';
		}
		$cfg['i2c_address'] = $addr;
		$cfg['channel'] = max(0, min(3, (int)($in['channel'] ?? 0)));
		$cfg['range'] = in_array((string)($in['range'] ?? ''), self::RANGES, true) ? (string)$in['range'] : '4.096';
		$file = trim((string)($in['file'] ?? ''));
		if ($cfg['source'] === 'file' && !preg_match('#^/(sys|run|dev/shm)/[A-Za-z0-9_./:\-]+$#', $file)) {
			$errors[] = _('File must be a path below /sys, /run or /dev/shm, e.g. /sys/bus/iio/devices/iio:device0/in_voltage0_raw');
		}
		if (strpos($file, '..') !== false) { $file = ''; }
		$cfg['file'] = $file;
		$cfg['average_ms'] = max(0, min(5000, (int)($in['average_ms'] ?? 300)));

		$seen = [];
		foreach (array_slice((array)($in['calibration'] ?? []), 0, self::MAX_POINTS) as $i => $p) {
			$raw = trim((string)($p['raw'] ?? ''));
			$dbm = trim((string)($p['dbm'] ?? ''));
			if ($raw === '' && $dbm === '') { continue; }
			if (!is_numeric($raw) || !is_numeric($dbm)) {
				$errors[] = sprintf(_('Calibration row %d: raw value and dBm must be numbers'), $i + 1);
				continue;
			}
			if ((float)$dbm > 30 || (float)$dbm < -200) {
				$errors[] = sprintf(_('Calibration row %d: dBm must be between -200 and 30'), $i + 1);
				continue;
			}
			$key = (string)(float)$raw;
			if (isset($seen[$key])) {
				$errors[] = sprintf(_('Calibration row %d: raw value %s is used twice'), $i + 1, $raw);
				continue;
			}
			$seen[$key] = true;
			$cfg['calibration'][] = ['raw' => (float)$raw, 'dbm' => round((float)$dbm, 1)];
		}
		usort($cfg['calibration'], function($a, $b) { return $a['raw'] <=> $b['raw']; });

		$cfg['report_enabled'] = !empty($in['report_enabled']);
		$cmd = trim((string)($in['report_command'] ?? ''));
		if (!preg_match('/^[0-9]{1,6}$/', $cmd)) {
			$errors[] = _('Report command: 1 to 6 digits (0-9)');
		} elseif ($cfg['report_enabled'] && in_array($cmd, array_map('strval', $moduleIds), true)) {
			$errors[] = sprintf(_('Report command %s is the ID of an enabled module'), $cmd);
		}
		$cfg['report_command'] = $cmd;
		$cfg['report_mode'] = in_array($in['report_mode'] ?? '', self::MODES, true) ? $in['report_mode'] : 'dbm';
		$cfg['s9_dbm'] = max(-150, min(0, (float)($in['s9_dbm'] ?? -93)));
		$cfg['db_per_s'] = max(1, min(20, (float)($in['db_per_s'] ?? 6)));

		return [$cfg, $errors];
	}

	public static function save($cfg) {
		return @file_put_contents(self::config_path(), json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n") !== false;
	}

	public static function helper($args) {
		$cmd = 'sudo /usr/sbin/orp_helper rssi';
		foreach ($args as $a) { $cmd .= ' ' . escapeshellarg($a); }
		return trim((string)shell_exec($cmd . ' 2>&1'));
	}

	// svxlinkID of the enabled modules (a report command must not shadow them)
	public static function module_ids() {
		$ids = [];
		$db = new Database();
		foreach ((array)$db->get_modules() as $m) {
			if (($m['moduleEnabled'] ?? '0') == '1' && is_numeric($m['svxlinkID'] ?? null)) { $ids[] = (string)(int)$m['svxlinkID']; }
		}
		return $ids;
	}

	// TCL for events.d/local/Logic.tcl (inside "namespace eval Logic"). Empty if the report is off.
	public static function tcl_procs($cfg = null) {
		$cfg = $cfg ?: self::get_config();
		if (empty($cfg['enabled']) || empty($cfg['report_enabled']) || !preg_match('/^[0-9]{1,6}$/', (string)$cfg['report_command'])) {
			return '';
		}
		$runDir = getenv('ORP_RSSI_RUN') ?: '/run/orp-rssi';
		$tcl = <<<'TCL'

# ORP CUSTOM PROCEDURES: RSSI signal report
# The RSSI is sampled for every DTMF digit, while the user still transmits.
# SVXLink executes a DTMF command only after the squelch has closed, so the
# report uses the samples taken during the input.
variable orp_rssi_samples {}
variable orp_rssi_last 0

proc orp_rssi_capture {} {
  variable orp_rssi_samples
  variable orp_rssi_last
  set now [clock milliseconds]
  if {$now - $orp_rssi_last > 10000} {
    set orp_rssi_samples {}
  }
  set orp_rssi_last $now
  if {[catch {
    set f [open "@CURRENT@" r]
    set line [gets $f]
    close $f
  }]} {
    return
  }
  if {[llength $line] < 3} {
    return
  }
  lassign $line t raw dbm
  if {![string is double -strict $t] || ![string is double -strict $raw]} {
    return
  }
  if {abs($now / 1000.0 - $t) > 2.0} {
    return
  }
  lappend orp_rssi_samples [list $raw $dbm]
}

proc orp_rssi_median {values} {
  set v [lsort -real $values]
  set n [llength $v]
  if {$n % 2} {
    return [lindex $v [expr {$n / 2}]]
  }
  return [expr {([lindex $v [expr {$n / 2 - 1}]] + [lindex $v [expr {$n / 2}]]) / 2.0}]
}

proc orp_rssi_play_db {value} {
  playNumber $value
  playMsg "Default" "d"
  playMsg "Default" "b"
}

proc orp_rssi_report {cmd} {
  variable orp_rssi_samples
  set raws {}
  set dbms {}
  foreach s $orp_rssi_samples {
    lappend raws [lindex $s 0]
    if {[lindex $s 1] ne "nan" && [string is double -strict [lindex $s 1]]} {
      lappend dbms [lindex $s 1]
    }
  }
  set n [llength $raws]
  set orp_rssi_samples {}
  if {$n == 0} {
    printInfo "RSSI report: no measurement (is the RSSI meter running?)"
    playMsg "Default" "operation_failed"
    return
  }
  set raw [orp_rssi_median $raws]
  if {[llength $dbms] > 0} {
    set dbm [orp_rssi_median $dbms]
    set dbm_log [format %.1f $dbm]
    set dbm_txt "$dbm_log dBm"
  } else {
    set dbm "nan"
    set dbm_log "nan"
    set dbm_txt "not calibrated"
  }
  printInfo "RSSI report: raw [format %.1f $raw], $dbm_txt, $n samples"
  catch {
    set f [open "@REPORTS@" a]
    puts $f "[clock seconds] [format %.2f $raw] $dbm_log $n $cmd"
    close $f
  }

  playSilence 300
  if {$dbm eq "nan"} {
    # no calibration table yet: announce the raw value
    playNumber [expr {round($raw)}]
    playSilence 200
    return
  }
  set mode "@MODE@"
  if {$mode eq "sunit" || $mode eq "both"} {
    set over [expr {round($dbm - (@S9@))}]
    playMsg "Default" "s"
    if {$over > 0} {
      playMsg "Default" "9"
      playMsg "Default" "and"
      orp_rssi_play_db $over
    } else {
      set s [expr {round(9 + ($dbm - (@S9@)) / @DBS@)}]
      if {$s < 0} {
        set s 0
      }
      playNumber $s
    }
    playSilence 300
  }
  if {$mode eq "dbm" || $mode eq "both"} {
    orp_rssi_play_db [expr {round($dbm)}]
    playMsg "Default" "m"
  }
  playSilence 200
}

proc dtmf_digit_received {digit duration} {
  orp_rssi_capture
  return 0
}

proc dtmf_cmd_received {cmd} {
  variable orp_rssi_samples
  set c $cmd
  set forced 0
  if {[string index $c 0] == "*"} {
    set c [string range $c 1 end]
    set forced 1
  }
  # With a module active the command goes to the module, unless it starts with "*"
  if {$c eq "@CMD@" && (${::active_module} eq "" || $forced)} {
    orp_rssi_report $c
    return 1
  }
  set orp_rssi_samples {}
  return 0
}

TCL;
		return strtr($tcl, [
			'@CURRENT@' => $runDir . '/current',
			'@REPORTS@' => self::reports_path(),
			'@MODE@' => in_array($cfg['report_mode'], self::MODES, true) ? $cfg['report_mode'] : 'dbm',
			'@S9@' => (string)(float)$cfg['s9_dbm'],
			'@DBS@' => (string)max(1.0, (float)$cfg['db_per_s']),
			'@CMD@' => $cfg['report_command'],
		]);
	}
}
