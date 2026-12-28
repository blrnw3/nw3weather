<?php
/**
 * Homepage "Weather nearby" card: current temperature, today's lo–hi and today's
 * rain at this station and nearby official London sites.
 *
 * Observations are fetched by cron (Nearby::refresh) into cache/v5/nearby.json.
 * Page views only read that file — they never call third-party APIs.
 */

class Nearby {
	const CACHE_FILE = 'nearby.json';
	const USER_AGENT = 'nw3weather.co.uk/v5 (https://nw3weather.co.uk; bmr@nw3weather.co.uk)';
	const TIMEOUT = 8;
	const STALE_MAX = 10800; // 3 hours: keep last-good after a failed fetch
	const HILO_COVER_HOUR = 6; // local hour; range omitted until a sample exists at or before this

	const IEM_CURRENT = 'https://mesonet.agron.iastate.edu/json/current.py';
	const IEM_NETWORK = 'GB__ASOS';
	const IEM_SITE = 'https://mesonet.agron.iastate.edu/sites/site.php';
	const AW_METAR = 'https://aviationweather.gov/api/data/metar';
	const OGIMET_SYNOP = 'https://www.ogimet.com/cgi-bin/getsynop';
	const OGIMET_PAGE = 'https://www.ogimet.com/cgi-bin/gsynres';

	/** Official / airport stations (this station is added at render time from live data). */
	public static function catalog() {
		return array(
			'stjames' => array(
				'id' => 'stjames',
				'name' => "St James's Park",
				'lat' => 51.5045,
				'lon' => -0.1294,
				'elev_m' => 5,
				'elev_source' => 'published',
				'url' => self::OGIMET_PAGE . '?lang=en&ind=03770',
				'sources' => array('synop' => '03770'),
			),
			'heathrow' => array(
				'id' => 'heathrow',
				'name' => 'Heathrow',
				'lat' => 51.477,
				'lon' => -0.461,
				'elev_m' => 26,
				'elev_source' => 'published',
				'url' => self::IEM_SITE . '?network=GB__ASOS&station=EGLL',
				'sources' => array('iem' => 'EGLL', 'synop' => '03772'),
			),
			'northolt' => array(
				'id' => 'northolt',
				'name' => 'Northolt',
				'lat' => 51.549,
				'lon' => -0.417,
				'elev_m' => 33,
				'elev_source' => 'published',
				'url' => self::IEM_SITE . '?network=GB__ASOS&station=EGWU',
				'sources' => array('iem' => 'EGWU', 'synop' => '03672'),
			),
		);
	}

	public static function cachePath() {
		return V5_CACHE_ROOT . self::CACHE_FILE;
	}

	public static function haversineKm($lat, $lon) {
		$r = 6371.0;
		$p1 = deg2rad(Site::LATITUDE);
		$l1 = deg2rad(Site::LONGITUDE);
		$p2 = deg2rad($lat);
		$l2 = deg2rad($lon);
		$a = sin(($p2 - $p1) / 2) * sin(($p2 - $p1) / 2)
			+ cos($p1) * cos($p2) * sin(($l2 - $l1) / 2) * sin(($l2 - $l1) / 2);
		return round(2 * $r * asin(sqrt($a)), 1);
	}

	public static function httpGet($url, $accept = null) {
		// Prefer cURL: some PHP builds (including local php83) fail HTTPS
		// file_get_contents even when allow_url_fopen is on. Production cron
		// already uses cURL for some fetches (see getXml in cron_main.php).
		if (function_exists('curl_init')) {
			$headers = array('User-Agent: ' . self::USER_AGENT);
			if ($accept) {
				$headers[] = 'Accept: ' . $accept;
			}
			$ch = curl_init($url);
			curl_setopt_array($ch, array(
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_TIMEOUT => self::TIMEOUT,
				CURLOPT_CONNECTTIMEOUT => self::TIMEOUT,
				CURLOPT_HTTPHEADER => $headers,
				CURLOPT_FOLLOWLOCATION => true,
			));
			$raw = curl_exec($ch);
			$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
			curl_close($ch);
			if ($raw !== false && $raw !== '' && $code >= 200 && $code < 300) {
				return $raw;
			}
			return null;
		}
		$headers = "User-Agent: " . self::USER_AGENT . "\r\n";
		if ($accept) {
			$headers .= "Accept: $accept\r\n";
		}
		$ctx = stream_context_create(array(
			'http' => array(
				'header' => $headers,
				'timeout' => self::TIMEOUT,
				'ignore_errors' => true,
			),
			'https' => array(
				'header' => $headers,
				'timeout' => self::TIMEOUT,
				'ignore_errors' => true,
			),
		));
		$raw = @file_get_contents($url, false, $ctx);
		if ($raw === false || $raw === '') {
			return null;
		}
		return $raw;
	}

	public static function httpJson($url) {
		$raw = self::httpGet($url, 'application/json');
		if ($raw === null) {
			return null;
		}
		$data = json_decode($raw, true);
		return is_array($data) ? $data : null;
	}

	private static function fToC($f) {
		if ($f === null || $f === '') {
			return null;
		}
		return round((((float)$f) - 32.0) * 5.0 / 9.0, 1);
	}

	private static function inToMm($inches) {
		if ($inches === null || $inches === '') {
			return null;
		}
		return round(((float)$inches) * 25.4, 1);
	}

	private static function num($val) {
		if ($val === null || $val === '' || $val === false) {
			return null;
		}
		if (is_numeric($val)) {
			return (float)$val;
		}
		return null;
	}

	/** Parse an observation time to a UTC unix timestamp, or null. */
	private static function ts($isoOrUnix) {
		if ($isoOrUnix === null || $isoOrUnix === '') {
			return null;
		}
		if (is_numeric($isoOrUnix)) {
			$n = (float)$isoOrUnix;
			if ($n > 1e12) {
				$n = $n / 1000.0;
			}
			return ((int)$n > 0) ? (int)$n : null;
		}
		$t = strtotime($isoOrUnix);
		return ($t !== false) ? $t : null;
	}

	private static function isoZ($ts) {
		if (!$ts) {
			return null;
		}
		return gmdate('Y-m-d\TH:i:s\Z', $ts);
	}

	/**
	 * Empty / unavailable station record (catalog metadata only).
	 */
	public static function baseRecord($st) {
		return array(
			'id' => $st['id'],
			'name' => $st['name'],
			'url' => $st['url'],
			'lat' => $st['lat'],
			'lon' => $st['lon'],
			'elev_m' => isset($st['elev_m']) ? $st['elev_m'] : null,
			'elev_source' => isset($st['elev_source']) ? $st['elev_source'] : null,
			'dist_km' => self::haversineKm($st['lat'], $st['lon']),
			'temp_c' => null,
			'temp_min_c' => null,
			'temp_max_c' => null,
			'rain_today_mm' => null,
			'observed_at' => null,
			'available' => false,
			'fetched_at' => null,
			'source' => null,
		);
	}

	public static function parseIemCurrent($data) {
		if (!is_array($data) || empty($data['last_ob']) || !is_array($data['last_ob'])) {
			return null;
		}
		$ob = $data['last_ob'];
		$temp = self::fToC(isset($ob['airtemp[F]']) ? $ob['airtemp[F]'] : null);
		$min = self::fToC(isset($ob['min_dayairtemp[F]']) ? $ob['min_dayairtemp[F]'] : null);
		$max = self::fToC(isset($ob['max_dayairtemp[F]']) ? $ob['max_dayairtemp[F]'] : null);
		$rain = self::inToMm(isset($ob['precip_today[in]']) ? $ob['precip_today[in]'] : null);
		$ts = self::ts(isset($ob['utc_valid']) ? $ob['utc_valid'] : null);
		if ($temp === null && $rain === null && $min === null && $max === null) {
			return null;
		}
		return array(
			'temp_c' => $temp,
			'temp_min_c' => $min,
			'temp_max_c' => $max,
			'rain_today_mm' => $rain,
			'observed_at' => self::isoZ($ts),
			'source' => 'iem',
		);
	}

	public static function parseAviation($obs) {
		if (!is_array($obs)) {
			return null;
		}
		$temp = self::num(isset($obs['temp']) ? $obs['temp'] : null);
		$ts = self::ts(isset($obs['obsTime']) ? $obs['obsTime'] : (isset($obs['reportTime']) ? $obs['reportTime'] : null));
		if ($temp === null) {
			return null;
		}
		return array(
			'temp_c' => round($temp, 1),
			'temp_min_c' => null,
			'temp_max_c' => null,
			'rain_today_mm' => null,
			'observed_at' => self::isoZ($ts),
			'source' => 'aviationweather',
		);
	}

	/**
	 * Decode a SYNOP dry-bulb from section 1 group 1sTTT (°C).
	 */
	public static function synopTempC($raw) {
		if (!is_string($raw) || $raw === '') {
			return null;
		}
		// Section 1 only: section 3 1sTxTxTx is a 12-hour maximum, not the dry bulb.
		$sec1 = $raw;
		$pos = strpos($raw, ' 333');
		if ($pos !== false) {
			$sec1 = substr($raw, 0, $pos);
		}
		// Drop AAXX YYGGiw so that e.g. 11234 is not treated as a station/temp group.
		$sec1 = preg_replace('/\bAAXX\s+\d{4}[0-9\/]\s+/', '', $sec1, 1);
		// Whitespace tokens:  does not match before groups that start with '/'.
		$g = array();
		foreach (preg_split('/\s+/', trim($sec1)) as $tok) {
			$tok = rtrim($tok, '=');
			if (preg_match('/^[0-9\/]{5}$/', $tok)) {
				$g[] = $tok;
			}
		}
		if (!$g) {
			return null;
		}
		$i = 0;
		// IIiii, irIxhVV, Nddff (Nddff can start with 1 and is not 1sTTT), optional 00fff.
		if ($i < count($g) && preg_match('/^\d{5}$/', $g[$i])) {
			$i++;
		}
		if ($i < count($g)) {
			$i++;
		}
		if ($i < count($g)) {
			$i++;
		}
		if ($i < count($g) && preg_match('/^00\d{3}$/', $g[$i])) {
			$i++;
		}
		for (; $i < count($g); $i++) {
			if (!preg_match('/^1([01])(\d{3})$/', $g[$i], $tm)) {
				continue;
			}
			$val = ((int)$tm[2]) / 10.0;
			if ($tm[1] === '1') {
				$val = -$val;
			}
			return $val;
		}
		return null;
	}

	/**
	 * Parse an Ogimet getsynop CSV blob for one WMO block into a list of
	 * array(ts, temp_c, raw) covering the requested period.
	 */
	public static function parseOgimetSynop($text, $block) {
		$out = array();
		if (!is_string($text) || $text === '') {
			return $out;
		}
		foreach (preg_split('/\r\n|\r|\n/', $text) as $line) {
			$line = trim($line);
			if ($line === '' || $line[0] === '<') {
				continue;
			}
			$parts = explode(',', $line, 7);
			if (count($parts) < 7) {
				continue;
			}
			if (trim($parts[0]) !== (string)$block) {
				continue;
			}
			$y = (int)$parts[1];
			$mo = (int)$parts[2];
			$d = (int)$parts[3];
			$h = (int)$parts[4];
			$mi = (int)$parts[5];
			$raw = $parts[6];
			if ($y < 2000 || $mo < 1) {
				continue;
			}
			$ts = gmmktime($h, $mi, 0, $mo, $d, $y);
			if ($ts === false) {
				continue;
			}
			$temp = self::synopTempC($raw);
			$out[] = array('ts' => $ts, 'temp_c' => $temp, 'raw' => $raw);
		}
		return $out;
	}

	/**
	 * Build an observation from today's (Europe/London) SYNOP samples:
	 * latest temperature, lo–hi from the day's temps once a sample exists
	 * at or before 06:00 local, and rain since 00:00 local from 6RRRtR groups.
	 */
	/** WMO 3590: RRR in 6RRRtR → mm (990 = trace). */
	public static function synopRrrMm($rrr) {
		$n = (int)$rrr;
		if ($n === 990) {
			return 0.0;
		}
		if ($n >= 991 && $n <= 999) {
			return ($n - 990) / 10.0;
		}
		if ($n >= 0 && $n <= 989) {
			return (float)$n;
		}
		return null;
	}

	/** WMO 4019: tR in 6RRRtR → period length in hours. */
	public static function synopTrHours($tr) {
		$map = array(1 => 6, 2 => 12, 3 => 18, 4 => 24, 5 => 1, 6 => 2, 7 => 3, 8 => 9, 9 => 15);
		$k = (int)$tr;
		return isset($map[$k]) ? $map[$k] : null;
	}

	/**
	 * All 6RRRtR groups in a SYNOP message (sections 1, 3 and 5).
	 * Each item is array(hours, mm).
	 */
	public static function parseSynopRainGroups($raw) {
		$out = array();
		if (!is_string($raw) || $raw === '') {
			return $out;
		}
		if (!preg_match_all('/\b6(\d{3})(\d)\b/', $raw, $m, PREG_SET_ORDER)) {
			return $out;
		}
		foreach ($m as $g) {
			$mm = self::synopRrrMm($g[1]);
			$hrs = self::synopTrHours($g[2]);
			if ($mm === null || $hrs === null) {
				continue;
			}
			$out[] = array('hours' => $hrs, 'mm' => $mm);
		}
		return $out;
	}

	private static function synopPeriodMm($periods, $endTs, $hours) {
		foreach ($periods as $p) {
			if ((int)$p['hours'] === (int)$hours && abs((int)$p['end'] - (int)$endTs) <= 300) {
				return $p['mm'];
			}
		}
		return null;
	}

	/** 6-hour amount ending at $endTs, or null if it cannot be derived cleanly. */
	private static function synopSixHourMm($periods, $h1, $endTs) {
		$direct = self::synopPeriodMm($periods, $endTs, 6);
		if ($direct !== null) {
			return $direct;
		}
		$h12 = self::synopPeriodMm($periods, $endTs, 12);
		$prev6 = self::synopPeriodMm($periods, $endTs - 6 * 3600, 6);
		if ($h12 !== null && $prev6 !== null) {
			return max(0.0, $h12 - $prev6);
		}
		$sum = 0.0;
		for ($t = $endTs - 5 * 3600; $t <= $endTs; $t += 3600) {
			if (!isset($h1[$t])) {
				return null;
			}
			$sum += $h1[$t];
		}
		return $sum;
	}

	/**
	 * Rain since 00:00 Europe/London, not the 09–09 climate day.
	 * Prefers a complete series of 1-hour (tR=5) groups; falls back to
	 * 6-hour main-hour totals (or 12h minus the preceding 6h) plus leftover hours.
	 * Only :00 UTC SYNOP reports are used (airport 10-minute AAXX are ignored).
	 */
	public static function synopRainToday($samples, $startTs, $nowTs) {
		$periods = array();
		$h1 = array();
		foreach ($samples as $s) {
			$ts = (int)$s['ts'];
			if (($ts % 3600) !== 0) {
				continue;
			}
			foreach (self::parseSynopRainGroups(isset($s['raw']) ? $s['raw'] : '') as $g) {
				$periods[] = array(
					'start' => $ts - $g['hours'] * 3600,
					'end' => $ts,
					'hours' => $g['hours'],
					'mm' => $g['mm'],
				);
				if ((int)$g['hours'] === 1) {
					$h1[$ts] = $g['mm'];
				}
			}
		}
		if (!$periods) {
			return null;
		}

		$last1 = null;
		foreach ($h1 as $ts => $mm) {
			if ($ts > $startTs && $ts <= $nowTs + 600) {
				if ($last1 === null || $ts > $last1) {
					$last1 = $ts;
				}
			}
		}
		if ($last1) {
			$missing = false;
			$sum = 0.0;
			for ($t = $startTs + 3600; $t <= $last1; $t += 3600) {
				if (!isset($h1[$t])) {
					$missing = true;
					break;
				}
				$sum += $h1[$t];
			}
			if (!$missing) {
				return round($sum, 1);
			}
		}

		// UTC-aligned 6h blocks that lie entirely after local midnight, then leftover 1h.
		$total = 0.0;
		$cursor = $startTs;
		// 6h SYNOP blocks end at 00/06/12/18 UTC. Keep those whose period starts at/after local midnight.
		$ends = array();
		for ($t = $startTs - ($startTs % (6 * 3600)) + 6 * 3600; $t <= $nowTs + 600; $t += 6 * 3600) {
			if (($t - 6 * 3600) >= $startTs - 1) {
				$ends[] = $t;
			}
		}
		foreach ($ends as $endTs) {
			$mm = self::synopSixHourMm($periods, $h1, $endTs);
			if ($mm === null) {
				return null;
			}
			$total += $mm;
			$cursor = $endTs;
		}
		if ($last1 && $last1 > $cursor) {
			for ($t = $cursor + 3600; $t <= $last1; $t += 3600) {
				if (!isset($h1[$t])) {
					return null;
				}
				$total += $h1[$t];
			}
		} elseif (!$ends && $last1 === null) {
			return null;
		}
		return round($total, 1);
	}

	public static function summariseSynop($samples, $nowTs = null) {
		if (!$samples) {
			return null;
		}
		$tz = new DateTimeZone('Europe/London');
		$now = new DateTime('@' . ($nowTs ? $nowTs : time()));
		$now->setTimezone($tz);
		$dayStart = clone $now;
		$dayStart->setTime(0, 0, 0);
		$coverEnd = clone $dayStart;
		$coverEnd->setTime(self::HILO_COVER_HOUR, 0, 0);
		$coverTs = $coverEnd->getTimestamp();
		$startTs = $dayStart->getTimestamp();

		$today = array();
		foreach ($samples as $s) {
			if ($s['ts'] >= $startTs && $s['ts'] <= $now->getTimestamp() + 600) {
				$today[] = $s;
			}
		}
		if (!$today) {
			return null;
		}
		$latest = $today[0];
		foreach ($today as $s) {
			if ($s['ts'] >= $latest['ts']) {
				$latest = $s;
			}
		}
		$temps = array();
		$hasCover = false;
		foreach ($today as $s) {
			if ($s['temp_c'] === null) {
				continue;
			}
			$temps[] = $s['temp_c'];
			if ($s['ts'] <= $coverTs) {
				$hasCover = true;
			}
		}
		$min = $max = null;
		if ($hasCover && $temps) {
			$min = min($temps);
			$max = max($temps);
		}
		if ($latest['temp_c'] === null && $min === null) {
			return null;
		}
		return array(
			'temp_c' => $latest['temp_c'],
			'temp_min_c' => $min,
			'temp_max_c' => $max,
			'rain_today_mm' => self::synopRainToday($samples, $startTs, $now->getTimestamp()),
			'observed_at' => self::isoZ($latest['ts']),
			'source' => 'ogimet-synop',
		);
	}


	private static function mergeObs($rec, $obs) {
		if (!$obs) {
			return $rec;
		}
		foreach (array('temp_c', 'temp_min_c', 'temp_max_c', 'rain_today_mm', 'observed_at', 'source') as $k) {
			if (isset($obs[$k]) && $obs[$k] !== null) {
				$rec[$k] = $obs[$k];
			}
		}
		$rec['available'] = ($rec['temp_c'] !== null || $rec['rain_today_mm'] !== null);
		$rec['fetched_at'] = time();
		return $rec;
	}

	private static function fetchIem($icao) {
		$url = self::IEM_CURRENT . '?station=' . rawurlencode($icao) . '&network=' . self::IEM_NETWORK;
		return self::parseIemCurrent(self::httpJson($url));
	}

	private static function fetchAviationMap($icaos) {
		$url = self::AW_METAR . '?ids=' . rawurlencode(implode(',', $icaos)) . '&format=json';
		$data = self::httpJson($url);
		$map = array();
		if (is_array($data)) {
			foreach ($data as $obs) {
				if (isset($obs['icaoId'])) {
					$map[$obs['icaoId']] = self::parseAviation($obs);
				}
			}
		}
		return $map;
	}

	private static function fetchSynop($block, $nowTs = null) {
		$now = $nowTs ? $nowTs : time();
		$begin = gmdate('YmdHi', $now - 36 * 3600);
		$end = gmdate('YmdHi', $now + 3600);
		$url = self::OGIMET_SYNOP . '?begin=' . $begin . '&end=' . $end . '&block=' . rawurlencode($block);
		$text = self::httpGet($url, 'text/plain');
		if ($text === null) {
			return null;
		}
		return self::summariseSynop(self::parseOgimetSynop($text, $block), $now);
	}


	/**
	 * Fetch all stations and write cache/v5/nearby.json.
	 * Never throws; one station failing does not blank the others.
	 * Successful values are kept; after a failed fetch a last-good copy
	 * is served for up to STALE_MAX seconds.
	 */
	public static function refresh() {
		$prev = self::readCache();
		$prevById = array();
		if ($prev && !empty($prev['stations'])) {
			foreach ($prev['stations'] as $s) {
				$prevById[$s['id']] = $s;
			}
		}

		$icaos = array();
		foreach (self::catalog() as $st) {
			if (!empty($st['sources']['iem'])) {
				$icaos[] = $st['sources']['iem'];
			}
		}
		$awMap = array();
		try {
			$awMap = self::fetchAviationMap($icaos);
		} catch (Exception $e) {
			$awMap = array();
		}

		$stations = array();
		foreach (self::catalog() as $id => $st) {
			$rec = self::baseRecord($st);
			$obs = null;
			try {
				if (!empty($st['sources']['iem'])) {
					$obs = self::fetchIem($st['sources']['iem']);
					if (!$obs && !empty($awMap[$st['sources']['iem']])) {
						$obs = $awMap[$st['sources']['iem']];
					}
				}
				// SYNOP fills St James current + lo–hi, and rain since midnight
				// local for any station that has a WMO block (airports included).
				if (!empty($st['sources']['synop'])) {
					$syn = self::fetchSynop($st['sources']['synop']);
					if ($syn) {
						if (!$obs) {
							$obs = $syn;
						} else {
							if ($obs['temp_c'] === null && $syn['temp_c'] !== null) {
								$obs['temp_c'] = $syn['temp_c'];
								$obs['observed_at'] = $syn['observed_at'];
							}
							if ($obs['temp_min_c'] === null && $syn['temp_min_c'] !== null) {
								$obs['temp_min_c'] = $syn['temp_min_c'];
								$obs['temp_max_c'] = $syn['temp_max_c'];
							}
							if ($obs['rain_today_mm'] === null && $syn['rain_today_mm'] !== null) {
								$obs['rain_today_mm'] = $syn['rain_today_mm'];
							}
						}
					}
				}
			} catch (Exception $e) {
				$obs = null;
			}

			if ($obs) {
				$rec = self::mergeObs($rec, $obs);
			} elseif (isset($prevById[$id]) && !empty($prevById[$id]['fetched_at'])
				&& (time() - (int)$prevById[$id]['fetched_at']) < self::STALE_MAX) {
				$rec = $prevById[$id];
			}
			$stations[] = $rec;
		}

		$payload = array(
			'updated_at' => self::isoZ(time()),
			'origin' => array(
				'lat' => Site::LATITUDE,
				'lon' => Site::LONGITUDE,
			),
			'stations' => $stations,
		);
		nw3_ensure_runtime_dirs();
		nw3_atomic_write(self::cachePath(), nw3_json_encode($payload));
		return $payload;
	}

	public static function readCache() {
		$path = self::cachePath();
		if (!is_file($path)) {
			return null;
		}
		$raw = @file_get_contents($path);
		if ($raw === false || $raw === '') {
			return null;
		}
		$data = json_decode($raw, true);
		return is_array($data) ? $data : null;
	}

	/** This station, from already-loaded live data (not the nearby cache). */
	public static function thisStation() {
		$NOW = isset(Live::$NOW) ? Live::$NOW : null;
		$min = null;
		$max = null;
		if (function_exists('nw3_live_get')) {
			$min = nw3_live_get($NOW, 'min', 'temp');
			$max = nw3_live_get($NOW, 'max', 'temp');
		} elseif (is_array($NOW)) {
			$min = isset($NOW['min']['temp']) ? $NOW['min']['temp'] : null;
			$max = isset($NOW['max']['temp']) ? $NOW['max']['temp'] : null;
		}
		$temp = isset(Live::$temp) ? Live::$temp : null;
		$rain = isset(Live::$rain) ? Live::$rain : null;
		$ts = isset(Live::$unix) ? Live::$unix : null;
		$has = ($temp !== null || $rain !== null);
		return array(
			'id' => 'nw3',
			'name' => 'Hampstead NW3',
			'url' => null,
			'lat' => Site::LATITUDE,
			'lon' => Site::LONGITUDE,
			'elev_m' => null,
			'elev_source' => null,
			'dist_km' => 0,
			'temp_c' => ($temp === null || $temp === '') ? null : (float)$temp,
			'temp_min_c' => ($min === null || $min === '') ? null : (float)$min,
			'temp_max_c' => ($max === null || $max === '') ? null : (float)$max,
			'rain_today_mm' => ($rain === null || $rain === '') ? null : (float)$rain,
			'observed_at' => self::isoZ($ts),
			'available' => $has,
			'fetched_at' => time(),
			'source' => 'live',
		);
	}

	public static function ageLabel($iso, $nowTs = null) {
		$ts = self::ts($iso);
		if (!$ts) {
			return null;
		}
		$sec = max(0, ($nowTs ? $nowTs : time()) - $ts);
		if ($sec < 45) {
			return 'just now';
		}
		if ($sec < 120) {
			return '1 min ago';
		}
		if ($sec < 3600) {
			return (string)round($sec / 60) . ' min ago';
		}
		if ($sec < 90 * 60) {
			return '1 h ago';
		}
		if ($sec < 36 * 3600) {
			return (string)round($sec / 3600) . ' h ago';
		}
		$dt = new DateTime('@' . $ts);
		$dt->setTimezone(new DateTimeZone('Europe/London'));
		return $dt->format('j M H:i');
	}

	public static function rows() {
		return array_values(self::pageStations(false));
	}

	public static function renderHomeCard($innerOnly = false, $showMore = true) {
		$rows = self::rows();
		$cache = self::readCache();
		$hasCache = ($cache && !empty($cache['stations']));
		if (!$innerOnly) {
			echo '<div class="wx-cards home-nearby" id="nearby-wrap">';
		}
		echo '<div class="wx-card wx-card-nearby" id="nearby-card">';
		echo '<div class="wx-card-head"><span class="wx-card-label">Weather nearby</span>'
			. ($showMore ? '<a class="nearby-more" href="' . self::PAGE_URL . '">More nearby &rarr;</a>' : '') . '</div>';
		if (!$hasCache) {
			echo '<p class="nearby-unavailable">Nearby observations have not been cached yet. They appear after the next scheduled cron refresh (every 10 minutes, via cron_main.php).</p>';
		} else {
			echo '<div class="nearby-table" id="nearby-stations">';
			echo '<div class="nearby-row nearby-head">';
			echo '<div></div><div>Temp</div><div>Lo–Hi</div><div>Rain today</div><div title="Temperature difference from Hampstead">vs NW3</div>';
			echo '</div>';
			$now = time();
			$nw3T = null;
			foreach ($rows as $s) {
				if (isset($s['id']) && $s['id'] === 'nw3') {
					$nw3T = self::rowTemp($s);
				}
			}
			foreach ($rows as $s) {
				self::renderRow($s, $now, $nw3T);
			}
			echo '</div>';
			echo '<p class="nearby-note">Airport temperatures from the Iowa Environmental Mesonet and NOAA Aviation Weather; St James’s Park and daily rainfall from Ogimet SYNOP; Islington and Potters Bar from APRS/CWOP amateur stations. “vs NW3” is each site’s current temperature minus Hampstead’s.' . ($showMore ? '<a href="' . self::PAGE_URL . '" style="white-space:nowrap">Map, charts and station details &rarr;</a>' : '') . '</p>';
		}
		echo '</div>'; // #nearby-card
		if (!$innerOnly) {
			echo '</div>'; // #nearby-wrap
		}
	}

	private static function renderRow($s, $now, $nw3T = null) {
		$stale = false;
		$ts = self::ts(isset($s['observed_at']) ? $s['observed_at'] : null);
		if ($ts && ($now - $ts) > 2 * 3600) {
			$stale = true;
		}
		$name = htmlspecialchars($s['name'], ENT_QUOTES);
		$url = isset($s['url']) ? $s['url'] : '';
		if ($url && preg_match('#^https://[^\s\'"<>\\\\]+$#i', $url)) {
			$nameHtml = '<a href="' . htmlspecialchars($url, ENT_QUOTES) . '" rel="noopener">' . $name . '</a>';
		} else {
			$nameHtml = $name;
		}
		$meta = array();
		if (!empty($s['id']) && $s['id'] === 'nw3') {
			$meta[] = htmlspecialchars('this station', ENT_QUOTES);
		} elseif (isset($s['dist_km']) && $s['dist_km'] !== null) {
			$meta[] = htmlspecialchars(number_format((float)$s['dist_km'], 1) . ' km', ENT_QUOTES);
		}
		$age = self::ageLabel(isset($s['observed_at']) ? $s['observed_at'] : null, $now);
		if ($age) {
			$obsIso = ($ts) ? self::isoZ($ts) : '';
			$meta[] = '<span class="nearby-age"'
				. ($obsIso ? ' data-observed-at="' . htmlspecialchars($obsIso, ENT_QUOTES) . '"' : '')
				. '>' . htmlspecialchars($age, ENT_QUOTES) . '</span>';
		}
		$sub = $meta ? implode(' · ', $meta) : '';
		$ageClass = $stale ? ' nearby-age-stale' : '';

		$sid = isset($s['id']) ? preg_replace('/[^a-zA-Z0-9_-]/', '', (string)$s['id']) : '';
		echo '<div class="nearby-row' . (empty($s['available']) ? ' nearby-missing' : '')
			. '"' . ($sid !== '' ? ' data-station="' . htmlspecialchars($sid, ENT_QUOTES) . '"' : '') . '>';
		echo '<div class="nearby-name"><div class="nearby-title">' . $nameHtml . '</div>';
		if ($sub) {
			echo '<div class="nearby-meta' . $ageClass . '">' . $sub . '</div>';
		}
		echo '</div>';
		if (empty($s['available'])) {
			echo '<div class="nearby-nodata">no recent data</div>';
		} else {
			$temp = ($s['temp_c'] === null) ? '–' : Wx::conv($s['temp_c'], Wx::Temperature);
			$lo = $s['temp_min_c'];
			$hi = $s['temp_max_c'];
			if ($lo === null && $hi === null) {
				$hilo = '–';
			} else {
				$hilo = Wx::conv($lo, Wx::Temperature, false) . '–' . Wx::conv($hi, Wx::Temperature, false);
			}
			$rain = ($s['rain_today_mm'] === null) ? '–' : Wx::conv($s['rain_today_mm'], Wx::Rain);
			$t = self::rowTemp($s);
			$isNw3 = (!empty($s['id']) && $s['id'] === 'nw3');
			$diff = (!$isNw3 && $t !== null && $nw3T !== null) ? ($t - $nw3T) : null;
			echo '<div class="nearby-temp">' . $temp . '</div>';
			echo '<div class="nearby-hilo">' . $hilo . '</div>';
			echo '<div class="nearby-rain">' . $rain . '</div>';
			echo '<div class="nearby-vs">' . ($isNw3 ? '<span class="nearby-diff ref">ref</span>' : self::diffHtml($diff)) . '</div>';
		}
		echo '</div>';
	}

	const HISTORY_FILE = 'nearby-history.jsonl';
	const HISTORY_MAX = 600;      // ~48 h at one snapshot per 5 minutes
	const HISTORY_MIN_GAP = 240;  // seconds between snapshots
	const PAGE_URL = 'nearby.php';

	/** Amateur (APRS/CWOP) neighbours, read from the EXT_*.json files cron_main.php already writes. */
	public static function amateurCatalog() {
		return array(
			'islington' => array(
				'id' => 'islington', 'name' => 'Islington (2E0RGX-13)', 'short' => 'Islington',
				'file' => 'EXT_islington.json',
				'lat' => 51.5390, 'lon' => -0.1030, 'elev_m' => 33,
				'setting' => 'Dense inner-north London urban',
				'source' => 'APRS / CWOP station 2E0RGX-13',
			),
			'potters' => array(
				'id' => 'potters', 'name' => 'Potters Bar (G6LTT)', 'short' => 'Potters Bar',
				'file' => 'EXT_potters.json',
				'lat' => 51.6930, 'lon' => -0.1780, 'elev_m' => 110,
				'setting' => 'Outer northern ridge / Hertfordshire green belt',
				'source' => 'APRS / CWOP station G6LTT',
			),
		);
	}

	public static function amateurStation($st) {
		$rec = array(
			'id' => $st['id'],
			'name' => $st['name'],
			'url' => null,
			'lat' => $st['lat'],
			'lon' => $st['lon'],
			'elev_m' => $st['elev_m'],
			'dist_km' => self::haversineKm($st['lat'], $st['lon']),
			'temp_c' => null,
			'temp_min_c' => null,
			'temp_max_c' => null,
			'rain_today_mm' => null,
			'observed_at' => null,
			'available' => false,
			'wind_mph' => null,
			'hum' => null,
			'amateur' => true,
		);
		$path = ROOT . $st['file'];
		if (!is_file($path)) {
			return $rec;
		}
		$j = json_decode((string)@file_get_contents($path), true);
		$e = (is_array($j) && isset($j['entries'][0]) && is_array($j['entries'][0])) ? $j['entries'][0] : null;
		if (!$e || !isset($e['temp']) || !is_numeric($e['temp'])) {
			return $rec;
		}
		$ts = (isset($e['time']) && is_numeric($e['time'])) ? (int)$e['time'] : (int)@filemtime($path);
		$rec['temp_c'] = round((float)$e['temp'], 1);
		$rec['rain_today_mm'] = (isset($e['rain_mn']) && is_numeric($e['rain_mn'])) ? round((float)$e['rain_mn'], 1) : null;
		$rec['wind_mph'] = (isset($e['wind_speed']) && is_numeric($e['wind_speed'])) ? round((float)$e['wind_speed'] * 2.236936, 1) : null;
		$rec['hum'] = (isset($e['humidity']) && is_numeric($e['humidity'])) ? (int)round((float)$e['humidity']) : null;
		$rec['observed_at'] = self::isoZ($ts);
		// Older than the nearby cache's last-good window: treat as missing.
		$rec['available'] = ($ts > 0 && (time() - $ts) <= self::STALE_MAX);
		return $rec;
	}

	public static function bearing($lat, $lon) {
		$p1 = deg2rad(Site::LATITUDE);
		$p2 = deg2rad($lat);
		$dl = deg2rad($lon - Site::LONGITUDE);
		$b = rad2deg(atan2(sin($dl) * cos($p2), cos($p1) * sin($p2) - sin($p1) * cos($p2) * cos($dl)));
		$pts = array('N','NNE','NE','ENE','E','ESE','SE','SSE','S','SSW','SW','WSW','W','WNW','NW','NNW');
		return $pts[((int)round(fmod($b + 360.0, 360.0) / 22.5)) % 16];
	}

	/** Signed temperature difference in the visitor's units, e.g. "+1.2" / "−0.8". */
	public static function diffLabel($d) {
		$v = Wx::convNum($d, Wx::AbsTemp);
		if ($v === null) {
			$v = (float)$d;
		}
		$v = round((float)$v, 1);
		if ($v == 0) {
			return '0.0';
		}
		return ($v > 0 ? '+' : '&minus;') . number_format(abs($v), 1);
	}

	public static function diffHtml($d) {
		if ($d === null) {
			return '&ndash;';
		}
		$cls = ($d > 0.05) ? ' pos' : (($d < -0.05) ? ' neg' : '');
		return '<span class="nearby-diff' . $cls . '">' . self::diffLabel($d) . '</span>';
	}

	/** Temperature of a row if it is usable, else null. */
	private static function rowTemp($s) {
		if (empty($s['available']) || !isset($s['temp_c']) || $s['temp_c'] === null || $s['temp_c'] === '') {
			return null;
		}
		return (float)$s['temp_c'];
	}

	// ---------------------------------------------------------------- METAR

	private static function magnusRh($t, $td) {
		$es = exp(17.625 * $t / (243.04 + $t));
		$e = exp(17.625 * $td / (243.04 + $td));
		return (int)max(1, min(100, round(100.0 * $e / $es)));
	}

	/** Decode the Heathrow METAR in METAR.txt (written by cron_main.php). Null if unreadable. */
	public static function readMetar() {
		$path = ROOT . 'METAR.txt';
		if (!is_file($path)) {
			return null;
		}
		$raw = trim((string)@file_get_contents($path));
		if ($raw === '') {
			return null;
		}
		$parts = preg_split('/\s+/', $raw);
		$out = array(
			'raw' => $raw, 'obs_ts' => null, 'obs_utc' => null, 'auto' => false,
			'wind_dir' => null, 'wind_vrb' => false, 'wind_kt' => null, 'gust_kt' => null,
			'wind_mph' => null, 'gust_mph' => null, 'vis_m' => null, 'vis_label' => null,
			'clouds' => array(), 'wx' => array(), 'temp' => null, 'dew' => null, 'hum' => null,
			'press' => null, 'trend' => null,
		);
		$trendIdx = null;
		foreach ($parts as $i => $tok) {
			if (in_array($tok, array('NOSIG', 'TEMPO', 'BECMG'), true)) {
				$trendIdx = $i;
				break;
			}
			if ($tok === 'AUTO') {
				$out['auto'] = true;
			} elseif (preg_match('/^(\d{2})(\d{2})(\d{2})Z$/', $tok, $m)) {
				$out['obs_utc'] = $m[2] . ':' . $m[3] . 'Z';
				$nowUtc = new DateTime('@' . time());
				$nowUtc->setTimezone(new DateTimeZone('UTC'));
				$day = (int)$m[1];
				$yr = (int)$nowUtc->format('Y');
				$mo = (int)$nowUtc->format('m');
				if ($day > (int)$nowUtc->format('d') + 1) {
					$prev = new DateTime($nowUtc->format('Y-m-01') . ' 00:00:00', new DateTimeZone('UTC'));
					$prev->modify('-1 month');
					$yr = (int)$prev->format('Y');
					$mo = (int)$prev->format('m');
				}
				$dt = DateTime::createFromFormat('!Y-m-d H:i', sprintf('%04d-%02d-%02d %s:%s', $yr, $mo, $day, $m[2], $m[3]), new DateTimeZone('UTC'));
				if ($dt) {
					$out['obs_ts'] = $dt->getTimestamp();
				}
			} elseif (preg_match('/^(VRB|\d{3})(\d{2,3})(?:G(\d{2,3}))?KT$/', $tok, $m)) {
				if ($m[1] === 'VRB') {
					$out['wind_vrb'] = true;
				} else {
					$out['wind_dir'] = (int)$m[1];
				}
				$out['wind_kt'] = (int)$m[2];
				$out['wind_mph'] = round((int)$m[2] * 1.150779, 1);
				if (isset($m[3]) && $m[3] !== '') {
					$out['gust_kt'] = (int)$m[3];
					$out['gust_mph'] = round((int)$m[3] * 1.150779, 1);
				}
			} elseif ($tok === 'CAVOK') {
				$out['vis_m'] = 10000;
				$out['vis_label'] = '> 10 km (CAVOK)';
			} elseif ($tok === '9999') {
				$out['vis_m'] = 10000;
				$out['vis_label'] = '> 10 km';
			} elseif ($out['vis_m'] === null && preg_match('/^(\d{4})$/', $tok)) {
				$v = (int)$tok;
				$out['vis_m'] = $v;
				$out['vis_label'] = $v >= 1000 ? round($v / 1000.0, 1) . ' km' : $v . ' m';
			} elseif (preg_match('/^(FEW|SCT|BKN|OVC|VV)(\d{3}|\/\/\/)(CB|TCU|\/{3})?$/', $tok, $m)) {
				$out['clouds'][] = array(
					'cov' => $m[1],
					'ft' => ($m[2] === '///') ? null : ((int)$m[2] * 100),
					'sig' => (isset($m[3]) && in_array($m[3], array('CB', 'TCU'), true)) ? $m[3] : null,
				);
			} elseif (preg_match('/^\/\/+?(CB|TCU)$/', $tok, $m)) {
				$out['clouds'][] = array('cov' => 'SIG', 'ft' => null, 'sig' => $m[1]);
			} elseif (in_array($tok, array('NCD', 'NSC', 'SKC', 'CLR'), true)) {
				$out['clouds'][] = array('cov' => $tok, 'ft' => null, 'sig' => null);
			} elseif (preg_match('/^(M?\d{2})\/(M?\d{2}|\/\/)$/', $tok, $m)) {
				$t = (int)str_replace('M', '-', $m[1]);
				$out['temp'] = (float)$t;
				if ($m[2] !== '//') {
					$td = (int)str_replace('M', '-', $m[2]);
					$out['dew'] = (float)$td;
					$out['hum'] = self::magnusRh((float)$t, (float)$td);
				}
			} elseif (preg_match('/^Q(\d{4})$/', $tok, $m)) {
				$out['press'] = (float)((int)$m[1]);
			} elseif (preg_match('/^A(\d{4})$/', $tok, $m)) {
				$out['press'] = round(((int)$m[1]) / 100.0 * 33.8639, 0);
			} elseif (preg_match('/^([+-]|VC)?(MI|PR|BC|DR|BL|SH|TS|FZ)?((?:DZ|RA|SN|SG|IC|PL|GR|GS|BR|FG|FU|VA|DU|SA|HZ)+)$/', $tok, $m)) {
				$intMap = array('-' => 'Light', '+' => 'Heavy', 'VC' => 'Nearby');
				$descMap = array('MI' => 'Shallow', 'PR' => 'Partial', 'BC' => 'Patches of', 'DR' => 'Drifting', 'BL' => 'Blowing', 'SH' => 'Showers of', 'TS' => 'Thunderstorm with', 'FZ' => 'Freezing');
				$phMap = array('DZ' => 'drizzle', 'RA' => 'rain', 'SN' => 'snow', 'SG' => 'snow grains', 'IC' => 'ice crystals', 'PL' => 'ice pellets', 'GR' => 'hail', 'GS' => 'small hail', 'BR' => 'mist', 'FG' => 'fog', 'FU' => 'smoke', 'VA' => 'volcanic ash', 'DU' => 'dust', 'SA' => 'sand', 'HZ' => 'haze');
				$pieces = array();
				if ($m[1] !== '' && isset($intMap[$m[1]])) {
					$pieces[] = $intMap[$m[1]];
				}
				if ($m[2] !== '' && isset($descMap[$m[2]])) {
					$pieces[] = $descMap[$m[2]];
				}
				$phen = array();
				for ($k = 0; $k < strlen($m[3]); $k += 2) {
					$code = substr($m[3], $k, 2);
					if (isset($phMap[$code])) {
						$phen[] = $phMap[$code];
					}
				}
				if ($phen) {
					$pieces[] = implode(' & ', $phen);
					$out['wx'][] = ucfirst(implode(' ', $pieces));
				}
			}
		}
		if ($trendIdx !== null) {
			$out['trend'] = implode(' ', array_slice($parts, $trendIdx));
		}
		if ($out['temp'] === null && $out['wind_kt'] === null) {
			return null;
		}
		return $out;
	}

	// ---------------------------------------------------------------- history

	public static function historyPath() {
		return V5_CACHE_ROOT . self::HISTORY_FILE;
	}

	/**
	 * Append a snapshot of current station temperatures to cache/v5/nearby-history.jsonl
	 * (at most one every HISTORY_MIN_GAP seconds, trimmed to HISTORY_MAX lines).
	 * Called from cron_main.php and, as a fallback, from nearby.php. Never throws;
	 * uses a non-blocking lock so concurrent requests never wait.
	 */
	public static function recordHistory() {
		try {
			$path = self::historyPath();
			$dir = dirname($path);
			if (!is_dir($dir) || !is_writable($dir)) {
				return false;
			}
			$lf = @fopen($path . '.lock', 'c');
			if (!$lf) {
				return false;
			}
			if (!flock($lf, LOCK_EX | LOCK_NB)) {
				fclose($lf);
				return false;
			}
			$ok = false;
			$lines = is_file($path) ? @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : array();
			if (!is_array($lines)) {
				$lines = array();
			}
			$now = time();
			$lastTs = 0;
			if ($lines) {
				$last = json_decode($lines[count($lines) - 1], true);
				if (is_array($last) && isset($last['ts'])) {
					$lastTs = (int)$last['ts'];
				}
			}
			if ($now - $lastTs >= self::HISTORY_MIN_GAP) {
				$snap = array('ts' => $now, 's' => array());
				foreach (self::pageStations(false) as $s) {
					$t = self::rowTemp($s);
					if ($t !== null) {
						$snap['s'][$s['id']] = round($t, 1);
					}
				}
				if ($snap['s']) {
					$lines[] = json_encode($snap);
					if (count($lines) > self::HISTORY_MAX) {
						$lines = array_slice($lines, -self::HISTORY_MAX);
					}
					$ok = nw3_atomic_write($path, implode("\n", $lines) . "\n") !== false;
				}
			}
			flock($lf, LOCK_UN);
			fclose($lf);
			return $ok;
		} catch (Exception $e) {
			return false;
		}
	}

	/** History rows within the last 48 h: array(array('ts' => ..., '<id>' => temp)). */
	public static function readHistory() {
		$out = array();
		$path = self::historyPath();
		if (!is_file($path)) {
			return $out;
		}
		$lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
		if (!is_array($lines)) {
			return $out;
		}
		$cut = time() - 48 * 3600;
		foreach ($lines as $ln) {
			$j = json_decode($ln, true);
			if (!is_array($j) || empty($j['ts']) || empty($j['s']) || !is_array($j['s'])) {
				continue;
			}
			if ((int)$j['ts'] < $cut) {
				continue;
			}
			$row = array('ts' => (int)$j['ts']);
			foreach ($j['s'] as $id => $t) {
				$id = ($id === 'egll') ? 'heathrow' : $id;
				if ($id === 'city' || !is_numeric($t)) {
					continue;
				}
				$row[$id] = (float)$t;
			}
			$out[] = $row;
		}
		return $out;
	}

	// ---------------------------------------------------------------- page data

	/**
	 * Stations for the nearby page and homepage card, in display order:
	 * Hampstead, St James's Park, Heathrow, Northolt, Islington, Potters Bar.
	 */
	public static function pageStations($withMetar = true) {
		$byId = array();
		$cache = self::readCache();
		if ($cache && !empty($cache['stations']) && is_array($cache['stations'])) {
			foreach ($cache['stations'] as $s) {
				if (isset($s['id'])) {
					$byId[$s['id']] = $s;
				}
			}
		}
		$meta = array(
			'stjames' => array('short' => "St James's Park", 'kind' => 'Met Office', 'setting' => 'Royal park in Westminster, central London (urban heat island core)', 'src' => 'Ogimet SYNOP 03770'),
			'heathrow' => array('short' => 'Heathrow', 'kind' => 'Airport', 'setting' => 'Open airfield on the western edge of London', 'src' => 'IEM / NOAA METAR EGLL'),
			'northolt' => array('short' => 'Northolt', 'kind' => 'Airport', 'setting' => 'RAF airfield in suburban west London', 'src' => 'IEM / NOAA METAR EGWU'),
		);
		$colors = array('nw3' => '#0B6121', 'stjames' => '#9333ea', 'heathrow' => '#d97706', 'northolt' => '#0891b2', 'islington' => '#dc2626', 'potters' => '#2563eb');

		$n = self::thisStation();
		$n['short'] = 'Hampstead';
		$n['kind'] = 'This station';
		$n['elev_m'] = 58;
		$n['setting'] = 'Garden on the Hampstead ridge by the Heath, 58 m';
		$n['src'] = 'Davis VP2 at the station (live)';
		$n['wind_mph'] = isset(Live::$wind) && is_numeric(Live::$wind) ? (float)Live::$wind : null;
		$n['hum'] = isset(Live::$humi) && is_numeric(Live::$humi) ? (int)round((float)Live::$humi) : null;
		$list = array('nw3' => $n);

		foreach ($meta as $id => $m) {
			if (!isset($byId[$id])) {
				continue;
			}
			$s = $byId[$id];
			$ts = self::ts(isset($s['observed_at']) ? $s['observed_at'] : null);
			if (!empty($s['available']) && $ts && (time() - $ts) > self::STALE_MAX) {
				$s['available'] = false;
			}
			$list[$id] = array_merge($s, $m);
		}
		foreach (self::amateurCatalog() as $id => $a) {
			$s = self::amateurStation($a);
			$s['short'] = $a['short'];
			$s['kind'] = 'Amateur';
			$s['setting'] = $a['setting'];
			$s['src'] = $a['source'];
			$list[$id] = $s;
		}
		$metar = $withMetar ? self::readMetar() : null;
		if ($metar && isset($list['heathrow'])) {
			$list['heathrow']['wind_mph'] = $metar['wind_mph'];
			$list['heathrow']['hum'] = $metar['hum'];
		}
		$now = time();
		foreach ($list as $id => &$s) {
			$s['color'] = isset($colors[$id]) ? $colors[$id] : '#333';
			$s['bearing'] = ($id === 'nw3' || !isset($s['lat']) || $s['lat'] === null) ? '' : self::bearing($s['lat'], $s['lon']);
			if (!isset($s['dist_km']) || $s['dist_km'] === null) {
				$s['dist_km'] = ($id === 'nw3') ? 0 : self::haversineKm($s['lat'], $s['lon']);
			}
			$ts = self::ts(isset($s['observed_at']) ? $s['observed_at'] : null);
			$s['ts'] = $ts;
			$s['stale'] = $ts ? (($now - $ts) > 2 * 3600) : true;
		}
		unset($s);
		return $list;
	}
}
