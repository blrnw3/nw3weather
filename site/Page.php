<?php
// Hold the response so Server-Timing can be set after the work is done.
if (PHP_SAPI !== 'cli' && empty($GLOBALS['_nw3_ob_timing'])) {
	$GLOBALS['_nw3_ob_timing'] = true;
	ob_start();
}
// Match /etc/php.ini: keep real problems, skip noisy notices from legacy data paths.
error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED & ~2048); // 2048 = E_STRICT (constant deprecated in PHP 8.4)
$host = isset($_SERVER['HTTP_HOST']) ? strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'])) : '';
// Web-only locality check. CLI (cron) must not enable display_errors or notices
// flood crontab / php_errors.log stdout captures.
$isLocal = in_array($host, array('localhost', '127.0.0.1', '::1'), true)
	|| substr($host, -6) === '.local'
	|| substr($host, -5) === '.test';
ini_set('display_errors', $isLocal ? '1' : '0');
ini_set('log_errors', '1');
date_default_timezone_set('Europe/London');

// NB: see end of file for other inclusions and init
require_once("UtilsAndConsts.php");
require_once("WxDefinition.php");
require_once("WxFn.php");
require_once("SunLog.php");
require_once("Spells.php");
require_once("ChartHelper.php");

class Page {
	const JQUERY = '<script type="text/javascript" src="https://ajax.googleapis.com/ajax/libs/jquery/1.9.1/jquery.min.js"></script>';

	private static $cookieLifeSecs = 8640000; // cookie lifespan - 100 days;

	// Constructor args
	public static $title;
	public static $description;
	public static $fileNum;
	// optionals
	public static $isSubFile = false;
	public static $allDataNeeded = false;  // Currently unused
	public static $needValcolStyle = false;

	public static $syr;
	public static $smo;
	public static $ip = "";
	public static $browser = "";
	public static $me = false;
	public static $nw3 = false;
	public static $auto = false;
	public static $isBot = false;
	public static $pageName = "";
	public static $units = UNIT_UK;
	/** Air-quality display: 'pm' (PM2.5 ug/m3), 'aqi' (US EPA) or 'daqi' (UK); null = follow the site units. */
	public static $aqUnits = null;

	private static $start;
	private static $timings = [];
	private static $mailBuffer;
	private static $mailBufferCount;
	private static $styleSheet;

	static function init($opts) {
		if (self::$start === null) {
			self::$start = self::requestStart();
		}
		self::$mailBuffer = [];
		self::$mailBufferCount = 0;

		foreach ($opts as $k => $v) {
			self::${$k} = $v;
		}

		self::$ip = nw3_server_str("REMOTE_ADDR");
		self::$browser = nw3_server_str("HTTP_USER_AGENT");
		self::$nw3 = (self::$ip === '217.155.197.157');
		$cf = explode('/', nw3_server_str("PHP_SELF"));
		self::$pageName = $cf[count($cf)-1];

		self::start_session();
		self::check_bots();

		// Init other static stuff
		Live::init();
		LTA::init();
	}

	public static function Start() {
		//Session track and update dealings
		if(!isset($_SESSION['count'][self::$fileNum])) {
			$_SESSION['count'][self::$fileNum] = 0;
		}
		$_SESSION['count'][self::$fileNum]++;
		// Refresh settings
		$metaRefresh = "";
		$metaRefreshable = in_array(self::$fileNum, array(3,4,10,11,12,13,14,15)) && !self::$isSubFile;
		if(self::$auto && $metaRefreshable && !self::$isBot) {
			if($_SESSION['count'][self::$fileNum] < 50) {
				$reftime = 302 - ( time() - filemtime(CACHE_ROOT.'serialised_datNow.txt') );
				if($reftime < 10) { $reftime = 30; }
				$metaRefresh = '<meta http-equiv="refresh" content="'. $reftime .'" />';
			}
		}
		$colorCss = self::$needValcolStyle ? '<link rel="stylesheet" type="text/css" href="/valcolstyle.css" media="screen" title="screen" />' : '';
		$updatedAt = self::getLastUpdateText();
		$navBar = self::navBar();
		$navSettings = self::getUnitsNav();
		$navAqSettings = self::getAqUnitsNav();
		$status = self::getStatus();

		$buffered = ob_start("ob_gzhandler");

		ob_start();
		require("JS_Scripts.php");
		$scripts = ob_get_contents();
		ob_end_clean();

		if(!self::$me && !self::$nw3) {
			ob_start();
			require("ggltrack.php");
			$scripts .= ob_get_contents();
			ob_end_clean();
		}
		$scripts .= self::JQUERY;
		// Shared DAQI / AQI scale (single source: Wx::aqScale) for charts, the home card and report toggles.
		$aq = Wx::aqScale();
		$aq['unit'] = Wx::getUnitsText(Wx::Pm25);
		$aq['mode'] = self::aqUnits();
		$scripts .= '<script type="text/javascript">window.NW3_AQ=' . nw3_json_encode($aq) . ';</script>'
			. '<script type="text/javascript" src="/aq.js?20261102e"></script>';

		$title = self::$title;
		$description = self::$description;
		$styleSheet = self::$styleSheet;
		$bodyClass = in_array(self::$fileNum, array(10, 11, 12, 13, 14, 16), true)
			? ' class="detail-page"' : '';

		echo <<<END
<!doctype html>
<html lang="en">
	<head>
		<title>NW3 Weather - $title</title>
		<meta charset="UTF-8" />
		<meta http-equiv="pragma" content="no-cache" />
		<meta name="author" content="Ben Masschelein Rodgers" />
		<meta name="description" content="$description" />
		<meta name="viewport" content="width=device-width, initial-scale=1.0" />
		<link rel="apple-touch-icon" href="/apple-touch-icon.png" />
		<!-- Buffered: $buffered -->
		$metaRefresh
		<link rel="stylesheet" type="text/css" href="/$styleSheet.css?20261121a" media="screen" title="screen" />
		$colorCss
		$scripts
	</head>
	<body$bodyClass>
		<div id="background">
			<div id="page">
				<div id="header">
					<div id="banner">
						<div id="banner-main" onclick="location.href='/';">
							<div id="banner-nw3">
								<span class="nw3">nw3</span> weather
							</div>
							<div id="banner-location">
								<div>Hampstead</div>
								<div id="banner-location-comma">,</div>
								<div>London</div>
							</div>
						</div>
						<div id="banner-left"></div>
						<div id="banner-right"></div>
					</div>
					<div id="sub-header">
						<button type="button" id="nav-toggle" aria-expanded="false" aria-controls="nav" aria-label="Open menu">
							<span class="nav-toggle-icon" aria-hidden="true"></span>
							<span class="nav-toggle-label">Menu</span>
						</button>
						<div id="live-wx"></div>
						<div id="last-updated">$updatedAt</div>
					</div>
				</div>
				<div id="nav-backdrop" hidden></div>
				<div id="nav-wrapper">
				<nav id="nav" aria-label="Site">
					$navBar
					<div id="nav-settings">
						<p>&#x2699;&#xFE0E; Site units</p>
						<div>
							<form method="get" name="SetUnits" action="">
								$navSettings
							</form>
							<p class="unit-sub">Air quality</p>
							<form method="get" name="SetAqUnits" action="" class="aq-units">
								$navAqSettings
							</form>
						</div>
					</div>
				</nav>
				<div id="main">
					<div id="status">
					$status
					</div>
END;
	}

	public static function End() {
		$year = date("Y");
		$phpload = nw3_round(microtime(true) - self::$start, 3);
		$sessCount = isset($_SESSION['count'][self::$fileNum]) ? $_SESSION['count'][self::$fileNum] : 0;
		$pageLoad = HTML::acronym('Session count: ' . $sessCount, 'page load: ' . $phpload . ' s');
		if (!self::$me && !self::$isBot) {
			$unit = self::$units === UNIT_US ? 'US' : (self::$units === UNIT_EU ? 'EU' : 'UK');
			self::log_events(
				'siteV5Access.txt',
				$phpload . ' ' . $unit . ' ' . Util::makeBool(self::$auto)
			);
		}
		$ref = filter_input(INPUT_SERVER, "HTTP_REFERER", FILTER_SANITIZE_URL);
		$isDigitalOceanProbe = stripos((string)self::$browser, 'DigitalOcean Uptime Probe') !== false;
		if($ref && !$isDigitalOceanProbe && !Util::strContains(strtolower($ref), array(
			'nw3weather.co.uk', 'www.google', 'bing.com', 'duckduckgo', 'baidu',
			'raindrop.io', 'search.yahoo', 'com.google', 'digitalocean.com'
		))) {
			self::log_events('external_refer_v5.txt', $ref);
		}
		if (self::$me) {
			$memUsage = nw3_round(memory_get_usage() / 1024 / 1024, 1);
			$memPeak = nw3_round(memory_get_peak_usage() / 1024 / 1024, 1);
			$pageLoad .= "; Mem: $memUsage, Peak: $memPeak";
		}
		echo <<<END
		</div> <!-- main -->
		</div> <!-- nav-wrapper -->
		<div id="footer">
			<div>
				<p><a href="#header">&#x2B06;&#xFE0E; Top</a></p>
				<p><a href="mob.php" title="Lite live-data view">&#x1F4F1;&#xFE0E; Lite view</a></p>
				<p><a href="/" title="Browse to homepage">&#x1F3E0;&#xFE0E; Home</a></p>
			</div>
			<div>
				<p>&#x2692;&#xFE0E; Built by Ben Masschelein-Rodgers</p>
				<p>&#x1f332;&#xFE0E; Located in Hampstead, London</p>
				<p>&#x2600;&#xFE0E; Sister station: <a href="https://rwcweather.com" target="_blank" title="Redwood City Weather, CA">RWC Weather</a></p>
			</div>
			<div>
				<p><a href="contact.php" title="E-mail me">&#x1F4E7;&#xFE0E; Contact / Social</a></p>
				<p>&copy; nw3weather 2010-$year</p>
				<p>&#x1F527;&#xFE0E; Version 5.0 <span style="font-size:85%">-- $pageLoad</span></p>
			</div>
		</div>
	</body>
</html>
END;
		self::sendServerTiming();
		ob_end_flush();
	}

	/**
	 * Record a named Server-Timing metric (milliseconds) to emit with the response.
	 * @param string $name token (letters, digits, underscore, hyphen)
	 * @param float $durMs duration in milliseconds
	 * @param string|null $desc optional description
	 */
	public static function timeMetric($name, $durMs, $desc = null) {
		self::$timings[$name] = array(
			'dur' => (float)$durMs,
			'desc' => $desc,
		);
	}

	/** PHP request start as a unix timestamp with microseconds. */
	private static function requestStart() {
		if (isset($_SERVER['REQUEST_TIME_FLOAT'])) {
			return (float)$_SERVER['REQUEST_TIME_FLOAT'];
		}
		return microtime(true);
	}

	/**
	 * Emit Server-Timing. Safe to call more than once: later values replace earlier
	 * ones for the same header. No-op in CLI or after headers have been sent.
	 */
	public static function sendServerTiming() {
		if (PHP_SAPI === 'cli' || headers_sent()) {
			return;
		}
		if (self::$start === null) {
			self::$start = self::requestStart();
		}
		$parts = array('app;dur=' . sprintf('%.1f', (microtime(true) - self::$start) * 1000) . ';desc="PHP"');
		foreach (self::$timings as $name => $t) {
			$token = preg_replace('/[^A-Za-z0-9_-]/', '', (string)$name);
			if ($token === '' || $token === 'app') {
				continue;
			}
			$part = $token . ';dur=' . sprintf('%.1f', $t['dur']);
			if (!empty($t['desc'])) {
				$part .= ';desc="' . str_replace(array('\\', '"'), array('\\\\', '\\"'), $t['desc']) . '"';
			}
			$parts[] = $part;
		}
		header('Server-Timing: ' . implode(', ', $parts));
	}

	/** Arm Server-Timing for this request (HTML pages, JSON endpoints, fragments). */
	public static function registerServerTiming() {
		if (self::$start === null) {
			self::$start = self::requestStart();
		}
		if (PHP_SAPI !== 'cli') {
			register_shutdown_function(array('Page', 'flushServerTiming'));
		}
	}

	/** Last chance to attach Server-Timing before PHP flushes the response. */
	public static function flushServerTiming() {
		self::sendServerTiming();
	}

	private static function getStatus() {
		$statusMessage = "";
		$isBad = false;
		$html = "";
		if(false) {
			$html .= showStatusDiv($statusMessage, $isBad);
		}
		if(Live::$outage) {
			$extraMessage = "";
			$html .= self::getStatusDiv("<b>". date('H:i d M: ', time() - Live::$diff) . "Weather server outage detected automatically</b>."
				. "<br /> Data is being served from nearby stations. Site admin has been notified. Problem age: "
				. intval(Live::$diff / 3600) . " hours<br />$extraMessage", true);
		}
		return $html;
	}

	private static function getLastUpdateText() {
		$dateTimeStamp = Live::$unix;
		$summaryFile = DataSummarizer::summaryCachePath('rain', Site::BASE_YEAR);
		$dataFile = CACHE_ROOT . 'serialised_dat_new_rain.txt';
		$summaryStamp = is_file($summaryFile) ? filemtime($summaryFile)
			: (is_file($dataFile) ? filemtime($dataFile) : $dateTimeStamp);
		$timeStampBest = min($summaryStamp, $dateTimeStamp); // oldest
		if(self::$fileNum== 0) return ''; //blank for generic e.g. error pages
		return '<span class="updated-full">Last Full Update: '
			. date('d M Y, H:i ', $timeStampBest) . Date::$dst . '</span>'
			. '<span class="updated-short">Updated: '
			. date('d M y H:i', $timeStampBest) . '</span>';
	}

	private static function sidebarGroup($items) {
		// Pages that share a vartype selector — keep it when hopping Daily ↔ Monthly etc.
		$vartypePages = array('wxdataday', 'TablesDataMonth', 'RankDay', 'RankMonth', 'RankYear', 'RankPeriods', 'RankSpells');
		$vartype = isset($_GET['vartype']) ? (string)$_GET['vartype'] : '';
		if ($vartype !== '' && !preg_match('/^[a-z0-9]+$/i', $vartype)) {
			$vartype = '';
		}

		$html = "";
		foreach($items as $item) {
			$cond = (self::$fileNum== $item["num"]);
			$classes = $cond ? ["curr"] : [];

			if(isset($item["subhead"])) {
				$classes[] = "subhead-item";
				if($item["subhead"] === true) {
				} else {
					$html .= '<p class="subhead">'. $item["subhead"]. '</p>';
				}
			}

			$class = $classes ? ' class="'. implode(" ", $classes) . '"' : '';
			// Pages in this shell link relatively; root utilities use an absolute path.
			// An item may instead give an explicit "href" (e.g. an off-site link).
			if (isset($item["href"])) {
				$href = $item["href"];
			} else {
				$isV5 = file_exists(__DIR__ . '/' . $item["page"] . '.php');
				$href = ($isV5 ? '' : '/') . $item["page"] . '.php';
			}
			$keepVt = isset($item["page"]) && in_array($item["page"], $vartypePages, true);
			if ($keepVt && $vartype !== '') {
				$href .= '?vartype=' . rawurlencode($vartype);
			}
			$keepAttr = $keepVt ? ' data-keep-vartype="1"' : '';
			$html .= '<a href="'. $href . '"' . $class . $keepAttr . ' title="'. $item["text"]. '">'. $item["title"]. '</a>
			';
		}
		return $html;
	}

	/** One labelled navigation section. */
	private static function sidebarSection($id, $title, $items) {
		$html = '<div class="nav-section" data-section="' . htmlspecialchars($id) . '">';
		$html .= '<div class="nav-heading">' . $title . '</div>';
		$html .= '<div class="nav-section-body" id="nav-sec-' . htmlspecialchars($id) . '">';
		$html .= self::sidebarGroup($items);
		$html .= '</div></div>';
		return $html;
	}

	private static function navBar() {
		$lastPost = Date::mkdate(7,31,2026); //MUST KEEP UPDATED - latest blog post
		$lastAlbum = Date::mkdate(9,6,2017); //MUST KEEP UPDATED - latest album upload

		$newLength = (3 * 3600 * 24);
		$blog = 'Blog'. ( ((time() - $lastPost < $newLength)) ?
			' <sup title="Last post: '. date('jS M Y', $lastPost) . '" style="color:#382">new post</sup>' : '' );
		$photos = 'Photos'. ( ((time() - $lastAlbum < $newLength)) ?
			' <sup title="Last upload: '. date('jS M Y', $lastAlbum) . '" style="color:#382">new album</sup>' : '' );

		$items = [
			"main" => [
				[
					"title" => "Home",
					"text" => "Return to main page",
					"page" => "index",
					"num" => 1,
				],
				[
					"title" => "Webcam",
					"text" => "Live Webcam and Timelapses",
					"page" => "wx2",
					"num" => 2,
				],
				[
					"title" => "Graphs",
					"text" => "Latest Daily and Monthly Graphs &amp; Charts",
					"page" => "wx3",
					"num" => 3,
				],
				[
					"title" => "Forecast",
					"text" => "Local Forecasts and Latest Maps",
					"page" => "wx5",
					"num" => 5,
				],
				[
					"title" => "Astronomy",
					"text" => "Sun and Moon Data",
					"page" => "wx6",
					"num" => 6,
				],
				[
					"title" => "About",
					"text" => "About this Weather Station and Website",
					"page" => "wx8",
					"num" => 8,
				],
			],
			"detail" => [
				[
					"title" => "Rain",
					"text" => "Detailed Rain Data",
					"page" => "wx12",
					"num" => 12,
				],
				[
					"title" => "Sunshine",
					"text" => "Detailed Sunshine Data",
					"page" => "wx11",
					"num" => 11,
				],
				[
					"title" => "Temperature",
					"text" => "Detailed Temperature Data",
					"page" => "wx14",
					"num" => 14,
				],
				[
					"title" => "Wind",
					"text" => "Detailed Wind Data",
					"page" => "wx13",
					"num" => 13,
				],
				[
					"title" => "Humidity",
					"text" => "Detailed Humidity Data",
					"page" => "wx10",
					"num" => 10,
				],
				[
					"title" => "Pressure",
					"text" => "Detailed Pressure Data",
					"page" => "wx16",
					"num" => 16,
				],
				[
					"title" => "Climate",
					"text" => "Long-term climate averages",
					"page" => "wxaverages",
					"num" => 20,
				],
			],
			"historical" => [
				[
					"title" => "Daily",
					"text" => "Tables of daily data by weather variable",
					"page" => "wxdataday",
					"num" => 40,
					"subhead" => "Data Tables",
				],
				[
					"title" => "Monthly",
					"text" => "Tables of monthly data by weather variable",
					"page" => "TablesDataMonth",
					"num" => 40.1,
					"subhead" => true,
				],
				[
					"title" => "Daily",
					"text" => "Daily ranked data by weather variable",
					"page" => "RankDay",
					"num" => 41,
					"subhead" => "Rankings",
				],
				[
					"title" => "Monthly",
					"text" => "Monthly ranked data by weather variable",
					"page" => "RankMonth",
					"num" => 42,
					"subhead" => true,
				],
				[
					"title" => "Annual",
					"text" => "Annual ranked data by weather variable",
					"page" => "RankYear",
					"num" => 42.1,
					"subhead" => true,
				],
				[
					"title" => "Periods",
					"text" => "Ranked multi-day periods by weather variable",
					"page" => "RankPeriods",
					"num" => 42.2,
					"subhead" => true,
				],
				[
					"title" => "Spells",
					"text" => "Longest wet, dry and threshold spells",
					"page" => "RankSpells",
					"num" => 43,
					"subhead" => true,
				],
				[
					"title" => "Daily",
					"text" => "Daily detail reports",
					"page" => "wxhistday",
					"num" => 85,
					"subhead" => "Reports",
				],
				[
					"title" => "Monthly",
					"text" => "Monthly detail reports",
					"page" => "wxhistmonth",
					"num" => 86,
					"subhead" => true,
				],
				[
					"title" => "Annual",
					"text" => "Narrative annual weather summaries",
					"page" => "wxhistyear",
					"num" => 87,
					"subhead" => true,
				],
				[
					"title" => "Charts",
					"text" => "In-depth historical data charts",
					"page" => "charts",
					"num" => 32,
					"subhead" => "Charts",
				],
				[
					"title" => "Daily Graphs",
					"text" => "Daily historical per-minute graphs",
					"page" => "graphviewer",
					"num" => 31,
					"subhead" => true,
				],
			],
			"other" => [
				[
					"title" => "Nearby",
					"text" => "Weather nearby: Hampstead compared with other London stations",
					"page" => "nearby",
					"num" => 97,
				],
				[
					"title" => $photos,
					"text" => "My Weather Photography",
					"page" => "wx7",
					"num" => 7,
				],
				[
					"title" => $blog,
					"text" => "Website and weather station blog and news",
					"page" => "news",
					"num" => 96,
				],
				[
					"title" => "System",
					"text" => "System Status and Miscellaneous",
					"page" => "wx15",
					"num" => 15,
				],
				[
					"title" => "External",
					"text" => "My Site on the Web and Useful Weather Links",
					"page" => "wx9",
					"num" => 9,
				],
				[
					"title" => "Lab",
					"text" => "Experimental pages on the nw3weather lab",
					"href" => "https://lab.nw3weather.co.uk/",
					"num" => 0,
				],
			]
		];
		$html = self::sidebarSection('main', 'Main', $items['main']);
		$html .= self::sidebarSection('detail', 'Detailed Data', $items['detail']);
		$html .= self::sidebarSection('historical', 'Historical Data', $items['historical']);
		$html .= self::sidebarSection('other', 'Other', $items['other']);
		return $html;
	}

	private static function getUnitsNav() {
		$html = "";
		// A GET form replaces the query string, so carry the current page's
		// parameters through and stay on the same view after switching units.
		foreach ($_GET as $k => $v) {
			if ($k === 'unit' || $k === 'aqunit' || is_array($v)) { continue; }
			$html .= '<input type="hidden" name="' . htmlspecialchars($k, ENT_QUOTES)
				. '" value="' . htmlspecialchars($v, ENT_QUOTES) . '" />';
		}
		$html .= '<label class="unit-option' . (self::$units === UNIT_US ? ' active' : '') . '"><input name="unit" type="radio" value="US" onclick="this.form.submit();"';
		if (self::$units === UNIT_US) {
			$html .= ' checked="checked"';
		}
		$html .= ' />Imperial</label>
			<label class="unit-option' . (self::$units === UNIT_UK ? ' active' : '') . '"><input name="unit" type="radio" value="UK" onclick="this.form.submit();"';
		if (self::$units === UNIT_UK) {
			$html .= ' checked="checked"';
		}
		$html .= ' />UK</label>
			<label class="unit-option' . (self::$units === UNIT_EU ? ' active' : '') . '"><input name="unit" type="radio" value="EU" onclick="this.form.submit();"';
		if (self::$units === UNIT_EU) {
			$html .= ' checked="checked"';
		}
		$html .= ' />Metric</label>
			<noscript><input type="submit" value="Go" /></noscript>';
		return $html;
	}

	/** Effective air-quality display mode ('pm', 'aqi' or 'daqi'). */
	public static function aqUnits() {
		if (in_array(self::$aqUnits, array('pm', 'aqi', 'daqi'), true)) { return self::$aqUnits; }
		return (self::$units === UNIT_US) ? 'aqi' : 'pm';
	}

	/**
	 * Reads the air-quality choice from ?aqunit= or the SetAqUnits cookie.
	 * @param bool $save persist a ?aqunit= choice in the cookie
	 */
	public static function resolveAqUnits($save = false) {
		$pref = isset($_COOKIE['SetAqUnits']) ? (string)$_COOKIE['SetAqUnits'] : '';
		if (isset($_GET['aqunit']) && is_string($_GET['aqunit'])) {
			$pref = $_GET['aqunit'];
			if ($save && in_array($pref, array('pm', 'aqi', 'daqi'), true)) {
				setcookie('SetAqUnits', $pref, time() + self::$cookieLifeSecs);
			}
		}
		self::$aqUnits = in_array($pref, array('pm', 'aqi', 'daqi'), true) ? $pref : null;
	}

	private static function getAqUnitsNav() {
		$html = '';
		foreach ($_GET as $k => $v) {
			if ($k === 'unit' || $k === 'aqunit' || is_array($v)) { continue; }
			$html .= '<input type="hidden" name="' . htmlspecialchars($k, ENT_QUOTES)
				. '" value="' . htmlspecialchars($v, ENT_QUOTES) . '" />';
		}
		$cur = self::aqUnits();
		$opts = array('pm' => array('PM2.5', 'PM2.5 concentration (&micro;g/m&sup3;)'),
			'aqi' => array('AQI', 'US EPA Air Quality Index'), 'daqi' => array('DAQI', 'UK Daily Air Quality Index (1-10)'));
		foreach ($opts as $val => $o) {
			$on = ($val === $cur);
			$html .= '<label class="unit-option' . ($on ? ' active' : '') . '" title="' . $o[1] . '">'
				. '<input name="aqunit" type="radio" value="' . $val . '" onclick="this.form.submit();"'
				. ($on ? ' checked="checked"' : '') . ' />' . $o[0] . '</label>';
		}
		return $html . '<noscript><input type="submit" value="Go" /></noscript>';
	}

	/**
	 * Returns a full-width padded divison
	 * @param String $message message to show
	 * @param bool $isWarning [=true] set false to show the info-style instead of the default red warning-style
	 */
	public static function getStatusDiv($message, $isWarning = true) {
		$messageType = $isWarning ? 'warning' : 'info';
		return "<div class='statusBox $messageType'>$message</div>";
	}

	/**
	* Logger for http-based requests. Line includes: date-time, custom content, requestURL, ip, userAgent
	* @param string $txtname name of file in the Logs directory to append
	* @param string $content the custom logging var
	*/
   public static function log_events($txtname, $content = "") {
	   if(strlen($content) > 0) {
		   $content .= "\t";
	   }

	   $fil = fopen(ROOT.'Logs/'.$txtname, "a");
	   if($fil === false) {
		   return; // log not writable: skip rather than fail the page
	   }
	   fwrite( $fil, date("H:i:s d/m/Y") . "\t" . $content .
		   Util::str_subpad( filter_input(INPUT_SERVER, "REQUEST_URI", FILTER_SANITIZE_URL), 100 ) .
		   Util::str_subpad(filter_input(INPUT_SERVER, "HTTP_REFERER", FILTER_SANITIZE_URL), 120) .
		   str_pad(self::$ip, 16) .
		   str_replace(array("\r", "\n"), ' ', (string)self::$browser) .
		   "\r\n" );
	   fclose($fil);
   }



	/**
	 * Gate HTML fragment endpoints used by NW3_reportSel XHR.
	 * Requires X-Requested-With: NW3 and a same-host Origin or Referer.
	 */
	public static function requireNw3Ajax() {
		$xrw = isset($_SERVER['HTTP_X_REQUESTED_WITH']) ? $_SERVER['HTTP_X_REQUESTED_WITH'] : '';
		$host = isset($_SERVER['HTTP_HOST']) ? strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'])) : '';
		$from = '';
		if (!empty($_SERVER['HTTP_ORIGIN'])) {
			$from = $_SERVER['HTTP_ORIGIN'];
		} elseif (!empty($_SERVER['HTTP_REFERER'])) {
			$from = $_SERVER['HTTP_REFERER'];
		}
		$fromHost = ($from !== '') ? strtolower((string)parse_url($from, PHP_URL_HOST)) : '';
		if (strcasecmp($xrw, 'NW3') !== 0 || $host === '' || $fromHost === '' || $fromHost !== $host) {
			http_response_code(403);
			header('Content-Type: text/plain; charset=utf-8');
			header('Cache-Control: no-store');
			echo 'Forbidden';
			exit;
		}
	}

   public static function quick_log($txtname, $content, $threshold = false) {
	   file_put_contents( ROOT.'Logs/'.$txtname, date("H:i:s d/m/Y") .
		   "\t" . $content . "\r\n", FILE_APPEND );

	   if($threshold !== false && (int)$content > $threshold) {
		   $mailBuffer[self::$mailBufferCount]['file'] = $txtname;
		   $mailBuffer[self::$mailBufferCount]['content'] = $content;
		   self::$mailBufferCount++;
	   }
   }
   public static function fileLog($txtname, $content, $isCron = false, $threshold = false) {
	   $extras = $isCron ? "" :
		   str_pad(self::$pageName, 20) . str_pad("User: ". self::$ip, 20) . '\t'.self::$browser;

	   file_put_contents( ROOT.'Logs/'.$txtname, date("H:i:s d/m/Y") ."\t". $content .
		   $extras . "\r\n", FILE_APPEND );

	   if($threshold && (int)$content > $threshold) {
		   $mailBuffer[self::$mailBufferCount]['file'] = $txtname;
		   $mailBuffer[self::$mailBufferCount]['content'] = $content;
		   self::$mailBufferCount++;
	   }
   }

	public static function server_mail($txtname, $content) {
		mail("alerts@nw3weather.co.uk","Logging threshold breached by " . $txtname, $content);
	}

	private static function start_session() {
		// Block excessive curler
		$curlers = array("35.176.125.39", "92.237.11.251", "71.187.230.231");
		if(in_array(self::$ip, $curlers) && strpos(self::$browser, "urllib") !== false) {
			http_response_code(429);
			die("Too many requests. IP temporarily blocked. Please reduce the request rate to under 6 per hour. Email blr@nw3weather.co.uk to appeal. Thank you");
		}
		if (!isset($_SESSION)) {
			session_start();
			if (!array_key_exists("count", $_SESSION)) {
				$_SESSION['count'] = [];
			}
		}
		//CSS setting getter/saver
		if (isset($_GET['css'])) {
			self::$styleSheet = $_GET['css'];
			setcookie("css", self::$styleSheet, time() + self::$cookieLifeSecs);
		} elseif (isset($_COOKIE['css'])) {
			self::$styleSheet = $_COOKIE['css'];
		} else {
			self::$styleSheet = 'mainstyle_v5';
		}

		// Unit setting getter/saver. setcookie() does not populate $_COOKIE, so the
		// new choice has to be read from the query string to apply on this request.
		$unitPref = isset($_COOKIE['SetUnits']) ? $_COOKIE['SetUnits'] : '';
		if (isset($_GET['unit'])) {
			$unitPref = nw3_sanitize_string(isset($_GET["unit"]) ? $_GET["unit"] : null);
			setcookie("SetUnits", $unitPref, time() + self::$cookieLifeSecs);
		}
		if ($unitPref == 'US') {
			self::$units = UNIT_US;
		} elseif ($unitPref == 'UK') {
			self::$units = UNIT_UK;
		} elseif ($unitPref == 'EU') {
			self::$units = UNIT_EU;
		}
		self::resolveAqUnits(true);
		//Auto-update setting getter/saver
		$updatePref = isset($_COOKIE['SetUpdate']) ? $_COOKIE['SetUpdate'] : '';
		if (isset($_GET['update'])) {
			$updatePref = ($_GET['update'] === 'on') ? "on" : "off";
			setcookie("SetUpdate", $updatePref, time() + self::$cookieLifeSecs);
		}
		if ($updatePref === 'on') {
			self::$auto = true;
		}
		// Me setting getter/saver (stops analytics and provides more debugging)
		if (isset($_GET['blr'])) {
			setcookie("me", true, time() + self::$cookieLifeSecs * 10);
		}
		if (isset($_GET['noblr'])) {
			setcookie("me", false, time() + self::$cookieLifeSecs);
		}
		if(isset($_COOKIE['me']) && $_COOKIE['me'] == true) {
			self::$me = true;
		}
		//Session setters
		if (isset($_GET['year'])) {
			self::$syr = (int)$_GET['year'];
			$_SESSION['year'] = (self::$syr >= 1871 && self::$syr <= Date::$dyear) ? self::$syr : Date::$dyear;
		}
		if (isset($_GET['month'])) {
			self::$smo = (int)$_GET['month'];
			$_SESSION['month'] = (self::$smo >= 0 && self::$smo <= 12) ? self::$smo : 0;
		}
		if (isset($_GET['vartype'])) {
			$_SESSION['vartype'] = $_GET['vartype'];
		}
		if (isset($_GET['rankLimit'])) {
			$_SESSION['rankLimit'] = (int)$_GET['rankLimit'];
		}
		if (isset($_GET['start_year_rep'])) {
			$_SESSION['start_year_rep'] = (int)$_GET['start_year_rep'];
		}
	}

	private static function check_bots() {
		$find_bot = array('bot', 'crawl', 'wise', 'search', 'validator', 'lipperhey', 'spider', 'http', 'java', 'www');
		for($i = 0; $i < count($find_bot); $i++) {
			if( strpos( strtolower(self::$browser), $find_bot[$i] ) !== false ) {
				self::$isBot = true;
				break;
			}
		}
		self::$isBot |= (strlen(self::$browser) === 0);
		if(strpos(self::$browser, 'Ezooms') !== false) {
			die('bad bot');
		}
	}
}

class DataPage extends Page {
	/**
	 * Builds a query string from the current data-page selectors, overriding one
	 * key. Reads live values from $_GET so it has no dependency on page globals.
	 * @param string $key the parameter to override
	 * @param mixed $val its new value
	 * @param array $defaults optional default values for any absent parameter
	 * @return string a query string beginning with '&'
	 */
	static function buildSlug($key, $val, $defaults = []) {
		$keys = ["vartype", "year", "month", "summary_type", "start_year_rep", "rankLimit", "spell_dir", "threshold", "period", "no_overlap", "span"];
		$slug = "";
		foreach ($keys as $k) {
			if($k === $key) {
				$v = $val;
			} elseif(isset($_GET[$k])) {
				$v = $_GET[$k];
			} elseif(array_key_exists($k, $defaults)) {
				$v = $defaults[$k];
			} else {
				continue;
			}
			$slug .= "&$k=" . urlencode($v);
		}
		return $slug;
	}

}

Page::registerServerTiming();

?>