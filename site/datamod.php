<?php
require 'Page.php';
require_once ROOT . 'cron/DatmWriter.php';

Page::init(array(
	'fileNum' => 0,
	'title' => 'Data Input',
	'description' => 'Weather data input and modification.'
));
Page::Start();

require_once ROOT . 'AdminAuth.php';
if (!AdminAuth::configured('ADMIN_DATAMOD_PASSWORD')) {
	echo Page::getStatusDiv('Editing is disabled: the admin password is not configured on this server.', true);
}

function dataModEscape($value) {
	return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function dataModSunnyRanges($jsonPath, $returnAsString) {
	if (!is_string($jsonPath) || $jsonPath === '' || !file_exists($jsonPath)) {
		return $returnAsString ? '' : array();
	}
	$data = json_decode(file_get_contents($jsonPath), true);
	if (!is_array($data) || !isset($data['preds']) || !is_array($data['preds'])) {
		return $returnAsString ? '' : array();
	}

	$frequency = isset($data['freq']) ? intval($data['freq']) : 5;
	$predictions = $data['preds'];
	ksort($predictions, SORT_STRING);
	$ranges = array();
	$currentStart = null;
	$previous = null;

	foreach ($predictions as $hhmm => $isSunny) {
		$hhmm = str_pad((string)$hhmm, 4, '0', STR_PAD_LEFT);
		$current = intval(substr($hhmm, 0, 2)) * 60 + intval(substr($hhmm, 2, 2));
		if ($isSunny) {
			if ($currentStart === null) {
				$currentStart = $current;
			} elseif ($previous !== null && $current > $previous + $frequency) {
				$ranges[] = array($currentStart, $previous + $frequency);
				$currentStart = $current;
			}
			$previous = $current;
		} elseif ($currentStart !== null) {
			$ranges[] = array($currentStart, $previous === null ? $current : $previous + $frequency);
			$currentStart = null;
			$previous = null;
		}
	}
	if ($currentStart !== null) {
		$ranges[] = array($currentStart, $previous === null ? $currentStart : $previous + $frequency);
	}

	$formatted = array();
	foreach ($ranges as $range) {
		$start = sprintf('%02d:%02d', floor($range[0] / 60), $range[0] % 60);
		$end = sprintf('%02d:%02d', floor($range[1] / 60), $range[1] % 60);
		$formatted[] = $start . '-' . $end . ' (' . nw3_round(($range[1] - $range[0]) / 60, 1) . 'h)';
	}
	return $returnAsString ? implode(', ', $formatted) : $formatted;
}

function dataModWriteCsv($path, $lines) {
	$file = fopen($path, 'w');
	if ($file === false) {
		return false;
	}
	foreach ($lines as $line) {
		$row = explode(',', $line);
		$last = count($row) - 1;
		$row[$last] = intval($row[$last]);
		nw3_fputcsv($file, $row);
	}
	fclose($file);
	return true;
}

/** datm: header kept as is, rows unquoted so repeated saves stay the same size. */
function dataModWriteDatm($path, $lines) {
	$out = array();
	foreach ($lines as $i => $line) {
		if ($i === 0) {
			$out[] = $line;
			continue;
		}
		$row = DatmWriter::parseLine($line);
		$last = count($row) - 1;
		$row[$last] = intval($row[$last]);
		$out[] = DatmWriter::formatLine($row);
	}
	return DatmWriter::writeLines($path, $out);
}

/** Matches Cron::DATM_CHECK_TIME. The 06:03 London job appends a 0-row for yesterday if missing. */
function dataModDatmCheckTime() {
	return '0603';
}

/** CSV day index: line 0 is the header, so 1 January is 1. */
function dataModCsvDayIndex($timestamp) {
	return intval(date('z', $timestamp)) + 1;
}

function dataModRowExists($lines, $timestamp) {
	$index = dataModCsvDayIndex($timestamp);
	return isset($lines[$index]) && trim($lines[$index]) !== '';
}

function dataModRelativeTime($seconds) {
	if ($seconds < 60) {
		return 'in under a minute';
	}
	$minutes = intval(round($seconds / 60));
	if ($minutes < 60) {
		return 'in ' . $minutes . ' minute' . ($minutes === 1 ? '' : 's');
	}
	$hours = intdiv($minutes, 60);
	$remain = $minutes % 60;
	$hourText = $hours . ' hour' . ($hours === 1 ? '' : 's');
	if ($remain === 0) {
		return 'in ' . $hourText;
	}
	return 'in ' . $hourText . ' ' . $remain . ' minute' . ($remain === 1 ? '' : 's');
}

/** Next 06:03 Europe/London, with a short clock time and relative phrase. */
function dataModNextCheckDescription() {
	$hhmm = dataModDatmCheckTime();
	$hour = intval(substr($hhmm, 0, 2));
	$minute = intval(substr($hhmm, 2, 2));
	$tz = new DateTimeZone('Europe/London');
	$now = new DateTimeImmutable('now', $tz);
	$next = $now->setTime($hour, $minute, 0);
	if ($now >= $next) {
		$next = $next->modify('+1 day');
	}
	$seconds = $next->getTimestamp() - $now->getTimestamp();
	return $next->format('j M H:i') . ', ' . dataModRelativeTime($seconds);
}

if (!Page::$me && !Page::$nw3) {
	echo Page::getStatusDiv('Not allowed from this IP. Admin only!', true);
	Page::End();
	exit;
}

/*
 * Only the metadata used by this editor is defined here. Loading legacy
 * unit-select.php/datfuncdef.php would redeclare ROOT, Date and other v5 names.
 */
$types_original = array(
	'tmin','tmax','tmean','hmin','hmax','hmean','pmin','pmax','pmean',
	'wmean','wmax','gust','wdir','rain','hrmax','10max','ratemax',
	'dmin','dmax','dmean','nightmin','daymax','tc10max','tchrmax','hchrmax',
	'tc10min','tchrmin','hchrmin','w10max','fmin','fmax','fmean','afhrs',
	'aqmin','aqmax','aqmean'
);
$types = array_flip($types_original);
$data_num = array(
	4,4,4,0,0,0,6,6,6,3,3,3,3,2,2,2,2,0,0,0,4,4,4,4,0,4,4,0,3,4,4,4,4,2,2,2
);
$nums_all = $data_num;
$types_m_original = array(
	'sunhr','wethr','cloud','snow','lysnw','hail','thunder','fog',
	'comms','extra','issues','away','pond','spare'
);
$data_m_num = array(8,9,10,-6,-6,-6,-6,-6,-6,-6,-6,-6,4,-6);

$dtm = isset($_GET['dtm']) ? intval($_GET['dtm']) : 1;
if ($dtm < 1) {
	$dtm = 1;
}
$modTimestamp = Date::mkdate(Date::$dmonth, Date::$dday - $dtm, Date::$dyear);
$year = date('Y', $modTimestamp);
$datPath = ROOT . 'dat' . $year . '.csv';
$dattPath = ROOT . 'datt' . $year . '.csv';
$datmPath = ROOT . 'datm' . $year . '.csv';

$sunriseTime = nw3_sunrise($modTimestamp, NW3_SUN_STRING, Site::LATITUDE, Site::LONGITUDE, Site::ZENITH, date('I', $modTimestamp));
$sunsetTime = nw3_sunset($modTimestamp, NW3_SUN_STRING, Site::LATITUDE, Site::LONGITUDE, Site::ZENITH, date('I', $modTimestamp));
?>

<div class="admin-page">
	<h1>Weather data modification</h1>
	<p>Sunrise: <?php echo dataModEscape($sunriseTime); ?>. Sunset: <?php echo dataModEscape($sunsetTime); ?>.<br />
		<a href="/highreswebcam.php?camtype=sky&amp;light=day&amp;width=6&amp;freq=10">High-resolution camera for today</a>
	</p>

<?php
echo '<p><a href="https://www.wunderground.com/history/daily/gb/london/EGLC/date/'
	. dataModEscape(date('Y-n-d', $modTimestamp)) . '">EGLC history</a><br />';
if (is_file($dattPath)) {
	echo 'datt size in B: ' . dataModEscape(filesize($dattPath)) . '<br />';
}
if (!isset($_POST['pwd']) && is_readable(ROOT . 'maxsun.csv')) {
	$maximumSun = file(ROOT . 'maxsun.csv');
	$dayOfYear = intval(date('z', $modTimestamp));
	if (isset($maximumSun[$dayOfYear])) {
		echo 'Max sun for this day: ' . dataModEscape(trim($maximumSun[$dayOfYear])) . ' hours<br />';
	}
}
echo '<a href="datamod.php?dtm=' . $dtm . '">Self link</a></p>';

if (!is_readable($datPath) || !is_readable($dattPath) || !is_readable($datmPath)) {
	echo Page::getStatusDiv('One or more data files are not available.', true);
	echo '</div>';
	Page::End();
	exit;
}

$modData = file($datPath);
$modDataT = file($dattPath);
$modDataM = file($datmPath);
// Index by calendar day (header + day-of-year), not count($file)-$dtm. If yesterday's
// datm row is still missing, the count-based index would edit the previous day's row.
$lineIndex = dataModCsvDayIndex($modTimestamp);
$lineIndexT = $lineIndex;
$lineIndexM = $lineIndex;
$datExists = dataModRowExists($modData, $modTimestamp);
$dattExists = dataModRowExists($modDataT, $modTimestamp);
$datmRowExists = dataModRowExists($modDataM, $modTimestamp);
$canEditDay = $datExists && $dattExists && $datmRowExists;
$dayLabel = date('jS F Y', $modTimestamp);
if ($datmRowExists) {
	echo Page::getStatusDiv('A datm row exists for ' . dataModEscape($dayLabel)
		. '. Edits are safe now and will stick.', false);
} else {
	$isYesterday = date('Ymd', $modTimestamp) === date('Ymd', Date::$dtstamp_yest);
	if ($isYesterday) {
		echo Page::getStatusDiv('No datm row for ' . dataModEscape($dayLabel)
			. ' yet. Editing isn\'t possible until the 06:03 London append ('
			. dataModEscape(dataModNextCheckDescription()) . ').', true);
	} else {
		echo Page::getStatusDiv('No datm row for ' . dataModEscape($dayLabel)
			. ' yet. Editing isn\'t possible. The 06:03 London check only appends a missing row for yesterday.', true);
	}
}

$modLine = $datExists ? explode(',', $modData[$lineIndex]) : array();
$modLineT = $dattExists ? explode(',', $modDataT[$lineIndexT]) : array();
$modLineM = $datmRowExists ? str_ireplace('?', ',', DatmWriter::parseLine($modDataM[$lineIndexM])) : array();

$missing = array();
for ($i = count($modDataM) - 1; $i >= 0; $i--) {
	if (Util::strContains($modDataM[$i], ',blr,')) {
		$missing[] = count($modDataM) - $i;
	}
}
echo '<p>Missing days (dtm): ';
foreach ($missing as $missingDay) {
	echo '<a href="datamod.php?dtm=' . intval($missingDay) . '">' . intval($missingDay) . '</a>, ';
}
echo '</p>';

if (isset($_POST['pwd'])) {
	if (!$canEditDay) {
		echo Page::getStatusDiv('Cannot save: this day has no datm row yet.', true);
	} elseif (AdminAuth::check('ADMIN_DATAMOD_PASSWORD', $_POST['pwd'])) {
		$dailyLimit = min(count($modLine) - 2, count($types_original));
		for ($i = 0; $i < $dailyLimit; $i++) {
			$name = $types_original[$i];
			if (isset($_POST[$name]) && $_POST[$name] != '') {
				$modLine[$i] = $_POST[$name];
			}
			if (isset($_POST[$name . 't']) && $_POST[$name . 't'] != '') {
				$modLineT[$i] = $_POST[$name . 't'];
			}
		}
		$modData[$lineIndex] = implode(',', $modLine);
		$modDataT[$lineIndexT] = implode(',', $modLineT);

		for ($i = 0; $i < count($types_m_original) && $i < count($modLineM); $i++) {
			$name = $types_m_original[$i];
			if (isset($_POST[$name]) && $_POST[$name] != '') {
				$modLineM[$i] = str_ireplace(',', '?', $_POST[$name]);
			}
		}
		// formatLine turns the display commas back into '?' so no field is split
		$modDataM[$lineIndexM] = DatmWriter::formatLine($modLineM);

		$saved = dataModWriteCsv($datPath, $modData)
			&& dataModWriteCsv($dattPath, $modDataT)
			&& dataModWriteDatm($datmPath, $modDataM);
		if ($saved) {
			clearstatcache(true, $datPath);
			echo '<p>Saved!</p><p>New file size: ' . dataModEscape(nw3_number_format(filesize($datPath))) . ' bytes</p>';
		} else {
			echo Page::getStatusDiv('Server error while saving data.', true);
		}
	} elseif (!AdminAuth::configured('ADMIN_DATAMOD_PASSWORD')) {
		echo Page::getStatusDiv(AdminAuth::notConfiguredMessage(), true);
	} else {
		echo '<p>Password fail.</p>';
	}
}

$flags = array();
if ($canEditDay && isset($types['tmin'], $types['nightmin'])
	&& $modLine[$types['tmin']] !== $modLine[$types['nightmin']]) {
	$flags[$types['nightmin']] = true;
}
if ($canEditDay && isset($types['tmax'], $types['daymax'])
	&& $modLine[$types['tmax']] !== $modLine[$types['daymax']]) {
	$flags[$types['daymax']] = true;
}
$targetStart = date('Y', $modTimestamp) . '/stitchedmaingraph_';
$targetEnd = date('Ymd', $modTimestamp) . '.png';
?>

	<form method="get" action="">
		<label for="data-day">Days ago:</label>
		<input id="data-day" type="text" name="dtm" value="<?php echo $dtm; ?>" />
		<input type="submit" value="Choose day" />
	</form>
	<p>Viewing <?php echo dataModEscape(date('jS F Y', $modTimestamp)); ?></p>

<?php if ($canEditDay) { ?>
	<form method="post" action="">
		<div class="table-main">
			<table class="table1" cellpadding="4">
				<tbody>
				<?php
				$dailyRows = min(count($modLine), count($types_original));
				for ($i = 0; $i < $dailyRows; $i++) {
					$rowClass = ($i % 2 === 0) ? 'rowlight' : 'rowdark';
					$cssNum = $nums_all[$i] + 10;
					$flagStyle = isset($flags[$i]) ? ' style="font-weight:bold;font-size:110%;text-decoration:underline;"' : '';
					echo '<tr class="' . $rowClass . '"><td class="td' . $cssNum . 'C">'
						. dataModEscape($types_original[$i]) . '</td><td class="td' . $cssNum . 'C"' . $flagStyle . '>'
						. dataModEscape(isset($modLine[$i]) ? $modLine[$i] : '') . '</td><td><input type="text" name="'
						. dataModEscape($types_original[$i]) . '" /></td><td class="td' . $cssNum . 'C">'
						. dataModEscape(isset($modLineT[$i]) ? $modLineT[$i] : '') . '</td><td><input type="text" name="'
						. dataModEscape($types_original[$i]) . 't" /></td>';
					if ($i === 0) {
						$largeGraph = $targetStart . $targetEnd;
						echo '<td class="td-center" rowspan="' . $dailyRows . '">';
						if (file_exists(ROOT . $largeGraph)) {
							echo '<img src="/' . dataModEscape($largeGraph) . '" alt="day graph" '
								. Site::GRAPH_DIMS_LARGE . ' />';
						} else {
							echo '<h3>FAIL GRAPH BIG!</h3>';
						}
						echo '</td>';
					}
					echo '</tr>';
				}
				?>
				</tbody>
			</table>
		</div>

		<br />
		<div class="table-main">
			<table class="table1" cellpadding="5">
				<tbody>
				<?php
				$rainIndex = $types['rain'];
				$commentDefault = isset($modLine[$rainIndex]) && $modLine[$rainIndex] > 0 ? 'rn' : '-';
				$manualRows = min(count($modLineM), count($types_m_original));
				for ($i = 0; $i < $manualRows; $i++) {
					$rowClass = ($i % 2 === 0) ? 'rowlight' : 'rowdark';
					$cssNum = $data_m_num[$i] + 10;
					$valueAttribute = $types_m_original[$i] === 'comms'
						? ' value="' . dataModEscape($commentDefault) . '"' : '';
					echo '<tr class="' . $rowClass . '"><td class="td' . $cssNum . 'C">'
						. dataModEscape($types_m_original[$i]) . '</td><td class="td' . $cssNum . 'C">'
						. dataModEscape($modLineM[$i]) . '</td><td><input type="text"' . $valueAttribute
						. ' name="' . dataModEscape($types_m_original[$i]) . '" /></td>';
					if ($i === 0) {
						echo '<td class="td-center" rowspan="' . $manualRows . '"><video id="tvid" width="864" height="650" controls="controls">'
							. '<source src="/cam/timelapse/skycam_' . dataModEscape(date('Ymd', $modTimestamp))
							. '.mp4" type="video/mp4" /></video></td>';
					}
					echo '</tr>';
				}
				?>
				</tbody>
			</table>
		</div>
		<p>
			<label for="data-user">User:</label> <input id="data-user" type="text" name="user" />
			<label for="data-password">Password:</label> <input id="data-password" type="password" name="pwd" />
			<input type="hidden" name="dtm" value="<?php echo $dtm; ?>" />
			<input type="submit" value="Submit Changes" />
		</p>
	</form>
<?php } ?>

<?php
$smallGraph = $targetStart . 'small_' . $targetEnd;
if (!isset($_POST['pwd'])) {
	$sunnyRanges = dataModSunnyRanges(ROOT . 'sun/' . date('Ymd', $modTimestamp) . '.json', true);
	echo '<p>Sunny ranges: ' . ($sunnyRanges === '' ? 'N/A' : dataModEscape($sunnyRanges)) . '</p>';
}
?>

	<img src="/<?php echo dataModEscape(date('Y/Ymd', $modTimestamp)); ?>dailywebcam.jpg" alt="day camera summary" />
	<h2>Rules for manual observations</h2>
	<dl>
		<dt>Snow</dt><dd>y: all snow; 0.1: trace; float: estimated snow amount when there was rain too.</dd>
		<dt>Lying snow</dt><dd>0.1: trace; float: non-trace specified quantity.</dd>
		<dt>Hail</dt><dd>1–3 scale: 1 small, 2 medium, 3 large.</dd>
		<dt>Thunder</dt><dd>1–4 scale: 1 thunder; 2 light, 3 medium, 4 severe thunderstorm.</dd>
		<dt>Fog</dt><dd>Blank or 1.</dd>
	</dl>

<?php
if (file_exists(ROOT . $smallGraph)) {
	echo '<img src="/' . dataModEscape($smallGraph) . '" alt="day graph" ' . Site::GRAPH_DIMS_SMALL . ' />';
} else {
	echo '<h3>FAIL GRAPH SMALL!</h3>';
}
?>
</div>

<?php Page::End(); ?>
