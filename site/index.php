<?php
require 'Page.php';
require 'live-body.php';
Page::init([
	"fileNum" => 1,
	"title" => "Live and historical weather from Hampstead, London",
	"description" => 'Live weather data from a personal automatic weather station located in Hampstead, North London.'
]);
Page::Start();

// Live console/forecast text (written by cron)
include Site::$rareTags;

$HR24 = Live::$HR24;
$rnrt = nw3_live_get($HR24, 'misc', 'rnrate');
$nw3Raining = ((nw3_live_get($HR24, 'trendRn', 0) - nw3_live_get($HR24, 'trendRn', 1)) > 0);
$METAR = file_exists(ROOT . 'METAR.txt') ? file_get_contents(ROOT . 'METAR.txt') : '';

// ----- Weather report (current conditions decode) -----
$metarRaining = $foggy = $snowing = false;
$weather = 'Dry';
if ($nw3Raining) {
	$isShower = (nw3_live_get($HR24, 'trend', 0) !== null
		&& ($HR24['trend'][0]['temp'] - $HR24['trend'][30]['temp'] <= -0.3
			|| $HR24['trend'][0]['humi'] - $HR24['trend'][30]['humi'] >= 5));
	$rnType = $isShower ? 'Shower' : 'Rain';
	$intensities = array('', 'Slight', 'Light', 'Moderate', 'Heavy', 'Very Heavy', 'Torrential');
	$intensityThresholds = array(0.1, 0.5, 2, 8, 35, 60, 500);
	$intensity = '';
	for ($i = 0; $i < count($intensityThresholds); $i++) {
		if ($rnrt < $intensityThresholds[$i]) {
			$intensity = $intensities[$i];
			break;
		}
	}
	$lastrnThresh = $isShower ? 12 : 20;
	$rn_ago = (time() - strtotime(nw3_live_get($HR24, 'misc', 'prevRn')));
	if ($rn_ago > ($lastrnThresh * 60)) {
		$intensity = 'Recent';
	}
	$weather = trim($intensity . ' ' . $rnType);
} else {
	$metarRaining = Util::strContains($METAR, array('RA', 'DZ'));
	$foggy = Util::strContains($METAR, array('FG', 'BR'));
	$snowing = Util::strContains($METAR, array('SN', 'SG'));
	$showery = Util::strContains($METAR, 'SH');
	$stormy = Util::strContains($METAR, 'TS');

	$METARactives = array($snowing, $metarRaining, $foggy, $stormy);
	$METARdescrips = array('Snow', 'Rain', 'Mist/Fog', 'Thunderstorm');
	foreach ($METARactives as $i => $wxMetar) {
		if ($wxMetar) {
			$weather = $METARdescrips[$i];
			if ($showery) {
				$weather .= ' Showers';
			}
			$weather .= ' Nearby';
			break;
		}
	}
}

$cloud = ($nw3Raining || $metarRaining || $foggy || $snowing) ? 'Cloudy' : 'Clear';
$METARcloudTypes = array('OVC', 'BKN', 'SCT', 'FEW', 'NSC');
$METARcloudDescrips = array('Overcast', 'Mostly cloudy', 'Partly cloudy', 'Mostly clear', 'Cloudy');
foreach ($METARcloudTypes as $i => $cloudSrch) {
	if (Util::strContains($METAR, $cloudSrch)) {
		$cloud = $METARcloudDescrips[$i];
		break;
	}
}

// ----- 2-day forecast (Yr.no / same source as wx5, refreshed by cron into forecast_v5.json) -----
require_once __DIR__ . '/Forecast.php';
require_once __DIR__ . '/Nearby.php';
$forecast = Forecast::days(2);
?>

<div class="home-head">
	<h1>Hampstead NW3, London - Current Weather</h1>
	<div class="home-summary">
		<div class="home-report">
			<b><span style="color:#610B0B">Right now:</span></b>
			<b><?php echo $weather; ?></b>, <?php echo HTML::acronym("Raw METAR: " . $METAR, $cloud); ?>.
			<div class="live-status">
				<span class="live-spinner" id="live-spinner" aria-hidden="true" style="display:none"></span>
				<span class="live-dot" id="live-dot" aria-hidden="true"></span>
				<a href="#" class="live-meta live-refresh" id="live-refresh" title="Click to refresh now">Updated <b id="live-time"><?php echo date('H:i:s', Live::$unix); ?></b> &middot; <span id="live-age">just now</span></a>
			</div>
		</div>
	</div>
</div>

<div class="wx-cards">
	<div id="live-wx-body" class="wx-live-cards">
		<?php nw3_render_cards(); ?>
	</div>
</div>
<noscript><p><b>Note:</b> JavaScript must be enabled for live updates to function</p></noscript>

<script type="text/javascript">
	//<![CDATA[
	(function () {
		var REFRESH_MS = 20000;
		var body = document.getElementById('live-wx-body');
		var dot = document.getElementById('live-dot');
		var spinner = document.getElementById('live-spinner');
		var refreshBtn = document.getElementById('live-refresh');
		var ageEl = document.getElementById('live-age');
		var timeEl = document.getElementById('live-time');

		var inFlight = false;
		var refreshTimer = null;
		var wdTime = 0, baseServer = 0, t0 = Date.now();

		var tzFmt = null;
		try {
			tzFmt = new Intl.DateTimeFormat('en-GB', {
				hour: '2-digit', minute: '2-digit', second: '2-digit',
				hour12: false, timeZone: 'Europe/London'
			});
		} catch (e) {}

		function readLiveData() {
			var el = document.getElementById('newData');
			if (!el) { return null; }
			try { return JSON.parse(el.value); } catch (e) { return null; }
		}

		// Flash each changed live value: green when it rose, red when it fell.
		function flashLiveChanges(oldData, newData) {
			if (!oldData || !newData) { return; }
			for (var i = 0; i < newData.length; i++) {
				if (oldData[i] === null || newData[i] === null || newData[i] === oldData[i]) { continue; }
				var el = document.getElementById('var' + i);
				if (!el) { continue; }
				var cls = (newData[i] > oldData[i]) ? 'wx-flash-up' : 'wx-flash-down';
				el.classList.remove('wx-flash-up', 'wx-flash-down');
				void el.offsetWidth; // restart the CSS animation
				el.classList.add(cls);
			}
		}

		// Swap the status dot for a spinner while a fetch is in progress.
		function setBusy(busy) {
			if (spinner) { spinner.style.display = busy ? '' : 'none'; }
			if (dot) { dot.style.display = busy ? 'none' : ''; }
			if (refreshBtn) { refreshBtn.classList.toggle('live-refresh-busy', busy); }
		}

		function rkfMoreEl() {
			return document.querySelector('#clim-slot details.rkf-more');
		}

		function doFetch() {
			if (inFlight || !window.fetch || !body) { return; }
			inFlight = true;
			setBusy(true);
			var oldData = readLiveData();
			// The notable-rankings "more" <details> lives in #clim-slot, which is
			// replaced when the AJAX payload's #clim-next is swapped in. Remember
			// whether it was open so a refresh does not collapse it again.
			var rkfOpen = (function () { var el = rkfMoreEl(); return !!(el && el.open); })();
			fetch('/ajaxwxbody.php?clim=1', { cache: 'no-store' })
				.then(function (r) { return r.text(); })
				.then(function (html) {
					body.innerHTML = html;
					// Move the refreshed climate card into its own slot below the 31-day trends
					var climNext = document.getElementById('clim-next');
					var climSlot = document.getElementById('clim-slot');
					if (climNext) {
						if (climSlot) { climSlot.innerHTML = climNext.innerHTML; }
						climNext.parentNode.removeChild(climNext);
					}
					if (rkfOpen) {
						var rkf = rkfMoreEl();
						if (rkf) { rkf.open = true; }
					}
					// Same pattern: the nearby card is appended to the payload and moved
					// into #nearby-wrap (further down the page) so it refreshes in place.
					var nearbyNext = document.getElementById('nearby-next');
					var nearbyWrap = document.getElementById('nearby-wrap');
					if (nearbyNext) {
						if (nearbyWrap) { nearbyWrap.innerHTML = nearbyNext.innerHTML; }
						nearbyNext.parentNode.removeChild(nearbyNext);
					}
					flashLiveChanges(oldData, readLiveData());
					tick(); // reflect the fresh reading time/age immediately
				})
				.catch(function () {})
				.then(function () {
					inFlight = false;
					setBusy(false);
				});
		}

		// (Re)start the periodic loop, pushing the next auto-refresh a full
		// interval out - used after any on-demand fetch to avoid a double hit.
		function scheduleRefresh() {
			if (refreshTimer) { clearTimeout(refreshTimer); }
			refreshTimer = setTimeout(function () {
				if (!document.hidden) { doFetch(); }
				scheduleRefresh();
			}, REFRESH_MS);
		}

		function refreshNow() {
			doFetch();
			scheduleRefresh();
		}

		function sync() {
			var w = document.getElementById('WDtime');
			var s = document.getElementById('Servertime');
			if (!w || !s) { return; }
			var wd = parseInt(w.value, 10);
			var sv = parseInt(s.value, 10);
			if (isNaN(wd) || isNaN(sv)) { return; }
			if (wd !== wdTime || sv > baseServer) {
				wdTime = wd;
				baseServer = sv;
				t0 = Date.now();
				if (timeEl && tzFmt) { timeEl.textContent = tzFmt.format(new Date(wd * 1000)); }
			}
		}

		function fmtAge(sec) {
			sec = Math.max(0, Math.round(sec));
			if (sec < 60) { return sec + 's ago'; }
			var m = Math.floor(sec / 60), s = sec % 60;
			if (m < 60) { return m + 'm ' + (s < 10 ? '0' : '') + s + 's ago'; }
			var h = Math.floor(m / 60); m = m % 60;
			return h + 'h ' + (m < 10 ? '0' : '') + m + 'm ago';
		}

		// Observation ages on the nearby card, matching Nearby::ageLabel().
		function fmtNearbyAge(sec) {
			if (sec < 45) { return 'just now'; }
			if (sec < 120) { return '1 min ago'; }
			if (sec < 3600) { return Math.round(sec / 60) + ' min ago'; }
			if (sec < 90 * 60) { return '1 h ago'; }
			if (sec < 36 * 3600) { return Math.round(sec / 3600) + ' h ago'; }
			try {
				var parts = new Intl.DateTimeFormat('en-GB', {
					timeZone: 'Europe/London', day: 'numeric', month: 'short',
					hour: '2-digit', minute: '2-digit', hour12: false
				}).formatToParts(new Date((Date.now() / 1000 - sec) * 1000));
				var get = function (t) {
					for (var i = 0; i < parts.length; i++) { if (parts[i].type === t) { return parts[i].value; } }
					return '';
				};
				return get('day') + ' ' + get('month') + ' ' + get('hour') + ':' + get('minute');
			} catch (e) { return ''; }
		}
		function tickNearbyAges() {
			var els = document.querySelectorAll('#nearby-card .nearby-age[data-observed-at]');
			var now = Date.now() / 1000;
			for (var i = 0; i < els.length; i++) {
				var ms = Date.parse(els[i].getAttribute('data-observed-at'));
				if (isNaN(ms)) { continue; }
				var sec = Math.max(0, now - ms / 1000);
				var label = fmtNearbyAge(sec);
				if (label) { els[i].textContent = label; }
				var meta = els[i].parentNode;
				if (meta && meta.classList && meta.classList.contains('nearby-meta')) {
					if (sec > 2 * 3600) { meta.classList.add('nearby-age-stale'); }
					else { meta.classList.remove('nearby-age-stale'); }
				}
			}
		}

		// Live-data freshness: count up the age of the latest reading and flag if stale.
		function tick() {
			sync();
			tickNearbyAges();
			if (!wdTime || !ageEl) { return; }
			var age = baseServer + (Date.now() - t0) / 1000 - wdTime;
			ageEl.textContent = fmtAge(age);
			if (!dot) { return; }
			var ok = age < 180;
			dot.className = 'live-dot ' + (ok ? 'live-dot-ok' : 'live-dot-stale');
			dot.title = 'Live data ' + (ok ? 'is current' : 'may be stale') + ' \u2013 ' + fmtAge(age);
		}

		// Instantly refresh when the user returns to the tab/window.
		document.addEventListener('visibilitychange', function () {
			if (!document.hidden) { refreshNow(); }
		});
		if (refreshBtn) {
			refreshBtn.addEventListener('click', function (e) {
				e.preventDefault();
				refreshNow();
			});
		}

		// Climate card: on narrow screens, pick which records to show. Kept on the
		// card's wrapper (further down the page) so the choice survives the live refresh.
		document.addEventListener('click', function (e) {
			var b = e.target.closest ? e.target.closest('#clim-wrap [data-clim-scope]') : null;
			var wrap = document.getElementById('clim-wrap');
			if (b && wrap && b.tagName === 'BUTTON') { wrap.setAttribute('data-clim-scope', b.getAttribute('data-clim-scope')); }
		});

		tick();
		setInterval(tick, 1000);
		scheduleRefresh();
	})();
	//]]>
</script>

<div class="home-lower">
	<div class="home-chart-panel">
		<div class="home-chart-bar">
			<div class="home-chart-vars" role="tablist">
				<button type="button" data-var="thrd" class="active" title="Temperature, humidity, dew point and rain"><span class="home-chart-multi-icons" aria-hidden="true"><img src="<?php echo Site::IMG_ROOT; ?>thermom8_small.png" alt="" width="15" height="15" /><img src="<?php echo Site::IMG_ROOT; ?>dewy_small.png" alt="" width="15" height="15" /><img src="<?php echo Site::IMG_ROOT; ?>humidity_small.png" alt="" width="15" height="15" /><img src="<?php echo Site::IMG_ROOT; ?>icon-rain.svg" alt="" width="15" height="15" /></span></button>
				<button type="button" data-var="temp" title="Temperature"><img src="<?php echo Site::IMG_ROOT; ?>thermom8_small.png" alt="Temperature" width="26" height="26" /></button>
				<button type="button" data-var="rain" title="Rainfall"><img src="<?php echo Site::IMG_ROOT; ?>icon-rain.svg" alt="Rainfall" width="26" height="26" /></button>
				<button type="button" data-var="wind" title="Wind speed &amp; gust"><img src="<?php echo Site::IMG_ROOT; ?>icon-wind.svg" alt="Wind speed and gust" width="26" height="26" /></button>
				<button type="button" data-var="humi" title="Humidity"><img src="<?php echo Site::IMG_ROOT; ?>humidity_small.png" alt="Humidity" width="26" height="26" /></button>
				<button type="button" data-var="dewp" title="Dew point"><img src="<?php echo Site::IMG_ROOT; ?>dewy_small.png" alt="Dew point" width="26" height="26" /></button>
				<button type="button" data-var="pres" title="Pressure"><img src="<?php echo Site::IMG_ROOT; ?>pressure2_small.png" alt="Pressure" width="26" height="26" /></button>
				<button type="button" data-var="pm25" title="Air pollution"><img src="<?php echo Site::IMG_ROOT; ?>icon-airpollution.svg" alt="Air pollution" width="26" height="26" /></button>
				<button type="button" data-var="wdir" title="Wind direction"><img src="<?php echo Site::IMG_ROOT; ?>icon-compass.svg" alt="Wind direction" width="26" height="26" /></button>
			</div>
			<div class="home-graph-controls" role="group" aria-label="Chart time range">
				<button type="button" data-range="6">6h</button>
				<button type="button" data-range="12" class="active">12h</button>
				<button type="button" data-range="24">24h</button>
			</div>
		</div>
		<div id="home-chart" class="home-chart"></div>
		<p class="home-chart-more"><a href="/charts.php" title="All NW3 weather charts">See all charts &rarr;</a></p>
	</div>
	<div class="home-cam">
		<a class="home-cam-link" href="wx2.php" title="Full webcam image and timelapses">
			<img id="cam" name="refresh-home" src="/skycam_home.jpg" title="Click to enlarge" alt="Web cam" width="700" height="467" />
		</a>
	</div>
</div>
<?php Charts::assets(); /* Highcharts for the home chart; also used by the 31-day charts below, so load it via the once-only helper */ ?>
<?php include 'charts-home.php'; ?>

<h2>31-day trends</h2>
<div class="charts home-31d">
<?php
Charts::dailySelectable(
	array('mode' => 'daily', 'length' => 31),
	array(
		'height' => 320,
		'groups' => Charts::simpleGroups(),
		'headingPrefix' => '',
		'refreshOnFocus' => true,
		'prefetch' => true,
	),
	null,
	'rain'
);
?>
<p class="home-chart-more"><a href="wx3.php" title="Latest graphs and more chart options">More graphs &amp; options &rarr;</a></p>
</div>

<div class="wx-cards home-clim" id="clim-wrap">
	<div id="clim-slot" class="wx-live-cards"><?php nw3_render_clim_card(); ?></div>
</div>

<?php
// Written recaps (Recap.php): yesterday, month so far, year so far and last month. Falls back to the
// generated monthly report when no written recap is fresh (or the recap storage is not set up).
require_once __DIR__ . '/Recap.php';
$recapToday = Recap::today();
$recapEntries = Recap::homeEntries($recapToday);
$repStamp = Date::mkdate(Date::$dmonth - 1, 1);
if (!$recapEntries):
?>
<h1>Latest Monthly Weather Report</h1>
<?php
	displayMonthlyReport(date('n', $repStamp), date('Y', $repStamp));
else:
	$recapTabs = ['day' => 'Yesterday', 'month_to_date' => 'Month so far', 'year_to_date' => 'Year so far', 'month' => 'Last month'];
	$recapDefault = array_key_first($recapEntries);
	$recapExpected = [];
	foreach ($recapTabs as $k => $unused) { $recapExpected[$k] = Recap::expected($k, $recapToday); }
?>
<section class="recap-card" id="recap-card" data-default="<?php echo $recapDefault; ?>">
	<h2 class="recap-title">Weather in brief</h2>
	<div class="recap-tabs" role="tablist" aria-label="Weather summaries" hidden>
		<?php foreach ($recapTabs as $k => $name): ?>
		<button type="button" role="tab" id="recap-tab-<?php echo $k; ?>" aria-controls="recap-panel-<?php echo $k; ?>" data-recap-tab="<?php echo $k; ?>"<?php echo isset($recapEntries[$k]) ? '' : ' class="recap-stale"'; ?>><?php echo $name; ?></button>
		<?php endforeach; ?>
	</div>
	<?php foreach ($recapTabs as $k => $name): ?>
	<div class="recap-panel" role="tabpanel" id="recap-panel-<?php echo $k; ?>" aria-labelledby="recap-tab-<?php echo $k; ?>" data-recap-panel="<?php echo $k; ?>">
		<h3 class="recap-tabname"><?php echo $name; ?></h3>
		<?php
		$rec = $recapEntries[$k] ?? null;
		if ($rec) {
			echo Recap::articleHtml($rec);
			$p = Recap::parsePeriod($k, $rec['period']);
			if ($k === 'day') {
				$more = '<a href="wxhistday.php?year=' . $p[0] . '&amp;month=' . $p[1] . '&amp;day=' . $p[2] . '">Daily report</a>';
			} elseif ($k === 'year_to_date') {
				$more = '<a href="wxhistyear.php?year=' . $p[0] . '">Annual report</a>';
			} else {
				$more = '<a href="wxhistmonth.php?year=' . $p[0] . '&amp;month=' . $p[1] . '">Full monthly report</a>';
			}
			echo '<p class="recap-more">' . $more . '</p>';
		} elseif ($k === 'month') {
			displayMonthlyReport(date('n', $repStamp), date('Y', $repStamp));
		} elseif ($k === 'day') {
			echo '<p class="recap-missing">Yesterday\'s summary isn\'t in yet. It is usually posted shortly after midnight UK time.</p>';
		} else {
			echo '<p class="recap-missing">No ' . ($k === 'month_to_date' ? 'month' : 'year') . '-so-far summary yet'
				. ($k === 'month_to_date' && (int)Date::$dday === 1 ? ' (the month has only just started)' : '') . '.</p>';
		}
		?>
	</div>
	<?php endforeach; ?>
</section>
<script type="text/javascript">
	//<![CDATA[
	(function () {
		var card = document.getElementById('recap-card');
		if (!card) { return; }
		var tabs = card.querySelectorAll('[data-recap-tab]');
		var panels = card.querySelectorAll('[data-recap-panel]');
		function show(k, focus) {
			for (var i = 0; i < tabs.length; i++) {
				var on = tabs[i].getAttribute('data-recap-tab') === k;
				tabs[i].className = (on ? 'active' : '') + (tabs[i].getAttribute('data-stale') ? ' recap-stale' : '');
				tabs[i].setAttribute('aria-selected', on ? 'true' : 'false');
				tabs[i].tabIndex = on ? 0 : -1;
				if (on && focus) { tabs[i].focus(); }
			}
			for (var j = 0; j < panels.length; j++) {
				panels[j].hidden = panels[j].getAttribute('data-recap-panel') !== k;
			}
		}
		for (var i = 0; i < tabs.length; i++) {
			if (/recap-stale/.test(tabs[i].className)) { tabs[i].setAttribute('data-stale', '1'); }
			tabs[i].addEventListener('click', function () { show(this.getAttribute('data-recap-tab')); });
			tabs[i].addEventListener('keydown', function (e) {
				var idx = Array.prototype.indexOf.call(tabs, this), n = tabs.length;
				if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
					e.preventDefault();
					show(tabs[(idx + (e.key === 'ArrowRight' ? 1 : n - 1)) % n].getAttribute('data-recap-tab'), true);
				}
			});
		}
		card.querySelector('.recap-tabs').hidden = false;
		card.className += ' recap-js';
		show(card.getAttribute('data-default'));
	})();
	//]]>
</script>
<?php endif; ?>

<?php if ($forecast): ?>
<div class="wx-cards home-fcast" id="fcast-wrap">
	<div class="wx-card wx-card-fcast">
		<div class="wx-card-head"><span class="wx-card-label">Forecast</span></div>
		<?php Forecast::renderHomeHeadline(); ?>
		<div class="home-forecast">
			<?php foreach ($forecast as $day): ?>
			<div class="fcast-day">
				<img src="<?php echo Site::IMG_ROOT . $day['icon']; ?>_lg.png" width="60" alt="<?php echo htmlspecialchars($day['desc']); ?>" title="<?php echo htmlspecialchars($day['desc']); ?>" />
				<div class="fcast-label"><?php echo htmlspecialchars($day['label']); ?></div>
				<?php if (!empty($day['desc'])): ?>
				<div class="fcast-desc"><?php echo htmlspecialchars($day['desc']); ?></div>
				<?php endif; ?>
				<div class="fcast-temps"><b><?php echo Wx::conv($day['tmax'], Wx::Temperature, true, false, -1); ?></b> / <?php echo Wx::conv($day['tmin'], Wx::Temperature, true, false, -1); ?></div>
				<?php
				$precip = isset($day['precip']) ? $day['precip'] : null;
				$pop = isset($day['pop']) ? $day['pop'] : null;
				if ($precip !== null && $precip !== '' && (float)$precip > 0): ?>
				<div class="fcast-pop"><?php echo Wx::conv($precip, Wx::Rain, true); ?></div>
				<?php elseif ($pop !== null && $pop !== '' && (int)$pop > 0): ?>
				<div class="fcast-pop"><?php echo intval($pop); ?>% rain</div>
				<?php endif; ?>
			</div>
			<?php endforeach; ?>
			<div class="fcast-more">
				<a href="wx5.php" title="5-Day Local Forecast and Maps">Full forecast &amp; maps &rarr;</a>
				<?php Forecast::renderHomeSrc(); ?>
				<span class="fcast-src"> · <a href="https://www.yr.no/en/forecast/daily-table/2-2647553/" title="Yr.no forecast for Hampstead" rel="noopener">Yr.no</a></span>
			</div>
		</div>
	</div>
</div>
<?php endif; ?>

<h2>Year-to-date</h2>
<div class="charts home-ytd">
<?php
Charts::ytdHomeChart(array(
	'height' => 360,
	'recordToggle' => true,
));
?>
<p class="home-chart-more"><a href="wx3.php#ytd" title="Year-to-date charts with more variables">More YTD options &rarr;</a></p>
</div>

<?php $pond = nw3_live_get($HR24, 'misc', 'pondTemp'); ?>
<?php if ($pond !== null): ?>
<p>Latest Hampstead Heath pond temperature: <b><?php echo Wx::conv($pond, Wx::Temperature); ?></b>
	&nbsp; <a href="/wxdataday.php?vartype=pond">see temperature history</a></p>
<?php endif; ?>

<div class="wx-cards home-nearby" id="nearby-wrap">
	<?php Nearby::renderHomeCard(true); ?>
</div>

<div class="home-about">
	<p><b>NW3 Weather</b> is a meteorological observation site located near Hampstead, in North London, UK.
	The site was established with an <a href="wx8.php" title="Detailed station and website information">automatic personal weather station in July 2010
	(station record starts in February 2009 from East Finchley)</a>. It runs continuously, with updates every 5-60s.</p>
</div>

<?php
$nowStamp = Date::mkdate(Date::$dmonth, Date::$dday, Date::$dyear);
$runYears = Date::$dyear - 2009;
if ($nowStamp < Date::mkdate(2, 1, Date::$dyear)) { $runYears--; }
$runDays = intval(($nowStamp - Date::mkdate(2, 1, 2009 + $runYears)) / (24 * 3600));
$runStr = $runYears . ' year' . ($runYears === 1 ? '' : 's')
	. ' and ' . $runDays . ' day' . ($runDays === 1 ? '' : 's');
?>
<p>This weather station has been recording data for
<b><?php echo $runStr; ?></b>
</p>

<div class="home-links">
	<b>Dive deeper:</b>
	<a href="wx2.php">Webcam</a>
	<a href="wx3.php">Graphs</a>
	<a href="/wxdataday.php">Data tables</a>
	<a href="/RankDay.php">Rankings</a>
	<a href="wx8.php">About the station</a>
	<a href="https://lab.nw3weather.co.uk/">Lab</a>
</div>

<?php
Page::End();

function displayMonthlyReport($mon, $yr) {
	$repFile = ROOT . $yr . "/report$mon.php";
	if (!file_exists($repFile)) {
		$repStamp = Date::mkdate($mon - 1, 1, $yr);
		$repFile = ROOT . date('Y', $repStamp) . "/report" . date('n', $repStamp) . ".php";
	}
	if (!file_exists($repFile)) {
		echo '<p>Report not available.</p>';
		return null;
	}
	include $repFile;
	if (!isset($export)) {
		echo '<p>Report not available.</p>';
		return null;
	}

	$repMonth = $export['date'][0];
	$repYear = $export['date'][1];

	$tempComparator = $export['temp'][0];
	$tempAv = Wx::conv($export['temp'][1], Wx::Temperature);
	$tempAnom = Wx::conv($export['temp'][2], Wx::AbsTemp, true, true);
	$tempLo = Wx::conv($export['temp'][3], Wx::Temperature);
	$tempHi = Wx::conv($export['temp'][4], Wx::Temperature);

	$rainComparator = $export['rain'][0];
	$rainAv = Wx::conv($export['rain'][1], Wx::Rain);
	$rainAnom = $export['rain'][2];
	$rainCnt = $export['rain'][3];
	$rainHi = Wx::conv($export['rain'][4], Wx::Rain);
	$rainYr = Wx::conv($export['rain'][5], Wx::Rain);
	$rainYrAnom = $export['rain'][6];
	$rainYrCnt = $export['rain'][7];

	$sunComparator = $export['sun'][0];
	$sunAv = $export['sun'][1];
	$sunAnom = $export['sun'][2];
	$sunMax = $export['sun'][3];
	$sunCnt = $export['sun'][4];
	$sunHi = $export['sun'][5];

	$notWintry = ($export['winter'][0] == 0 && $export['winter'][1] == 0);
	$fallSnow = $export['winter'][2];
	$fallSnowAnom = $export['winter'][3];
	$fallSnowAnom2 = $export['winter'][4];
	$AFsFull = $export['winter'][5];
	$AFavr = $export['winter'][6];
	$lySnow = $export['winter'][7];
	$LSavr = $export['winter'][8];
	$maxDepth = $export['winter'][9];

	$hail = $export['other'][0];
	$thunder = $export['other'][1];
	$fog = $export['other'][2];
	$bigRnsFull = $export['other'][3];
	$mm10 = Wx::conv($export['other'][4], Wx::Rain, true, false, -1);
	$bigGusts = $export['other'][5];
	$mph30 = Wx::conv($export['other'][6], Wx::Wind, true, false, -1);

	echo "<h2>" . date('F Y', Date::mkdate($repMonth, 1, $repYear)) . "</h2>
		<dl>
		<dt class='temp'>Temperature</dt>
		<dd>Overall, the month was $tempComparator average, with a mean of <b>$tempAv</b> ($tempAnom from the <abbr title='Long-term average'>LTA</abbr>).
			<br />The absolute low was <b>$tempLo</b>, and the highest <b>$tempHi</b>.</dd>
		<dt class='rain'>Rainfall</dt>
		<dd>Came in $rainComparator the long-term average, at <b>$rainAv</b> ($rainAnom%) across <b>$rainCnt</b> days of <abbr title='&ge;0.2mm'>recordable rain</abbr>.
			The most rainfall recorded in a single day (starting at midnight) was <b>$rainHi</b>.
			The cumulative annual total for $repYear now stands at <b>$rainYr</b> ($rainYrAnom%) from <b>$rainYrCnt</b> rain days.</dd>
		<dt class='sun'>Sunshine</dt>
		<dd>A $sunComparator month, with <b>$sunAv hrs</b> ($sunAnom%) from a possible $sunMax.<br />
			<b>$sunCnt</b> days had more than a minute of sunshine, the maximum being <b>$sunHi hrs</b>.</dd>
		<dt class='snow'>Winter Events</dt>
		<dd>";
	echo $notWintry ?
		"No snow or frost observed." :
		"There $fallSnow of falling snow or sleet ($fallSnowAnom $fallSnowAnom2 the <abbr title='Long-term average'>LTA</abbr>),
			and $AFsFull ($AFavr). <br />
		$lySnow of lying snow at 09z were observed ($LSavr), with a max depth of <b>$maxDepth cm</b>.";
	echo "</dd>
		<dt>Other Events</dt>
		<dd>There $hail of hail, <b>$thunder</b> of thunder, <b>$fog</b> with fog at 09z.
			$bigRnsFull had &gt;$mm10 of rain, and <b>$bigGusts</b> with gusts &gt;$mph30.</dd>
		</dl>
		<p>All long-term <a href='/wxaverages.php' title='Long-term NW3 climate averages'>climate averages</a>
		are with respect to the period 1991-2020. &nbsp;
		<a href='/wxhistmonth.php'>View full report</a></p>";
}
?>
