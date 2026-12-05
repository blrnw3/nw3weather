<?php
/**
 * Rebuild dated daily stitched main graphs from logfiles/daily/{Ymd}log.txt.
 *
 * The legacy graphday*.php scripts already accept a historical day via
 * $_GET['date'] (and at 00:00 CLI they set that to yesterday). They do not
 * take a date on the CLI, so this wrapper sets $_GET['date'] and invokes them.
 *
 * Writes only the dated archives ROOT/{Y}/stitchedmaingraph{,_small}_{Ymd}.png.
 * It does not touch the live rolling stitch in generated/legacy/.
 *
 * Do not run on production unless asked. Default is a dry run.
 *
 * Usage:
 *   php scripts/backfill_stitched_graphs.php [/var/www/html] [--apply] [Ymd ...]
 *   php scripts/backfill_stitched_graphs.php /var/www/html --apply --missing-in=2026
 *
 * With no dates, the 22 days known to be missing in 2026 (4 Aug–30 Nov) are used.
 */
if(PHP_SAPI !== 'cli') {
	http_response_code(403);
	die("CLI only.\n");
}

if(isset($argv[1]) && $argv[1] === '--panel') {
	backfill_run_panel($argv, $argc);
	exit(0);
}

error_reporting(E_ALL);
date_default_timezone_set('Europe/London');

$knownMissing2026 = array(
	'20260804', '20260810', '20260814', '20260825', '20260831',
	'20260906', '20260909', '20260912', '20260917', '20260920', '20260927',
	'20261001', '20261004', '20261009', '20261011', '20261021', '20261031',
	'20261117', '20261119', '20261125', '20261128', '20261130'
);

$root = null;
$apply = false;
$force = false;
$missingIn = null;
$dates = array();
for($i = 1; $i < $argc; $i++) {
	$arg = $argv[$i];
	if($arg === '--apply') {
		$apply = true;
	} elseif($arg === '--force') {
		$force = true;
	} elseif(strpos($arg, '--missing-in=') === 0) {
		$missingIn = substr($arg, 13);
	} elseif(substr($arg, 0, 2) === '--') {
		fwrite(STDERR, "Unknown option: $arg\n");
		exit(2);
	} elseif(preg_match('/^[0-9]{8}$/', $arg)) {
		$dates[] = $arg;
	} elseif($root === null && (is_dir($arg) || is_dir(rtrim($arg, '/') . '/'))) {
		$root = rtrim($arg, '/') . '/';
	} else {
		fwrite(STDERR, "Unrecognised argument: $arg\n");
		exit(2);
	}
}

if($root === null) {
	$root = is_dir('/var/www/html') ? '/var/www/html/' : (__DIR__ . '/../site/');
	$root = rtrim($root, '/') . '/';
}
if(!defined('ROOT')) {
	define('ROOT', $root);
}
require_once ROOT . 'cron/bootstrap.php';

if($missingIn !== null) {
	if(!preg_match('/^[0-9]{4}$/', $missingIn)) {
		fwrite(STDERR, "--missing-in needs a 4-digit year\n");
		exit(2);
	}
	$dates = array_merge($dates, backfill_list_missing($missingIn));
}
if(count($dates) === 0) {
	$dates = $knownMissing2026;
}
$dates = array_values(array_unique($dates));
sort($dates);

$phpSelf = escapeshellarg(PHP_BIN) . ' -q ' . escapeshellarg(__FILE__);
$smallW = array(533, 500, 505);
$panels = array(
	array('graphday.php', '1.png', array()),
	array('graphday2.php', '2.png', array()),
	array('graphdayA.php', '3.png', array('wdir')),
	array('graphday.php', '1s.png', array('s', '260', (string)$smallW[0])),
	array('graphday2.php', '2s.png', array('s', '260', (string)$smallW[1])),
	array('graphdayA.php', '3s.png', array('wdir', 's', (string)$smallW[2])),
);

$ok = 0;
$skip = 0;
$fail = 0;
foreach($dates as $ymd) {
	$ts = strtotime(substr($ymd, 0, 4) . '-' . substr($ymd, 4, 2) . '-' . substr($ymd, 6, 2));
	if($ts === false) {
		echo "FAIL $ymd invalid date\n";
		$fail++;
		continue;
	}
	$big = ROOT . date('Y', $ts) . '/stitchedmaingraph_' . $ymd . '.png';
	$small = ROOT . date('Y', $ts) . '/stitchedmaingraph_small_' . $ymd . '.png';
	$log = ROOT . 'logfiles/daily/' . $ymd . 'log.txt';
	if(!$force && file_exists($big) && file_exists($small)) {
		echo "SKIP $ymd already archived\n";
		$skip++;
		continue;
	}
	if(!is_readable($log)) {
		echo "FAIL $ymd missing $log\n";
		$fail++;
		continue;
	}
	if(!$apply) {
		echo "DRY $ymd would rebuild $big\n";
		$ok++;
		continue;
	}

	$work = sys_get_temp_dir() . '/nw3-stitch-backfill-' . $ymd . '-' . getmypid();
	if(!is_dir($work) && !mkdir($work, 0775, true) && !is_dir($work)) {
		echo "FAIL $ymd cannot mkdir $work\n";
		$fail++;
		continue;
	}

	$panelOk = true;
	foreach($panels as $panel) {
		$out = $work . '/' . $panel[1];
		$cmd = $phpSelf . ' --panel ' . escapeshellarg($ymd) . ' '
			. escapeshellarg($root) . ' ' . escapeshellarg($panel[0])
			. ' ' . escapeshellarg($out);
		foreach($panel[2] as $extra) {
			$cmd .= ' ' . escapeshellarg($extra);
		}
		$outLines = array();
		$rc = 0;
		exec($cmd, $outLines, $rc);
		if($rc !== 0 || !is_file($out) || filesize($out) < 100) {
			echo "FAIL $ymd panel " . $panel[0] . ' ' . $panel[1] . " rc=$rc "
				. implode(' ', $outLines) . "\n";
			$panelOk = false;
			break;
		}
	}

	if($panelOk && !backfill_graph_stitch($work)) {
		echo "FAIL $ymd stitch failed in $work\n";
		$panelOk = false;
	}

	if($panelOk) {
		$yearDir = dirname($big);
		if(!is_dir($yearDir) && !mkdir($yearDir, 0775, true) && !is_dir($yearDir)) {
			echo "FAIL $ymd mkdir $yearDir\n";
			$panelOk = false;
		} else {
			$copiedBig = copy($work . '/stitchedmaingraph.png', $big);
			$copiedSmall = copy($work . '/stitchedmaingraph_small.png', $small);
			if(!$copiedBig || !$copiedSmall) {
				echo "FAIL $ymd copy to year dir\n";
				$panelOk = false;
			}
		}
	}

	backfill_rmdir($work);

	if($panelOk) {
		echo "OK $ymd $big\n";
		$ok++;
	} else {
		$fail++;
	}
}

echo ($apply ? 'APPLY' : 'DRY') . " ok=$ok skip=$skip fail=$fail\n";
exit($fail > 0 ? 1 : 0);

function backfill_run_panel($argv, $argc) {
	// --panel Ymd docroot script outfile [args...]
	if($argc < 6) {
		fwrite(STDERR, "usage: backfill_stitched_graphs.php --panel Ymd docroot script outfile [args]\n");
		exit(2);
	}
	$ymd = $argv[2];
	$root = rtrim($argv[3], '/') . '/';
	$script = $argv[4];
	$outfile = $argv[5];
	if(!preg_match('/^[0-9]{8}$/', $ymd) || !preg_match('/^graphday[A-Za-z0-9]*\\.php$/', $script)) {
		fwrite(STDERR, "invalid panel arguments\n");
		exit(2);
	}
	if(!defined('ROOT')) {
		define('ROOT', $root);
	}
	$_GET['date'] = $ymd;
	$newArgv = array($script, $outfile);
	for($i = 6; $i < $argc; $i++) {
		$newArgv[] = $argv[$i];
	}
	$GLOBALS['argv'] = $newArgv;
	$GLOBALS['argc'] = count($newArgv);
	$argv = $newArgv;
	$argc = count($newArgv);
	require $root . 'oldSites/sitev3/' . $script;
}

function backfill_list_missing($year) {
	$start = strtotime($year . '-01-01');
	$end = strtotime($year . '-12-31');
	$yest = strtotime('yesterday');
	if($end > $yest) {
		$end = $yest;
	}
	$missing = array();
	for($ts = $start; $ts <= $end; $ts += 86400) {
		$ymd = date('Ymd', $ts);
		$y = date('Y', $ts);
		$big = ROOT . $y . '/stitchedmaingraph_' . $ymd . '.png';
		$small = ROOT . $y . '/stitchedmaingraph_small_' . $ymd . '.png';
		if(!file_exists($big) || !file_exists($small)) {
			$missing[] = $ymd;
		}
	}
	return $missing;
}

function backfill_graph_stitch($dir) {
	$dir = rtrim($dir, '/') . '/';
	$im1 = @imagecreatefrompng($dir . '1.png');
	$im2 = @imagecreatefrompng($dir . '2.png');
	$im3 = @imagecreatefrompng($dir . '3.png');
	$okBig = false;
	if($im1 && $im2 && $im3) {
		$im = imagecreatetruecolor(850, 1017);
		imagecopyresampled($im, $im1, 0, 0, 0, 0, 850, 407, 850, 407);
		imagecopyresampled($im, $im2, 0, 407, 0, 17, 850, 390, 850, 390);
		imagecopyresampled($im, $im3, 0, 797, 0, 0, 850, 220, 850, 220);
		$okBig = imagepng($im, $dir . 'stitchedmaingraph.png', 9);
		imagedestroy($im);
	}
	foreach(array($im1, $im2, $im3) as $source) {
		if($source) imagedestroy($source);
	}

	$im1 = @imagecreatefrompng($dir . '1s.png');
	$im2 = @imagecreatefrompng($dir . '2s.png');
	$im3 = @imagecreatefrompng($dir . '3s.png');
	$okSmall = false;
	if($im1 && $im2 && $im3) {
		$im = imagecreatetruecolor(542, 619);
		imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255));
		imagecopyresampled($im, $im1, 9, 0, 0, 0, 533, 245, 533, 245);
		imagecopyresampled($im, $im2, 0, 245, 0, 17, 500, 225, 500, 225);
		imagecopyresampled($im, $im3, 0, 470, 0, 0, 505, 149, 505, 149);
		$okSmall = imagepng($im, $dir . 'stitchedmaingraph_small.png', 9);
		imagedestroy($im);
	}
	foreach(array($im1, $im2, $im3) as $source) {
		if($source) imagedestroy($source);
	}
	return $okBig && $okSmall;
}

function backfill_rmdir($dir) {
	if(!is_dir($dir)) {
		return;
	}
	$items = scandir($dir);
	if($items === false) {
		return;
	}
	foreach($items as $name) {
		if($name === '.' || $name === '..') {
			continue;
		}
		$path = $dir . '/' . $name;
		if(is_dir($path)) {
			backfill_rmdir($path);
		} else {
			unlink($path);
		}
	}
	@rmdir($dir);
}
