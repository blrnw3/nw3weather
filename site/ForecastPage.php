<?php
/**
 * Forecast | Latest Maps (wx5.php) page renderer.
 *
 * Headline meteogram and both forecast tables (Next 36h 3-hourly and daily outlook)
 * are built from a blend of the Open-Meteo deterministic models Multi-model spread (UKMO, ECMWF IFS, ICON, GFS), ensemble
 * rain heatmap, and Hampstead model accuracy verification use Open-Meteo APIs cached
 * under V5_CACHE_ROOT and scored against station observations (datYYYY.csv).
 */
class ForecastPage {

	const LAT = '51.556';
	const LON = '-0.155';
	const WET = 0.2;
	const KMH_MPH = 0.621371;
	const KEEP_VER = 4;
	const UA = 'nw3weather.co.uk forecast page';

	const MODELS = [
		'ukmo_seamless' => ['name' => 'UKMO',  'long' => 'UKMO / Met Office', 'color' => '#d62728'],
		'ecmwf_ifs025'  => ['name' => 'ECMWF', 'long' => 'ECMWF IFS',         'color' => '#1f77b4'],
		'icon_seamless' => ['name' => 'ICON',  'long' => 'ICON / DWD',        'color' => '#ff7f0e'],
		'gfs_seamless'  => ['name' => 'GFS',   'long' => 'GFS / NOAA',        'color' => '#2ca02c'],
	];

	const CONS = ['name' => 'Consensus', 'long' => 'Multi-model consensus', 'color' => '#7b3fa0'];

	const LEADS = [
		1 => '_previous_day1',
		2 => '_previous_day2',
		3 => '_previous_day3',
		5 => '_previous_day5',
	];

	const ENS_MODELS = [
		'ecmwf_ifs025'              => 'ECMWF IFS ENS',
		'icon_seamless'             => 'ICON ENS',
		'gfs_seamless'              => 'GFS ENS',
		'ukmo_global_ensemble_20km' => 'UKMO ENS',
	];

	private static function h($s): string {
		return htmlspecialchars((string)$s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
	}

	private static function cacheDir(): string {
		return rtrim(V5_CACHE_ROOT, '/');
	}

	private static function basePrefix(): string {
		$dir = dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/wx5.php'));
		return ($dir === '/' || $dir === '\\' || $dir === '.') ? '' : rtrim($dir, '/');
	}

	private static function num($s): ?float {
		$s = trim((string)$s, " \"\r\n\t");
		return ($s === '' || !is_numeric($s)) ? null : (float)$s;
	}

	private static function rng(?float $v, float $lo, float $hi): ?float {
		return ($v === null || $v < $lo || $v > $hi) ? null : $v;
	}

	private static function fmt(?float $v, int $dp = 1): string {
		return $v === null ? '&ndash;' : number_format($v, $dp);
	}

	private static function sgn(?float $v, int $dp = 1): string {
		return $v === null ? '&ndash;' : (($v >= 0 ? '+' : '&minus;') . number_format(abs($v), $dp));
	}

	private static function r1($v): ?float {
		return ($v === null || !is_numeric($v)) ? null : round((float)$v, 2);
	}

	private static function mean(array $a): ?float {
		return $a ? array_sum($a) / count($a) : null;
	}

	private static function dlink(string $d, ?string $label = null): string {
		$ts = strtotime($d);
		$y = (int)date('Y', $ts);
		$m = (int)date('n', $ts);
		$day = (int)date('j', $ts);
		$url = sprintf('wxhistday.php?year=%d&month=%d&day=%d', $y, $m, $day);
		return '<a href="' . self::h($url) . '">' . self::h($label ?? date('D j M', $ts)) . '</a>';
	}

	private static function httpGet(string $url, int $timeout = 10): ?string {
		if (!function_exists('curl_init')) return null;
		$ch = curl_init($url);
		curl_setopt_array($ch, [
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT => 4,
			CURLOPT_TIMEOUT        => $timeout,
			CURLOPT_FOLLOWLOCATION => true,
			CURLOPT_MAXREDIRS      => 3,
			CURLOPT_ENCODING       => '',
			CURLOPT_USERAGENT      => self::UA,
		]);
		$body = curl_exec($ch);
		$code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
		curl_close($ch);
		return (is_string($body) && $code === 200) ? $body : null;
	}

	private static function atomicWrite(string $file, string $contents): void {
		$dir = dirname($file);
		if (!is_dir($dir) || !is_writable($dir)) return;
		$tmp = $file . '.' . getmypid() . '.part';
		if (@file_put_contents($tmp, $contents) !== false) {
			@rename($tmp, $file);
		}
	}

	private static function loadLiveForecast(bool $force = false): ?array {
		$file = self::cacheDir() . '/wx5_live_fc_v1.json';
		if (!$force && is_readable($file)) {
			$m = (int)@filemtime($file);
			if ($m > 0 && (time() - $m) < 1800 && date('Y-m-d', $m) === date('Y-m-d')) {
				$j = json_decode((string)@file_get_contents($file), true);
				if (is_array($j) && !empty($j['hourly']['time'])) return $j;
			}
		}
		$models = implode(',', array_keys(self::MODELS));
		$url = 'https://api.open-meteo.com/v1/forecast?latitude=' . self::LAT . '&longitude=' . self::LON
			. '&models=' . $models
			. '&hourly=temperature_2m,dew_point_2m,precipitation,precipitation_probability,cloud_cover,wind_speed_10m,wind_gusts_10m,weather_code'
			. '&daily=weather_code,temperature_2m_max,temperature_2m_min,precipitation_sum,precipitation_probability_max,wind_gusts_10m_max'
			. '&wind_speed_unit=mph&timezone=Europe%2FLondon&forecast_days=10';
		$body = self::httpGet($url, 10);
		$j = $body !== null ? json_decode($body, true) : null;
		if (is_array($j) && !empty($j['hourly']['time']) && empty($j['error'])) {
			$j['_fetched'] = time();
			self::atomicWrite($file, json_encode($j));
			return $j;
		}
		if (is_readable($file)) {
			$j = json_decode((string)@file_get_contents($file), true);
			if (is_array($j) && !empty($j['hourly']['time'])) {
				$j['_stale'] = true;
				return $j;
			}
		}
		return null;
	}

	private static function loadEnsemble(bool $force = false): ?array {
		$file = self::cacheDir() . '/wx5_ensemble_rain_v2.json';
		if (!$force && is_readable($file)) {
			$m = (int)@filemtime($file);
			if ($m > 0 && (time() - $m) < 2700 && date('Y-m-d', $m) === date('Y-m-d')) {
				$j = json_decode((string)@file_get_contents($file), true);
				if (is_array($j) && !empty($j['models'])) return $j;
			}
		}
		$out = ['fetched' => time(), 'models' => []];
		if (function_exists('curl_multi_init')) {
			$mh = curl_multi_init();
			$handles = [];
			foreach (array_keys(self::ENS_MODELS) as $m) {
				$url = 'https://ensemble-api.open-meteo.com/v1/ensemble?latitude=' . self::LAT . '&longitude=' . self::LON
					. '&hourly=precipitation&models=' . $m . '&forecast_days=10&timezone=Europe%2FLondon';
				$ch = curl_init($url);
				curl_setopt_array($ch, [
					CURLOPT_RETURNTRANSFER => true,
					CURLOPT_CONNECTTIMEOUT => 3,
					CURLOPT_TIMEOUT        => 6,
					CURLOPT_ENCODING       => '',
					CURLOPT_USERAGENT      => self::UA,
				]);
				curl_multi_add_handle($mh, $ch);
				$handles[$m] = $ch;
			}
			$running = null;
			$deadline = microtime(true) + 7.0;
			do {
				$st = curl_multi_exec($mh, $running);
				if ($running && microtime(true) < $deadline) curl_multi_select($mh, 0.2);
			} while ($running && $st === CURLM_OK && microtime(true) < $deadline);
			foreach ($handles as $m => $ch) {
				$body = curl_multi_getcontent($ch);
				$code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
				curl_multi_remove_handle($mh, $ch);
				curl_close($ch);
				$j = (is_string($body) && $code === 200) ? json_decode($body, true) : null;
				if (!is_array($j) || empty($j['hourly']['time']) || !empty($j['error'])) continue;
				$H = $j['hourly'];
				$members = [];
				$hasMembers = false;
				foreach (array_keys($H) as $k) {
					if (strpos($k, 'precipitation_member') === 0) { $hasMembers = true; break; }
				}
				foreach ($H as $k => $vals) {
					if (($k === 'precipitation' && !$hasMembers) || strpos($k, 'precipitation_member') === 0) {
						if (is_array($vals)) {
							$members[] = array_map(fn($v) => is_numeric($v) ? round((float)$v, 2) : null, $vals);
						}
					}
				}
				$uniq = [];
				foreach ($members as $mv) { $uniq[md5(json_encode($mv))] = $mv; }
				$members = array_values($uniq);
				if (count($members) < 5) continue;
				$out['models'][$m] = ['time' => $H['time'], 'members' => $members];
			}
			curl_multi_close($mh);
		}
		if ($out['models']) {
			self::atomicWrite($file, json_encode($out));
			return $out;
		}
		if (is_readable($file)) {
			$j = json_decode((string)@file_get_contents($file), true);
			if (is_array($j) && !empty($j['models'])) {
				$j['_stale'] = true;
				return $j;
			}
		}
		return null;
	}

	private static function loadComparisonForecasts(): array {
		$dir = self::cacheDir();
		$stateFile = $dir . '/wx5_refresh_v1.json';
		$readState = function () use ($stateFile): ?array {
			if (!is_readable($stateFile)) return null;
			$j = json_decode((string)@file_get_contents($stateFile), true);
			return (is_array($j) && isset($j['fetched'])) ? $j : null;
		};
		$fresh = function (?array $s): bool {
			return $s !== null
				&& (time() - (int)$s['fetched']) < (int)($s['ttl'] ?? 1800)
				&& date('Y-m-d', (int)$s['fetched']) === date('Y-m-d');
		};
		$s = $readState();
		if ($fresh($s)) {
			return [$s['live'] ?? null, $s['ensemble'] ?? null];
		}

		$lock = @fopen($dir . '/wx5_refresh_v1.lock', 'c');
		if ($lock) flock($lock, LOCK_EX);
		$s = $readState();
		if (!$fresh($s)) {
			$live = self::loadLiveForecast(true);
			$ens = self::loadEnsemble(false);
			$incomplete = $live === null || !empty($live['_stale']) || $ens === null || !empty($ens['_stale']);
			$s = [
				'fetched'  => time(),
				'ttl'      => $incomplete ? 300 : 1800,
				'live'     => $live,
				'ensemble' => $ens,
			];
			self::atomicWrite($stateFile, json_encode($s));
		}
		if ($lock) { flock($lock, LOCK_UN); fclose($lock); }
		return [$s['live'] ?? null, $s['ensemble'] ?? null];
	}

	private static function obsAll(): array {
		$out = [];
		$curY = (int)date('Y');
		for ($y = $curY - 2; $y <= $curY; $y++) {
			$f = ROOT . "dat$y.csv";
			if (!is_readable($f) || !($fh = @fopen($f, 'r'))) continue;
			fgetcsv($fh, null, ',', '"', '');
			$i = 0;
			while (($r = fgetcsv($fh, null, ',', '"', '')) !== false) {
				$d = date('Y-m-d', mktime(12, 0, 0, 1, 1 + $i, $y));
				$i++;
				$out[$d] = [
					'tmin'  => self::rng(self::num($r[0] ?? ''), -25, 35),
					'tmax'  => self::rng(self::num($r[1] ?? ''), -20, 42),
					'tmean' => self::rng(self::num($r[2] ?? ''), -22, 38),
					'gust'  => self::rng(self::num($r[11] ?? ''), 0, 150),
					'rain'  => self::rng(self::num($r[13] ?? ''), 0, 250),
				];
			}
			fclose($fh);
		}
		return $out;
	}

	private static function pruneVerCache(string $kind): void {
		$files = glob(self::cacheDir() . "/wx5_verify_{$kind}_*.json") ?: [];
		usort($files, fn($a, $b) => strcmp($b, $a));
		foreach (array_slice($files, self::KEEP_VER) as $old) @unlink($old);
	}

	private static function loadVer(string $kind, string $today, callable $build): ?array {
		$dir = self::cacheDir();
		$file = $dir . "/wx5_verify_{$kind}_{$today}.json";
		if (is_readable($file)) {
			$j = json_decode((string)@file_get_contents($file), true);
			if (is_array($j) && isset($j['data'])) {
				return ['data' => $j['data'], 'fetched' => (int)($j['fetched'] ?? filemtime($file)), 'stale' => false, 'day' => $today];
			}
		}
		$lock = @fopen($dir . "/wx5_verify_{$kind}.lock", 'c');
		if ($lock) flock($lock, LOCK_EX);
		if (is_readable($file)) {
			$j = json_decode((string)@file_get_contents($file), true);
			if ($lock) { flock($lock, LOCK_UN); fclose($lock); }
			if (is_array($j) && isset($j['data'])) {
				return ['data' => $j['data'], 'fetched' => (int)($j['fetched'] ?? filemtime($file)), 'stale' => false, 'day' => $today];
			}
		}
		$data = $build();
		if ($data !== null) {
			self::atomicWrite($file, json_encode(['fetched' => time(), 'data' => $data]));
			self::pruneVerCache($kind);
			if ($lock) { flock($lock, LOCK_UN); fclose($lock); }
			return ['data' => $data, 'fetched' => time(), 'stale' => false, 'day' => $today];
		}
		if ($lock) { flock($lock, LOCK_UN); fclose($lock); }
		$files = glob($dir . "/wx5_verify_{$kind}_*.json") ?: [];
		usort($files, fn($a, $b) => strcmp($b, $a));
		foreach ($files as $f) {
			$j = json_decode((string)@file_get_contents($f), true);
			if (is_array($j) && isset($j['data'])) {
				$day = preg_match('/_(d{4}-d{2}-d{2}).json$/', $f, $m) ? $m[1] : date('Y-m-d', (int)filemtime($f));
				return ['data' => $j['data'], 'fetched' => (int)($j['fetched'] ?? filemtime($f)), 'stale' => true, 'day' => $day];
			}
		}
		return null;
	}

	private static function buildHf(string $start, string $end): ?array {
		$models = implode(',', array_keys(self::MODELS));
		$url = 'https://historical-forecast-api.open-meteo.com/v1/forecast?latitude=' . self::LAT . '&longitude=' . self::LON
			. "&start_date=$start&end_date=$end&daily=temperature_2m_max,temperature_2m_min,precipitation_sum,wind_gusts_10m_max&models=$models&timezone=Europe%2FLondon";
		$body = self::httpGet($url, 12);
		$j = $body !== null ? json_decode($body, true) : null;
		if (!is_array($j) || empty($j['daily']['time']) || !empty($j['error'])) return null;
		$d = $j['daily'];
		$out = [];
		$got = 0;
		foreach ($d['time'] as $i => $t) {
			foreach (array_keys(self::MODELS) as $m) {
				$tx = self::r1($d["temperature_2m_max_$m"][$i] ?? null);
				$tn = self::r1($d["temperature_2m_min_$m"][$i] ?? null);
				$pr = self::r1($d["precipitation_sum_$m"][$i] ?? null);
				$gu = self::r1($d["wind_gusts_10m_max_$m"][$i] ?? null);
				if ($tx === null && $tn === null) continue;
				$out[$t][$m] = [$tx, $tn, $pr, $gu === null ? null : round($gu * self::KMH_MPH, 2)];
				$got++;
			}
		}
		return $got > 20 ? $out : null;
	}

	private static function buildPr(string $start, string $today): ?array {
		$models = implode(',', array_keys(self::MODELS));
		$vars = [];
		foreach (['temperature_2m', 'precipitation'] as $v) {
			foreach (self::LEADS as $suf) $vars[] = $v . $suf;
		}
		$past = max(7, min(92, (int)round((strtotime($today) - strtotime($start)) / 86400) + 1));
		$url = 'https://previous-runs-api.open-meteo.com/v1/forecast?latitude=' . self::LAT . '&longitude=' . self::LON
			. '&hourly=' . implode(',', $vars) . "&past_days=$past&forecast_days=1&timezone=Europe%2FLondon&models=$models";
		$body = self::httpGet($url, 12);
		$j = $body !== null ? json_decode($body, true) : null;
		if (!is_array($j) || empty($j['hourly']['time']) || !empty($j['error'])) return null;
		$H = $j['hourly'];
		$byDay = [];
		foreach ($H['time'] as $i => $t) $byDay[substr($t, 0, 10)][] = $i;
		$out = [];
		$got = 0;
		foreach ($byDay as $day => $idx) {
			if ($day >= $today || count($idx) < 23) continue;
			foreach (array_keys(self::MODELS) as $m) {
				foreach (self::LEADS as $lead => $suf) {
					$tk = "temperature_2m{$suf}_$m";
					$pk = "precipitation{$suf}_$m";
					if (!isset($H[$tk])) continue;
					$tv = [];
					$ps = 0.0;
					$pn = 0;
					foreach ($idx as $i) {
						$v = $H[$tk][$i] ?? null;
						if ($v !== null) $tv[] = (float)$v;
						$p = $H[$pk][$i] ?? null;
						if ($p !== null) { $ps += (float)$p; $pn++; }
					}
					if (count($tv) < 20) continue;
					$out[$day][$m][$lead] = [round(max($tv), 2), round(min($tv), 2), $pn >= 20 ? round($ps, 2) : null];
					$got++;
				}
			}
		}
		return $got > 20 ? $out : null;
	}

	private static function score(array $fc, array $obs, array $days): array {
		$txE = []; $tnE = []; $tmE = []; $gE = []; $rErr = [];
		$hit = 0; $miss = 0; $fa = 0; $cn = 0; $rObs = 0.0; $rFc = 0.0; $rN = 0;
		foreach ($days as $d) {
			if (!isset($fc[$d], $obs[$d])) continue;
			$f = $fc[$d]; $o = $obs[$d];
			if ($f[0] !== null && $o['tmax'] !== null) $txE[] = $f[0] - $o['tmax'];
			if ($f[1] !== null && $o['tmin'] !== null) $tnE[] = $f[1] - $o['tmin'];
			if ($f[0] !== null && $f[1] !== null && $o['tmean'] !== null) $tmE[] = (($f[0] + $f[1]) / 2) - $o['tmean'];
			if (($f[3] ?? null) !== null && $o['gust'] !== null) $gE[] = $f[3] - $o['gust'];
			if ($f[2] !== null && $o['rain'] !== null) {
				$rErr[] = $f[2] - $o['rain'];
				$rObs += $o['rain']; $rFc += $f[2]; $rN++;
				$fw = $f[2] >= self::WET; $ow = $o['rain'] >= self::WET;
				if ($fw && $ow) $hit++;
				elseif (!$fw && $ow) $miss++;
				elseif ($fw && !$ow) $fa++;
				else $cn++;
			}
		}
		$mae = fn($a) => $a ? array_sum(array_map('abs', $a)) / count($a) : null;
		$tot = $hit + $miss + $fa + $cn;
		return [
			'n'         => count($txE),
			'tx_mae'    => $mae($txE), 'tx_bias' => self::mean($txE),
			'tn_mae'    => $mae($tnE), 'tn_bias' => self::mean($tnE),
			'tm_mae'    => $mae($tmE),
			'g_mae'     => $mae($gE),
			'r_mae'     => $mae($rErr),
			'csi'       => ($hit + $miss + $fa) > 0 ? $hit / ($hit + $miss + $fa) : null,
			'acc'       => $tot > 0 ? ($hit + $cn) / $tot : null,
			'rain_bias' => $rN ? ($rFc - $rObs) : null,
		];
	}

	private static function consensus(array $perModel, string $d, int $k): ?float {
		$v = [];
		foreach (array_keys(self::MODELS) as $m) {
			if (isset($perModel[$m][$d][$k]) && $perModel[$m][$d][$k] !== null) $v[] = $perModel[$m][$d][$k];
		}
		return count($v) >= 2 ? array_sum($v) / count($v) : null;
	}

	private static function bestKey(array $S, string $k, bool $higher = false, bool $absZero = false): ?string {
		$best = null; $bv = null;
		foreach ($S as $m => $s) {
			$v = $s[$k] ?? null;
			if ($v === null) continue;
			$cmp = $absZero ? abs($v) : $v;
			if ($bv === null || ($higher ? $cmp > $bv : $cmp < $bv)) { $bv = $cmp; $best = $m; }
		}
		return $best;
	}

	private static function meteocon(string $icon, string $desc): string {
		$d = strtolower($desc);
		if (strpos($icon, 'snow') !== false || strpos($d, 'snow') !== false || strpos($d, 'sleet') !== false) {
			$name = strpos($d, 'sleet') !== false ? 'sleet' : 'snow';
		} elseif ($icon === 'tstorms' || strpos($d, 'thunder') !== false) {
			$name = 'thunderstorms-day-rain';
		} elseif ($icon === 'fog' || strpos($d, 'fog') !== false) {
			$name = 'fog';
		} elseif ($icon === 'rain' || strpos($d, 'rain') !== false || strpos($d, 'shower') !== false || strpos($d, 'drizzle') !== false) {
			$name = (strpos($d, 'drizzle') !== false || strpos($d, 'light') !== false) ? 'drizzle' : 'rain';
		} elseif ($icon === 'clear') {
			$name = 'clear-day';
		} elseif ($icon === 'partlycloudy') {
			$name = 'partly-cloudy-day';
		} elseif ($icon === 'mostlycloudy') {
			$name = 'overcast-day';
		} else {
			$name = 'cloudy';
		}
		return self::basePrefix() . '/vendor/meteocons/fill/' . $name . '.svg';
	}

	private static function tempText($v): string {
		if ($v === null || !is_numeric($v)) return '—';
		return (string)(int)round((float)$v);
	}

	private static function vals(?array $series, string $key, int $a, int $b): array {
		$out = [];
		foreach (($series[$key] ?? []) as $p) {
			if (!is_array($p) || count($p) < 2 || !is_numeric($p[0]) || !is_numeric($p[1])) continue;
			$t = ((int)$p[0]) / 1000;
			if ($t >= $a && $t < $b) $out[] = (float)$p[1];
		}
		return $out;
	}

	private static function slot(int $ts, int $hours = 3): int {
		$h0 = (int)date('G', $ts);
		return strtotime(date('Y-m-d', $ts) . sprintf(' %02d:00:00', $h0 - ($h0 % $hours)));
	}

	private static function nextSlot(int $ts, int $hours = 3): int {
		$day = date('Y-m-d', $ts);
		$h0 = (int)date('G', $ts);
		$n = $h0 - ($h0 % $hours) + $hours;
		if ($n >= 24) return strtotime($day . ' +1 day 00:00:00') ?: $ts + 3600;
		$next = strtotime($day . sprintf(' %02d:00:00', $n));
		return ($next !== false && $next > $ts) ? $next : $ts + $hours * 3600;
	}

	private static function conditionAt(array $series, int $a, int $b): array {
		$best = null; $overlap = 0;
		foreach (($series['icons'] ?? []) as $ic) {
			$ia = intdiv((int)($ic['start'] ?? $ic['t'] ?? 0), 1000);
			$ib = intdiv((int)($ic['end'] ?? $ic['t'] ?? 0), 1000);
			$ov = min($b, $ib) - max($a, $ia);
			if ($ov > $overlap) { $overlap = $ov; $best = $ic; }
		}
		return [
			'desc' => (string)($best['desc'] ?? ''),
			'icon' => (string)($best['icon'] ?? ''),
		];
	}


	private static function median(array $a): ?float {
		$a = array_values(array_filter($a, fn($v) => $v !== null));
		$n = count($a);
		if (!$n) return null;
		sort($a);
		return ($n % 2) ? (float)$a[intdiv($n, 2)] : ((float)$a[$n / 2 - 1] + (float)$a[$n / 2]) / 2;
	}

	/** WMO weather code -> coarse kind. */
	private static function codeKind($code): string {
		if ($code === null || !is_numeric($code)) return '';
		$c = (int)$code;
		if (in_array($c, [95, 96, 99], true)) return 'thunder';
		if (in_array($c, [56, 57, 66, 67], true)) return 'sleet';
		if (in_array($c, [71, 73, 75, 77, 85, 86], true)) return 'snow';
		if (in_array($c, [51, 53, 55], true)) return 'drizzle';
		if (in_array($c, [61, 63, 65, 80, 81, 82], true)) return 'rain';
		if (in_array($c, [45, 48], true)) return 'fog';
		return 'dry';
	}

	/**
	 * Blend the four deterministic Open-Meteo models hour by hour.
	 * Mean for temperature, dew point, cloud, wind and gusts; median for precipitation
	 * (robust to one model being much wetter or drier). Models are blended over
	 * whichever of them still have data at that hour.
	 */
	private static function buildBlend(?array $liveFc): ?array {
		if (!$liveFc || empty($liveFc['hourly']['time'])) return null;
		$H = $liveFc['hourly'];
		$tz = new DateTimeZone('Europe/London');
		$hours = [];
		foreach ($H['time'] as $i => $iso) {
			$ts = (new DateTime($iso, $tz))->getTimestamp();
			$row = ['ts' => $ts, 'm' => []];
			$vals = ['t' => [], 'd' => [], 'p' => [], 'c' => [], 'w' => [], 'g' => []];
			$wet = 0; $codeN = 0; $kinds = [];
			foreach (array_keys(self::MODELS) as $m) {
				$get = function (string $v) use ($H, $m, $i) {
					$x = $H[$v . '_' . $m][$i] ?? null;
					return is_numeric($x) ? (float)$x : null;
				};
				$t = $get('temperature_2m');
				$p = $get('precipitation');
				if ($p !== null && $p < 0) $p = 0.0;
				$code = $H['weather_code_' . $m][$i] ?? null;
				if ($t !== null) $vals['t'][] = $t;
				if ($get('dew_point_2m') !== null) $vals['d'][] = $get('dew_point_2m');
				if ($p !== null) { $vals['p'][] = $p; if ($p >= self::WET) $wet++; }
				if ($get('cloud_cover') !== null) $vals['c'][] = $get('cloud_cover');
				if ($get('wind_speed_10m') !== null) $vals['w'][] = $get('wind_speed_10m');
				if ($get('wind_gusts_10m') !== null) $vals['g'][] = $get('wind_gusts_10m');
				if ($code !== null && is_numeric($code)) { $codeN++; $kinds[] = self::codeKind($code); }
				$row['m'][$m] = ['p' => $p, 't' => $t];
			}
			if (!$vals['t']) continue;
			$row['t'] = self::mean($vals['t']);
			$row['dew'] = self::mean($vals['d']);
			$row['p'] = self::median($vals['p']);
			$row['c'] = self::mean($vals['c']);
			$row['w'] = self::mean($vals['w']);
			$row['g'] = self::mean($vals['g']);
			$row['n'] = count($vals['t']);
			$row['pn'] = count($vals['p']);
			$row['wet'] = $wet;
			$row['pop'] = count($vals['p']) ? (int)round(100 * $wet / count($vals['p'])) : null;
			$row['kinds'] = $kinds;
			$row['codeN'] = $codeN;
			$hours[$ts] = $row;
		}
		ksort($hours);
		return $hours ? ['hours' => $hours, 'fetched' => (int)($liveFc['_fetched'] ?? 0), 'stale' => !empty($liveFc['_stale'])] : null;
	}

	/** Condition for a time window from blended values and model weather codes. */
	private static function blendCondition(array $rows, float $precip, ?float $temp, ?float $cloud, bool $daytime = true): array {
		$kinds = [];
		foreach ($rows as $r) foreach ($r['kinds'] as $k) $kinds[] = $k;
		$cnt = fn(array $ks) => count(array_filter($kinds, fn($k) => in_array($k, $ks, true)));
		$suffix = '-day'; // only daytime icon variants are vendored
		if ($precip < self::WET) {
			$fog = $cnt(['fog']);
			$coded = count($kinds);
			if ($coded && $fog * 2 > $coded) return ['Fog', 'fog'];
			$c = $cloud ?? 50;
			if ($c < 20) return ['Clear sky', 'clear' . $suffix];
			if ($c < 50) return ['Mainly clear', 'partly-cloudy' . $suffix];
			if ($c < 80) return ['Partly cloudy', 'partly-cloudy' . $suffix];
			if ($c < 95) return ['Cloudy', 'cloudy'];
			return ['Overcast', 'overcast' . $suffix];
		}
		$wetKinds = array_values(array_filter($kinds, fn($k) => in_array($k, ['thunder', 'sleet', 'snow', 'drizzle', 'rain'], true)));
		$nw = count($wetKinds);
		$snow = count(array_filter($wetKinds, fn($k) => $k === 'snow'));
		$sleet = count(array_filter($wetKinds, fn($k) => $k === 'sleet'));
		$rain = count(array_filter($wetKinds, fn($k) => $k === 'rain' || $k === 'drizzle'));
		$thunder = count(array_filter($wetKinds, fn($k) => $k === 'thunder'));
		$t = $temp ?? 5.0;
		if ($nw && $thunder * 2 > $nw) {
			return ['Thunderstorm', 'thunderstorms' . $suffix . '-rain'];
		}
		// Baseline from blended temperature, overridden only by a strict majority of wet model codes.
		if ($t <= 0.5) $type = 'snow';
		elseif ($t <= 2.0) $type = 'sleet';
		else $type = 'rain';
		if ($nw >= 2) {
			if ($snow * 2 > $nw && $t <= 2.5) $type = 'snow';
			elseif ($rain * 2 > $nw && $t >= 0.8) $type = 'rain';
			elseif ($sleet * 2 > $nw) $type = 'sleet';
			elseif (($snow + $sleet) * 2 > $nw && $rain > 0 && $t <= 3.0) $type = 'sleet';
			// Split vote between snow and rain codes in the marginal 0.5-3.5 °C band: call it sleet.
			elseif ($snow >= 2 && $rain >= 1 && $t > 0.5 && $t <= 3.5) $type = 'sleet';
		}
		if ($type === 'snow') {
			return [$precip >= 4 ? 'Snow' : 'Light snow', 'snow'];
		}
		if ($type === 'sleet') {
			return [$precip >= 4 ? 'Sleet' : 'Light sleet', 'partly-cloudy-day-sleet'];
		}
		$drizzle = count(array_filter($wetKinds, fn($k) => $k === 'drizzle'));
		if ($precip >= 4) return ['Heavy rain', 'rain'];
		if ($precip < 1.0 || ($nw && $drizzle * 2 > $nw && $precip < 2.0)) return ['Light rain', 'partly-cloudy-day-rain'];
		return ['Rain', 'rain'];
	}

	/** Share of available models forecasting at least 0.2 mm over the whole period. */
	private static function periodChance(array $rows): array {
		$wet = 0; $total = 0;
		foreach (array_keys(self::MODELS) as $m) {
			$sum = null;
			foreach ($rows as $r) {
				$p = $r['m'][$m]['p'] ?? null;
				if ($p !== null) $sum = ($sum ?? 0) + $p;
			}
			if ($sum === null) continue;
			$total++;
			if ($sum >= self::WET - 1e-9) $wet++;
		}
		return ['wet' => $wet, 'total' => $total, 'pop' => $total ? (int)round(100 * $wet / $total) : null];
	}

	private static function periodCondition(array $rows, float $precip, ?float $temp, ?float $cloud, array $chance, bool $daytime = true): array {
		$c = self::blendCondition($rows, $precip, $temp, $cloud, $daytime);
		if ($precip >= self::WET && $chance['total'] > 0 && $chance['wet'] * 2 <= $chance['total'] && $c[0] !== 'Thunderstorm') {
			if (stripos($c[0], 'snow') !== false) return ['Chance snow', 'partly-cloudy-day-snow'];
			if (stripos($c[0], 'sleet') !== false) return ['Chance sleet', 'partly-cloudy-day-sleet'];
			if (stripos($c[0], 'rain') !== false) return ['Chance rain', 'partly-cloudy-day-rain'];
		}
		return $c;
	}

	private static function iconUrl(string $name): string {
		return self::basePrefix() . '/vendor/meteocons/fill/' . $name . '.svg';
	}

	/** Small rain-spread visual: one mini bar per model, black tick at the blend. */
	private static function rainBars(array $byModel, ?float $blend): string {
		$vals = array_filter($byModel, fn($v) => $v !== null);
		if (!$vals) return '<span class="wx5-rb-none">&ndash;</span>';
		$max = max(max($vals), $blend ?? 0, 1.0);
		$title = [];
		$html = '<span class="wx5-rb" role="img" aria-label="Rain by model">';
		foreach (self::MODELS as $m => $meta) {
			$v = $byModel[$m] ?? null;
			$title[] = $meta['name'] . ' ' . ($v === null ? 'n/a' : number_format($v, 1) . ' mm');
			$h = $v === null ? 0 : max(2, (int)round(100 * $v / $max));
			if ($v !== null && $v < self::WET) $h = 2;
			$html .= '<i style="height:' . $h . '%;background:' . $meta['color'] . ($v === null ? ';opacity:.2' : '') . '"></i>';
		}
		if ($blend !== null) {
			$html .= '<b style="bottom:' . (int)round(100 * $blend / $max) . '%"></b>';
		}
		$html .= '</span>';
		$lo = min($vals); $hi = max($vals);
		$range = ($hi < self::WET) ? 'dry' : (number_format($lo, 1) . '&ndash;' . number_format($hi, 1));
		return '<span class="wx5-rb-wrap" title="' . self::h(implode(', ', $title)) . ($blend !== null ? '; blend ' . number_format($blend, 1) . ' mm' : '') . '">' . $html . '<small>' . $range . '</small></span>';
	}

	private static function quantile(array $sorted, float $q): ?float {
		$n = count($sorted);
		if ($n === 0) return null;
		$pos = $q * ($n - 1);
		$lo = (int)floor($pos);
		$hi = (int)ceil($pos);
		if ($lo === $hi) return $sorted[$lo];
		return $sorted[$lo] + ($pos - $lo) * ($sorted[$hi] - $sorted[$lo]);
	}

	private static function ensembleBins(?array $ens, string $model): ?array {
		if (!$ens || empty($ens['models'][$model])) return null;
		$M = $ens['models'][$model];
		$bins = [];
		$tz = new DateTimeZone('Europe/London');
		foreach ($M['time'] as $i => $iso) {
			$ts = (new DateTime($iso, $tz))->getTimestamp();
			if ($ts === false) continue;
			$h0 = (int)date('G', $ts);
			$slot = strtotime(date('Y-m-d', $ts) . sprintf(' %02d:00:00', $h0 - ($h0 % 3)));
			foreach ($M['members'] as $mi => $mv) {
				$v = $mv[$i] ?? null;
				if ($v === null) continue;
				$bins[$slot]['sum'][$mi] = ($bins[$slot]['sum'][$mi] ?? 0) + (float)$v;
				$bins[$slot]['n'][$mi] = ($bins[$slot]['n'][$mi] ?? 0) + 1;
			}
		}
		ksort($bins);
		$rows = [];
		foreach ($bins as $slot => $b) {
			$vals = [];
			foreach ($b['sum'] as $mi => $s) {
				if (($b['n'][$mi] ?? 0) >= 3) $vals[] = $s;
			}
			if (count($vals) < 5) continue;
			sort($vals);
			$n = count($vals);
			$wet = count(array_filter($vals, fn($v) => $v >= 0.2));
			$heavy = count(array_filter($vals, fn($v) => $v >= 1.0));
			$rows[] = [
				'ts'    => $slot,
				'n'     => $n,
				'p10'   => round((float)self::quantile($vals, 0.10), 2),
				'p25'   => round((float)self::quantile($vals, 0.25), 2),
				'p50'   => round((float)self::quantile($vals, 0.50), 2),
				'p75'   => round((float)self::quantile($vals, 0.75), 2),
				'p90'   => round((float)self::quantile($vals, 0.90), 2),
				'mean'  => round(array_sum($vals) / $n, 2),
				'max'   => round(max($vals), 2),
				'prob'  => (int)round(100 * $wet / $n),
				'prob1' => (int)round(100 * $heavy / $n),
			];
		}
		return $rows ?: null;
	}

	/** Daily ensemble distribution: sum each member over the London day before taking percentiles. */
	private static function ensembleDaily(?array $ens, string $model): array {
		if (!$ens || empty($ens['models'][$model])) return [];
		$M = $ens['models'][$model];
		$days = [];
		foreach ($M['time'] as $i => $iso) {
			$d = substr((string)$iso, 0, 10);
			foreach ($M['members'] as $mi => $mv) {
				$v = $mv[$i] ?? null;
				if ($v === null) continue;
				$days[$d]['sum'][$mi] = ($days[$d]['sum'][$mi] ?? 0) + max(0.0, (float)$v);
				$days[$d]['n'][$mi] = ($days[$d]['n'][$mi] ?? 0) + 1;
			}
		}
		$tz = new DateTimeZone('Europe/London');
		$out = [];
		foreach ($days as $d => $day) {
			$start = new DateTime($d . ' 00:00:00', $tz);
			$end = (clone $start)->modify('+1 day');
			$expected = (int)round(($end->getTimestamp() - $start->getTimestamp()) / 3600);
			$vals = [];
			foreach ($day['sum'] as $mi => $s) {
				if (($day['n'][$mi] ?? 0) >= $expected) $vals[] = (float)$s;
			}
			if (count($vals) < 5) continue;
			sort($vals);
			$n = count($vals);
			$out[$d] = [
				'n' => $n,
				'p10' => round((float)self::quantile($vals, 0.10), 2),
				'p50' => round((float)self::quantile($vals, 0.50), 2),
				'p90' => round((float)self::quantile($vals, 0.90), 2),
				'prob1' => (int)round(100 * count(array_filter($vals, fn($v) => $v >= 1.0)) / $n),
			];
		}
		return $out;
	}

	public static function render(): void {
		$tz = new DateTimeZone('Europe/London');

		// 1. Headline forecast is built below from the Open-Meteo model blend.

		// 2. Open-Meteo comparison models & ensemble (cached in V5_CACHE_ROOT with lock).
		[$liveFc, $ensRaw] = self::loadComparisonForecasts();

		// 3. Historical verification caches & station observations (datYYYY.csv).
		$daysWin = (int)($_GET['days'] ?? 90);
		if (!in_array($daysWin, [30, 90, 365], true)) $daysWin = 90;
		$today = date('Y-m-d');
		$OBS = self::obsAll();

		$end = null;
		for ($i = 1; $i <= 10; $i++) {
			$d = date('Y-m-d', strtotime("-$i days"));
			if (isset($OBS[$d]) && $OBS[$d]['tmax'] !== null) { $end = $d; break; }
		}
		if ($end === null) $end = date('Y-m-d', strtotime('-1 day'));
		$hfStart = date('Y-m-d', strtotime('-370 days'));
		$prStart = date('Y-m-d', strtotime('-91 days'));

		$HF = self::loadVer('hf', $today, fn() => self::buildHf($hfStart, $end));
		$PR = self::loadVer('pr', $today, fn() => self::buildPr($prStart, $today));

		$winStart = date('Y-m-d', strtotime($end . ' -' . ($daysWin - 1) . ' days'));
		$hfData = $HF['data'] ?? [];
		$winDays = [];
		foreach ($hfData as $d => $row) {
			if ($d >= $winStart && $d <= $end && isset($OBS[$d]) && $OBS[$d]['tmax'] !== null) $winDays[] = $d;
		}
		sort($winDays);

		$ALL = self::MODELS + ['consensus' => self::CONS];
		$perModel = [];
		foreach (array_keys(self::MODELS) as $m) {
			foreach ($winDays as $d) {
				if (isset($hfData[$d][$m])) $perModel[$m][$d] = $hfData[$d][$m];
			}
		}
		$consFc = [];
		foreach ($winDays as $d) {
			$consFc[$d] = [
				self::consensus($perModel, $d, 0),
				self::consensus($perModel, $d, 1),
				self::consensus($perModel, $d, 2),
				self::consensus($perModel, $d, 3),
			];
		}
		$FC = $perModel + ['consensus' => $consFc];
		$S = [];
		foreach ($ALL as $m => $meta) $S[$m] = self::score($FC[$m] ?? [], $OBS, $winDays);

		$BEST = [
			'tx_mae'    => self::bestKey($S, 'tx_mae'),
			'tn_mae'    => self::bestKey($S, 'tn_mae'),
			'tm_mae'    => self::bestKey($S, 'tm_mae'),
			'csi'       => self::bestKey($S, 'csi', true),
			'acc'       => self::bestKey($S, 'acc', true),
			'rain_bias' => self::bestKey($S, 'rain_bias', false, true),
			'g_mae'     => self::bestKey($S, 'g_mae'),
		];

		$rankMetrics = ['tx_mae' => false, 'tn_mae' => false, 'tm_mae' => false, 'csi' => true, 'g_mae' => false];
		$rankSum = array_fill_keys(array_keys($ALL), 0.0);
		$rankN   = array_fill_keys(array_keys($ALL), 0);
		foreach ($rankMetrics as $met => $higher) {
			$vals = [];
			foreach ($S as $m => $s) if ($s[$met] !== null) $vals[$m] = $s[$met];
			if (count($vals) < 2) continue;
			$higher ? arsort($vals) : asort($vals);
			$pos = 0; $prev = null; $prevRank = 0;
			foreach ($vals as $m => $v) {
				$pos++;
				$rank = ($prev !== null && abs($v - $prev) < 1e-9) ? $prevRank : $pos;
				$rankSum[$m] += $rank; $rankN[$m]++;
				$prev = $v; $prevRank = $rank;
			}
		}
		$avgRank = [];
		foreach ($rankSum as $m => $v) if ($rankN[$m]) $avgRank[$m] = $v / $rankN[$m];
		asort($avgRank);
		$winner = $avgRank ? array_key_first($avgRank) : null;
		$leagueOrder = array_keys($avgRank + array_diff_key($ALL, $avgRank));
		$modelOnly = array_filter($avgRank, fn($m) => $m !== 'consensus', ARRAY_FILTER_USE_KEY);
		$bestModel = $modelOnly ? array_key_first($modelOnly) : null;

		// Lead-time decay
		$prData = $PR['data'] ?? [];
		$leadDays = [];
		foreach ($prData as $d => $x) {
			if ($d <= $end && isset($OBS[$d]) && $OBS[$d]['tmax'] !== null) $leadDays[] = $d;
		}
		sort($leadDays);
		$LEAD = [];
		foreach (array_keys(self::MODELS) as $m) {
			foreach (self::LEADS as $lead => $suf) {
				$fc = [];
				foreach ($leadDays as $d) {
					if (isset($prData[$d][$m][$lead])) {
						$r = $prData[$d][$m][$lead];
						$fc[$d] = [$r[0], $r[1], $r[2], null];
					}
				}
				if (count($fc) >= 10) $LEAD[$m][$lead] = self::score($fc, $OBS, $leadDays);
			}
		}
		foreach (self::LEADS as $lead => $suf) {
			$fc = [];
			foreach ($leadDays as $d) {
				$tx = []; $tn = []; $prr = [];
				foreach (array_keys(self::MODELS) as $m) {
					if (isset($prData[$d][$m][$lead])) {
						$r = $prData[$d][$m][$lead];
						if ($r[0] !== null) $tx[] = $r[0];
						if ($r[1] !== null) $tn[] = $r[1];
						if ($r[2] !== null) $prr[] = $r[2];
					}
				}
				if (count($tx) >= 2) $fc[$d] = [self::mean($tx), self::mean($tn), $prr ? self::mean($prr) : null, null];
			}
			if (count($fc) >= 10) $LEAD['consensus'][$lead] = self::score($fc, $OBS, $leadDays);
		}

		// Biggest misses (consensus vs obs)
		$busts = ['warm' => [], 'cold' => [], 'soak' => [], 'dry' => []];
		foreach ($winDays as $d) {
			$c = $consFc[$d] ?? null; $o = $OBS[$d] ?? null;
			if (!$c || !$o) continue;
			if ($c[0] !== null && $o['tmax'] !== null) {
				$e = $c[0] - $o['tmax'];
				if ($e >= 1.5)  $busts['warm'][] = ['d' => $d, 'k' => 'tx', 'f' => $c[0], 'o' => $o['tmax'], 'e' => $e];
				if ($e <= -1.5) $busts['cold'][] = ['d' => $d, 'k' => 'tx', 'f' => $c[0], 'o' => $o['tmax'], 'e' => $e];
			}
			if ($c[2] !== null && $o['rain'] !== null) {
				$e = $o['rain'] - $c[2];
				if ($e >= 3.0) $busts['soak'][] = ['d' => $d, 'k' => 'rn', 'f' => $c[2], 'o' => $o['rain'], 'e' => $e];
				if ($c[2] >= 2.0 && $o['rain'] < self::WET) $busts['dry'][] = ['d' => $d, 'k' => 'rn', 'f' => $c[2], 'o' => $o['rain'], 'e' => $o['rain'] - $c[2]];
			}
		}
		usort($busts['warm'], fn($a, $b) => $b['e'] <=> $a['e']);
		usort($busts['cold'], fn($a, $b) => $a['e'] <=> $b['e']);
		usort($busts['soak'], fn($a, $b) => $b['e'] <=> $a['e']);
		usort($busts['dry'],  fn($a, $b) => $b['f'] <=> $a['f']);
		foreach ($busts as $k => $list) $busts[$k] = array_slice($list, 0, 5);

		// Series for Forecast vs Actual chart (last 60 observed days in window)
		$chartDays = array_slice($winDays, -60);
		$fvaPayload = [];
		foreach ($chartDays as $d) {
			$row = [
				'd'  => $d,
				'tx' => $OBS[$d]['tmax'],
				'tn' => $OBS[$d]['tmin'],
				'rn' => $OBS[$d]['rain'],
				'm'  => [],
			];
			foreach ($ALL as $m => $meta) {
				$f = $FC[$m][$d] ?? null;
				if ($f) $row['m'][$m] = [$f[0], $f[1], $f[2]];
			}
			$fvaPayload[] = $row;
		}

		// Lead-time decay payload
		$leadPayload = [];
		foreach ($ALL as $m => $meta) {
			$pts = [];
			foreach (array_keys(self::LEADS) as $ld) {
				if (!empty($LEAD[$m][$ld])) {
					$s = $LEAD[$m][$ld];
					$pts[$ld] = [
						'tx'  => $s['tx_mae'] !== null ? round($s['tx_mae'], 2) : null,
						'tn'  => $s['tn_mae'] !== null ? round($s['tn_mae'], 2) : null,
						'csi' => $s['csi'] !== null ? round($s['csi'] * 100, 1) : null,
					];
				}
			}
			$leadPayload[$m] = ['name' => $meta['name'], 'color' => $meta['color'], 'pts' => $pts];
		}

		// Comparison spreads from Open-Meteo 4-model live forecast
		$periods3h = [];
		$daily10d  = [];
		$fcUpdatedStr = '';
		$spread3h = [];
		$spreadDaily = [];

		if ($liveFc && !empty($liveFc['hourly']['time'])) {
			$H = $liveFc['hourly'];
			foreach ($H['time'] as $i => $iso) {
				$ts = (new DateTime($iso, $tz))->getTimestamp();
				$temps = [];
				foreach (array_keys(self::MODELS) as $m) {
					$t = $H["temperature_2m_$m"][$i] ?? null;
					if (is_numeric($t)) $temps[] = (float)$t;
				}
				if (count($temps) >= 2) $spread3h[self::slot($ts)][] = (max($temps) - min($temps)) / 2;
			}
			$D = $liveFc['daily'] ?? [];
			foreach (($D['time'] ?? []) as $i => $ymd) {
				$highs = []; $wet = 0; $total = 0;
				foreach (array_keys(self::MODELS) as $m) {
					$tx = $D["temperature_2m_max_$m"][$i] ?? null;
					$pr = $D["precipitation_sum_$m"][$i] ?? null;
					if (is_numeric($tx)) $highs[] = (float)$tx;
					if (is_numeric($pr)) { $total++; if ((float)$pr >= self::WET) $wet++; }
				}
				$spreadDaily[$ymd] = [
					'spread' => count($highs) >= 2 ? round((max($highs) - min($highs)) / 2, 1) : null,
					'wet'    => $wet,
					'total'  => $total,
				];
			}
		}

		// Headline: blend of the four Open-Meteo deterministic models (no Yr.no).
		$blend = self::buildBlend($liveFc);
		$origMgSeries = null;
		$horizonNote = '';
		$blendModelsNote = '';
		if ($blend) {
			$hours = $blend['hours'];
			$todayStart = (new DateTime($today . ' 00:00:00', $tz))->getTimestamp();
			$tomorrow = (new DateTime($today . ' 12:00:00', $tz))->modify('+1 day')->format('Y-m-d');

			$series = [
				'updated' => $blend['fetched'] ?: time(),
				'source' => 'blend',
				'units' => ['temp' => '°C', 'precip' => 'mm', 'wind' => 'mph', 'pop' => '%', 'cloud' => '%'],
				'colors' => [
					'temp' => '#d34f00', 'dew' => '#0b8043', 'precip' => '#2554c7',
					'pop' => 'rgba(37,84,199,0.28)', 'cloud' => '#5a7a9a', 'wind' => '#c01717', 'gust' => '#c23b86',
				],
				'temp' => [], 'dew' => [], 'tempRange' => [], 'precip' => [], 'precip6h' => [],
				'pop' => [], 'cloud' => [], 'wind' => [], 'gust' => [], 'icons' => [], 'daily' => [],
				'popSource' => 'blend', 'gustSource' => 'blend',
			];
			$minN = 4;
			$dropAt = null;
			foreach ($hours as $ts => $r) {
				if ($ts < $todayStart) continue;
				$ms = $ts * 1000;
				$series['temp'][] = [$ms, round($r['t'], 1)];
				if ($r['dew'] !== null) $series['dew'][] = [$ms, round($r['dew'], 1)];
				if ($r['p'] !== null && $r['p'] > 0) $series['precip'][] = [$ms + 30 * 60 * 1000, round($r['p'], 2)];
				if ($r['pop'] !== null) $series['pop'][] = [$ms, $r['pop']];
				if ($r['c'] !== null) $series['cloud'][] = [$ms, round($r['c'])];
				if ($r['w'] !== null) $series['wind'][] = [$ms, round($r['w'], 1)];
				if ($r['g'] !== null) $series['gust'][] = [$ms, round($r['g'], 1)];
				if ($r['n'] < $minN) { $minN = $r['n']; if ($dropAt === null) $dropAt = $ts; }
			}

			// Daily summaries from the same blended hours (London midnight to midnight).
			$byDay = [];
			foreach ($hours as $ts => $r) {
				if ($ts < $todayStart) continue;
				$byDay[date('Y-m-d', $ts)][] = $r;
			}
			$daily = [];
			$range = [];
			foreach ($byDay as $ymd => $rows) {
				$ds = new DateTime($ymd . ' 00:00:00', $tz);
				$de = (clone $ds)->modify('+1 day');
				$a = $ds->getTimestamp(); $b = $de->getTimestamp();
				$temps = array_map(fn($r) => $r['t'], $rows);
				$precip = array_sum(array_map(fn($r) => $r['p'] ?? 0, $rows));
				$dayA = $a + 6 * 3600; $dayB = min($b, $a + 18 * 3600);
				$dayRows = array_values(array_filter($rows, fn($r) => $r['ts'] >= $dayA && $r['ts'] < $dayB));
				if (!$dayRows) $dayRows = $rows;
				$dayPrecip = array_sum(array_map(fn($r) => $r['p'] ?? 0, $dayRows));
				$dayTemps = array_map(fn($r) => $r['t'], $dayRows);
				$clouds = array_filter(array_map(fn($r) => $r['c'], $dayRows), fn($v) => $v !== null);
				// Daytime conditions, unless the day is wet overall but dry in daytime: then use the wettest 3 hours.
				$condPrecip = $dayPrecip;
				$condRows = $dayRows;
				if ($precip >= self::WET && $dayPrecip < self::WET) {
					$best = null; $bestSum = 0;
					for ($s = $a; $s < $b; $s = self::nextSlot($s)) {
						$e = self::nextSlot($s);
						$sr = array_values(array_filter($rows, fn($r) => $r['ts'] >= $s && $r['ts'] < $e));
						$sum = array_sum(array_map(fn($r) => $r['p'] ?? 0, $sr));
						if ($sum > $bestSum) { $bestSum = $sum; $best = $sr; }
					}
					if ($best) { $condRows = $best; $condPrecip = $bestSum; $dayTemps = array_map(fn($r) => $r['t'], $best); }
				}
				$dayChance = self::periodChance($rows);
				[$desc, $iconName] = self::periodCondition($condRows, $condPrecip, self::mean($dayTemps), $clouds ? self::mean($clouds) : null, $dayChance, true);
				// If the whole day is only a trace, keep the daily condition dry.
				if ($precip < self::WET) [$desc, $iconName] = self::blendCondition($dayRows, 0.0, self::mean(array_map(fn($r) => $r['t'], $dayRows)), $clouds ? self::mean($clouds) : null, true);
				$ws = array_filter(array_map(fn($r) => $r['w'], $rows), fn($v) => $v !== null);
				$gs = array_filter(array_map(fn($r) => $r['g'], $rows), fn($v) => $v !== null);
				$windMean = $ws ? self::mean($ws) : null;
				$gustMax = $gs ? max($gs) : null;
				$hiV = max($temps); $loV = min($temps);
				$hi = (string)(int)round($hiV); $lo = (string)(int)round($loV);
				$alerts = [];
				$windBits = [];
				if ($windMean !== null && $windMean > 20) $windBits[] = 'sustained ' . (int)round($windMean) . ' mph';
				if ($gustMax !== null && $gustMax > 40) $windBits[] = 'gusts ' . (int)round($gustMax) . ' mph';
				if ($windBits) $alerts[] = ['code' => 'wind', 'label' => 'Strong wind', 'detail' => ucfirst(implode(', ', $windBits))];
				if ($precip > 15) $alerts[] = ['code' => 'rain', 'label' => 'Heavy rain', 'detail' => number_format($precip, 0) . ' mm'];
				// Use the same 3-hour periods as the 3-hourly table for winter precipitation alerts.
				$snowHours = 0; $sleetHours = 0; $certainWinter = false;
				for ($s = $a; $s < $b; $s = self::nextSlot($s)) {
					$e = self::nextSlot($s);
					$sr = array_values(array_filter($rows, fn($r) => $r['ts'] >= $s && $r['ts'] < $e));
					if (!$sr) continue;
					$sum = array_sum(array_map(fn($r) => $r['p'] ?? 0, $sr));
					if ($sum < self::WET || $precip < self::WET) continue;
					[$hd] = self::periodCondition($sr, $sum, self::mean(array_map(fn($r) => $r['t'], $sr)), null, self::periodChance($sr), true);
					if (stripos($hd, 'snow') !== false) $snowHours++;
					elseif (stripos($hd, 'sleet') !== false) $sleetHours++;
					else continue;
					if (strpos($hd, 'Chance ') !== 0) $certainWinter = true;
				}
				if (($snowHours || $sleetHours) && stripos($desc, 'snow') === false && stripos($desc, 'sleet') === false && stripos($desc, 'thunder') === false && stripos($desc, 'rain') !== false) {
					$desc = ($snowHours && !$sleetHours) ? 'Rain/snow' : 'Rain/sleet';
					if ($dayChance['total'] > 0 && $dayChance['wet'] * 2 <= $dayChance['total']) $desc = 'Chance ' . strtolower($desc);
					$iconName = 'partly-cloudy-day-sleet';
				}
				if (($snowHours || $sleetHours) && $precip >= self::WET && !preg_match('/snow|sleet|thunder/i', $desc)) {
					// Winter precipitation occurred outside a predominantly dry daytime period.
					if ($dayChance['total'] > 0 && $dayChance['wet'] * 2 <= $dayChance['total']) {
						$desc = ($snowHours >= $sleetHours) ? 'Chance snow' : 'Chance sleet';
					} else {
						$desc = ($snowHours && $sleetHours) ? 'Snow/sleet' : (($snowHours) ? 'Light snow' : 'Light sleet');
					}
					$iconName = ($snowHours >= $sleetHours) ? 'partly-cloudy-day-snow' : 'partly-cloudy-day-sleet';
				}
				if ($snowHours || $sleetHours) {
					$alertLabel = ($snowHours && $sleetHours) ? 'Snow/sleet' : ($sleetHours ? 'Sleet' : 'Snow');
					$uncertain = !$certainWinter || ($dayChance['total'] > 0 && $dayChance['wet'] * 2 <= $dayChance['total']);
					if ($uncertain) $alertLabel = 'Chance ' . strtolower($alertLabel);
					$alerts[] = ['code' => 'snow', 'label' => $alertLabel, 'detail' => ucfirst(($uncertain ? 'Chance of ' : '') . (($snowHours && $sleetHours) ? 'snow and sleet' : ($sleetHours ? 'sleet' : 'snow')) . ($uncertain ? '' : ' forecast'))];
				}
				if ($loV < 0) $alerts[] = ['code' => 'frost', 'label' => 'Frost', 'detail' => 'Min ' . $lo . '°C'];
				if ($hiV > 30) $alerts[] = ['code' => 'heat', 'label' => 'Heat', 'detail' => 'Max ' . $hi . '°C'];

				$icon = self::iconUrl($iconName);
				$label = $ymd === $today ? 'Today' : ($ymd === $tomorrow ? 'Tomorrow' : $ds->format('D j M'));
				$nModels = min(array_map(fn($r) => $r['n'], $rows));
				$d = [
					't' => intdiv($a + $b, 2) * 1000, 'start' => $a * 1000, 'end' => $b * 1000,
					'label' => $label, 'dateLabel' => $ds->format('D j'),
					'desc' => $desc, 'hi' => $hi, 'lo' => $lo,
					'hiLo' => '<span class="fc-mg-hi">' . $hi . '°</span><span class="fc-mg-lo">' . $lo . '°</span>',
					'precip' => $precip >= self::WET ? number_format($precip, 1) . ' mm' : '—',
					'wind' => $windMean !== null ? (int)round($windMean) . ' mph' : '—',
					'gust' => $gustMax !== null ? 'gust ' . (int)round($gustMax) . ' mph' : '',
					'icon' => $icon, 'iconKey' => $iconName, 'alerts' => $alerts,
				];
				$daily[] = $d;
				$series['icons'][] = ['t' => $d['t'], 'start' => $d['start'], 'end' => $d['end'], 'icon' => $icon, 'desc' => $desc, 'step' => 24];
				if ($range) $range[] = null;
				$range[] = [$a * 1000, round($loV, 1), round($hiV, 1)];
				$range[] = [($b - 1) * 1000, round($loV, 1), round($hiV, 1)];

				$modelRain = [];
				foreach (array_keys(self::MODELS) as $m) {
					$sum = null;
					foreach ($rows as $r) {
						$p = $r['m'][$m]['p'] ?? null;
						if ($p !== null) $sum = ($sum ?? 0) + $p;
					}
					$modelRain[$m] = $sum;
				}
				$sp = $spreadDaily[$ymd] ?? null;
				$daily10d[] = [
					'ymd' => $ymd, 'label' => $label, 'desc' => $desc, 'icon' => $icon,
					'hi' => $hi, 'lo' => $lo,
					'rain' => $d['precip'], 'rainVal' => $precip,
					'gust' => $gustMax !== null ? (int)round($gustMax) . ' mph' : '',
					'txSpr' => $sp['spread'] ?? null,
					'modelRain' => $modelRain,
					'nModels' => $nModels,
				];
			}
			$dryDays = [];
			foreach ($daily10d as $dd) if ($dd['rainVal'] < self::WET) $dryDays[$dd['ymd']] = true;
			$series['precip'] = array_values(array_filter($series['precip'], fn($pt) => !isset($dryDays[date('Y-m-d', intdiv((int)$pt[0], 1000))])));
			$series['daily'] = $daily;
			$series['tempRange'] = $range;

			// 3-hourly periods for the next 36 hours, from the same blended hours.
			$nowTs = time();
			$slot = self::slot($nowTs);
			for (; $slot < $nowTs + 36 * 3600; $slot = self::nextSlot($slot)) {
				$next = self::nextSlot($slot);
				$rows = array_values(array_filter($hours, fn($r) => $r['ts'] >= $slot && $r['ts'] < $next));
				if (!$rows) continue;
				$temps = array_map(fn($r) => $r['t'], $rows);
				$precip = array_sum(array_map(fn($r) => $r['p'] ?? 0, $rows));
				$clouds = array_filter(array_map(fn($r) => $r['c'], $rows), fn($v) => $v !== null);
				$mid = intdiv($slot + $next, 2);
				$daytime = ((int)date('G', $mid)) >= 7 && ((int)date('G', $mid)) < 17;
				$periodChance = self::periodChance($rows);
				[$desc, $iconName] = self::periodCondition($rows, $precip, self::mean($temps), $clouds ? self::mean($clouds) : null, $periodChance, $daytime);
				$ws = array_filter(array_map(fn($r) => $r['w'], $rows), fn($v) => $v !== null);
				$gs = array_filter(array_map(fn($r) => $r['g'], $rows), fn($v) => $v !== null);
				$modelRain = [];
				foreach (array_keys(self::MODELS) as $m) {
					$sum = null;
					foreach ($rows as $r) {
						$p = $r['m'][$m]['p'] ?? null;
						if ($p !== null) $sum = ($sum ?? 0) + $p;
					}
					$modelRain[$m] = $sum;
				}
				$periods3h[] = [
					'ts' => $slot, 'label' => date('D H:i', $slot),
					'desc' => $desc, 'icon' => self::iconUrl($iconName),
					'hi' => (string)(int)round(max($temps)), 'lo' => (string)(int)round(min($temps)),
					'rain' => $precip >= self::WET ? number_format($precip, 1) . ' mm' : '—',
					'rainVal' => $precip,
					'spread' => !empty($spread3h[$slot]) ? round((float)self::mean($spread3h[$slot]), 2) : null,
					'pop' => $periodChance['pop'],
					'wind' => $ws ? (int)round((float)self::mean($ws)) : null,
					'gust' => $gs ? (int)round(max($gs)) : null,
					'modelRain' => $modelRain,
				];
			}
			if ($blend['fetched']) $fcUpdatedStr = date('H:i T, j M', $blend['fetched']);
			if ($dropAt !== null) {
				$horizonNote = 'From ' . date('D j M, H:i', $dropAt) . ' only ' . $minN . ' of the 4 models still reach that far ahead, so the blend uses those.';
			}
			$origMgSeries = $series;
		}

		// Per-model hourly series for the Model spread section
		$spreadPayload = [];
		if ($liveFc && !empty($liveFc['hourly']['time'])) {
			$H = $liveFc['hourly'];
			$nowTs = time();
			$startFloor = $nowTs - ($nowTs % 3600);
			foreach ($H['time'] as $i => $iso) {
				$ts = (new DateTime($iso, $tz))->getTimestamp();
				if ($ts === false || $ts < $startFloor) continue;
				$row = ['ts' => $ts, 't' => [], 'pr' => []];
				foreach (array_keys(self::MODELS) as $m) {
					$t = $H["temperature_2m_$m"][$i] ?? null;
					$pr = $H["precipitation_$m"][$i] ?? null;
					$row['t'][$m]  = is_numeric($t) ? round((float)$t, 1) : null;
					$row['pr'][$m] = is_numeric($pr) ? round((float)$pr, 2) : null;
				}
				$spreadPayload[] = $row;
			}
		}

		$ensPayload = [];
		$ensMeta = [];
		$ensDaily = [];
		if ($ensRaw) {
			foreach (self::ENS_MODELS as $em => $emName) {
				$bins = self::ensembleBins($ensRaw, $em);
				if ($bins) {
					$ensPayload[$em] = $bins;
					$ensMeta[$em] = ['name' => $emName, 'members' => $bins[0]['n']];
					$ensDaily[$em] = self::ensembleDaily($ensRaw, $em);
				}
			}
		}
		$ensFetchedStr = !empty($ensRaw['fetched'])
			? date('H:i T, j M', (int)$ensRaw['fetched']) . (!empty($ensRaw['_stale']) ? ' (cached)' : '')
			: '';
		$headlineName = 'model blend (UKMO, ECMWF IFS, ICON, GFS)';
		$spreadFetchedStr = !empty($liveFc['_fetched'])
			? date('H:i T, j M', (int)$liveFc['_fetched']) . (!empty($liveFc['_stale']) ? ' (cached; refresh failed)' : '')
			: '';
		$tableDays = array_reverse(array_slice($winDays, -30));

		// ---- Render HTML ----
		self::renderStyles();
?>
<h1>Latest Forecasts and Weather Maps</h1>

<p><b>NB:</b> NW3 is an observation site, so detailed forecasts are gratefully pulled from external providers.
	High-quality forecasting relies on running sophisticated computer models on large supercomputers using data from a wide array of sources, including land-based observations sites like this one.
	A fuller discussion is on the <a href="wx8.php#Forecasting" title="Found on the about page">about page</a>.
</p>

<?php if ($winner !== null && !empty($S[$winner])):
	$wMeta = $ALL[$winner];
	$wS = $S[$winner];
	$bmMeta = $bestModel ? $ALL[$bestModel] : null;
?>
<div class="wx5-strip">
	<div class="wx5-strip-pills">
		<b>Hampstead model check (last <?= $daysWin ?>d):</b>
		<span class="wx5-pill"><span class="wx5-dot" style="background:<?= $wMeta['color'] ?>"></span>#1 overall: <b><?= self::h($wMeta['name']) ?></b> (Tmax MAE <?= self::fmt($wS['tx_mae']) ?>&nbsp;&deg;C)</span>
		<?php if ($bmMeta && $bestModel !== $winner): ?>
		<span class="wx5-pill"><span class="wx5-dot" style="background:<?= $bmMeta['color'] ?>"></span>Best single model: <b><?= self::h($bmMeta['name']) ?></b> (<?= self::fmt($S[$bestModel]['tx_mae']) ?>&nbsp;&deg;C)</span>
		<?php endif; ?>
		<?php if ($wS['acc'] !== null): ?>
		<span class="wx5-pill">Wet-day accuracy: <b><?= round($wS['acc'] * 100) ?>%</b></span>
		<?php endif; ?>
	</div>
	<a class="wx5-jump" href="#model-accuracy">Model accuracy &amp; 1&ndash;5d skill &darr;</a>
</div>
<?php endif; ?>

<?php Forecast::renderDiscussion(); ?>

<?php Forecast::renderFavouriteLinks(); ?>

<?php if ($origMgSeries) { Charts::assets(); } ?>

<div id="widgets" class="fc-widgets">
	<div class="fc-meteogram-wrap wx5-orig-mg" id="meteogram">
		<div class="wx5-mg-head">
			<h2>Hampstead 10-day meteogram</h2>
			<div class="wx5-seg" id="omg-range" role="group" aria-label="Meteogram range">
				<button type="button" data-range="48">48hr</button>
				<button type="button" data-range="120">5d</button>
				<button type="button" data-range="240" class="active">10d</button>
			</div>
		</div>
		<?php
		$mgNote = 'Headline forecast for the meteogram and both forecast tables: <b>our blend of four models</b> (UKMO, ECMWF IFS, ICON and GFS, via Open-Meteo).';
		if ($horizonNote !== '') $mgNote .= ' ' . self::h($horizonNote);
		if ($fcUpdatedStr !== '') $mgNote .= ' Forecast updated ' . self::h($fcUpdatedStr) . '.';
		?>
		<p class="hm-break-note"><?php echo $mgNote; ?> Use <b>48hr</b>, <b>5d</b> or <b>10d</b> to change the range shown.</p>
		<?php if ($origMgSeries): ?>
		<div class="fc-mg-scroll">
			<div id="nw3mg" class="wxchart fc-meteogram wxchart-loading" style="min-height:1040px;"></div>
		</div>
		<?php else: ?>
		<p class="wx5-note-muted">The meteogram is temporarily unavailable.</p>
		<?php endif; ?>
	</div>

	<div class="wx5-card">
		<div class="wx5-controls" style="margin-bottom:6px">
			<h2 style="margin:0">Forecast for NW3 <small>(<?= self::h($headlineName) ?>, same forecast as the meteogram)</small></h2>
			<div class="wx5-seg" id="fc-tbl-tabs">
				<button type="button" data-pane="fc-3h" class="active">Next 36 hours (3-hourly)</button>
				<button type="button" data-pane="fc-10d">10-day daily outlook</button>
			</div>
		</div>

		<p class="wx5-note-muted" style="margin:0 0 10px">
			<b>Headline: <?= self::h($headlineName) ?>.</b> Temperature, dew point, cloud, wind and gusts are the mean of the available models; rain is their median. All times are London time; days run from midnight to midnight.
			The daily outlook and meteogram show each day's representative conditions; the 3-hour table shows how conditions change within the day.
			Conditions and icons are derived from the models' precipitation, temperature, cloud and weather codes. Less than 0.2&nbsp;mm in a period or day is shown as dry. The rain chance is the share of available models with at least 0.2&nbsp;mm over that period; at 50% or less, forecast precipitation is labelled &ldquo;Chance rain&rdquo; (or snow/sleet).
			The rain spread bars show each model's rainfall for that row (colours as in the legend below the tables); the black tick marks the blend.<?= $horizonNote !== '' ? ' ' . self::h($horizonNote) : '' ?> <?= $daily10d ? 'Daily forecast available for ' . count($daily10d) . ' days, matching the meteogram.' : '' ?>
			<?= $fcUpdatedStr !== '' ? 'Forecast updated ' . self::h($fcUpdatedStr) . '.' : '' ?>
		</p>
		<div class="wx5-pane active" id="fc-3h">
			<div class="wx5-tbl-scroll">
				<table class="wx5-fc-tbl">
					<thead>
						<tr>
							<th>Period</th>
							<th>Conditions</th>
							<th class="num">Temp</th>
							<th class="num" title="Spread among UKMO, ECMWF IFS, ICON and GFS from Open-Meteo">4-model spread</th>
							<th class="num">Rain (chance)</th>
							<th>Rain spread by model</th>
							<th class="num">Wind / Gust</th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ($periods3h as $p):
						$sprCls = $p['spread'] === null ? '' : ($p['spread'] <= 0.6 ? 'tight' : ($p['spread'] <= 1.4 ? 'med' : 'wide'));
					?>
						<tr data-ts="<?= (int)$p['ts'] ?>">
							<td><b><?= self::h($p['label']) ?></b></td>
							<td class="wx5-cond"><?php if ($p['icon'] !== ''): ?><img class="wx5-fc-icon" src="<?= self::h($p['icon']) ?>" alt="" width="28" height="28"><?php endif; ?><?= self::h($p['desc']) ?></td>
							<td class="num"><b><?= self::h($p['hi']) ?>&deg;</b> / <?= self::h($p['lo']) ?>&deg;C</td>
							<td class="num"><?= $p['spread'] !== null ? '<span class="wx5-spr ' . $sprCls . '">&plusmn;' . number_format($p['spread'], 1) . '&deg;C</span>' : '&ndash;' ?></td>
							<td class="num"><?= $p['rain'] !== '—' && $p['rain'] !== '' ? ('<b>' . self::h($p['rain']) . '</b>') : '&mdash;' ?><?= $p['pop'] !== null ? (' <small style="color:#556">(' . $p['pop'] . '%)</small>') : '' ?></td>
							<td><?= self::rainBars($p['modelRain'] ?? [], $p['rainVal'] ?? null) ?></td>
							<td class="num"><?= $p['wind'] !== null ? ((int)$p['wind'] . ' / ' . ($p['gust'] !== null ? (int)$p['gust'] : '&ndash;') . ' mph') : '&mdash;' ?></td>
						</tr>
					<?php endforeach; ?>
					<?php if (!$periods3h): ?><tr><td colspan="6">Forecast data temporarily unavailable.</td></tr><?php endif; ?>
					</tbody>
				</table>
			</div>
		</div>

		<div class="wx5-pane" id="fc-10d">
			<div class="wx5-tbl-scroll">
				<table class="wx5-fc-tbl">
					<thead>
						<tr>
							<th>Day</th>
							<th>Conditions</th>
							<th class="num">High / Low</th>
							<th class="num" title="Spread of daily highs among UKMO, ECMWF IFS, ICON and GFS from Open-Meteo">4-model high spread</th>
							<th class="num">Rain</th>
							<th>Rain spread by model</th>
							<th class="num">Max gust</th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ($daily10d as $d):
						$sprCls = $d['txSpr'] === null ? '' : ($d['txSpr'] <= 0.8 ? 'tight' : ($d['txSpr'] <= 1.8 ? 'med' : 'wide'));
					?>
						<tr data-date="<?= self::h($d['ymd']) ?>">
							<td><b><?= self::h($d['label']) ?></b></td>
							<td class="wx5-cond"><?php if ($d['icon'] !== ''): ?><img class="wx5-fc-icon" src="<?= self::h($d['icon']) ?>" alt="" width="28" height="28"><?php endif; ?><?= self::h($d['desc']) ?></td>
							<td class="num"><b><?= self::h($d['hi']) ?>&deg;</b> / <?= self::h($d['lo']) ?>&deg;C</td>
							<td class="num"><?= $d['txSpr'] !== null ? '<span class="wx5-spr ' . $sprCls . '">&plusmn;' . number_format($d['txSpr'], 1) . '&deg;C</span>' : '&ndash;' ?></td>
							<td class="num"><?= $d['rain'] !== '—' && $d['rain'] !== '' ? ('<b>' . self::h($d['rain']) . '</b>') : '&mdash;' ?></td>
							<td><?= self::rainBars($d['modelRain'] ?? [], $d['rainVal'] ?? null) ?></td>
							<td class="num"><?= $d['gust'] !== '' ? self::h($d['gust']) : '&mdash;' ?></td>
						</tr>
					<?php endforeach; ?>
					<?php if (!$daily10d): ?><tr><td colspan="6">Forecast data temporarily unavailable.</td></tr><?php endif; ?>
					</tbody>
				</table>
			</div>
		</div>
	</div>

	<p class="wx5-rb-legend"><span>Rain spread by model:</span><?php foreach (self::MODELS as $mk => $mm): ?><span><i style="background:<?= $mm['color'] ?>"></i><?= self::h($mm['name']) ?></span><?php endforeach; ?><span><b></b>blend</span><span>Bar height is scaled to the wettest model in that row (at least 1 mm); the figures are the lowest&ndash;highest model totals.</span></p>

	<div class="wx5-card" id="model-spread">
		<div class="wx5-controls" style="margin-bottom:6px">
			<h2 style="margin:0">Model spread <small>(comparison of Open-Meteo models)</small></h2>
			<div class="wx5-seg" id="sp-range" role="group" aria-label="Model spread range">
				<button type="button" data-hrs="48">48hr</button>
				<button type="button" data-hrs="120">5d</button>
				<button type="button" data-hrs="240" class="active">10d</button>
			</div>
		</div>
		<p class="wx5-note-muted" style="margin-top:0;margin-bottom:8px">
			<b>Comparison only:</b> these forecasts may differ from the headline <b><?= self::h($headlineName) ?></b> forecast used in the meteogram and forecast tables.
			Each coloured line is one deterministic model (UKMO, ECMWF IFS, ICON, GFS) from Open-Meteo<?= $spreadFetchedStr ? ', fetched ' . self::h($spreadFetchedStr) : '' ?>; the shaded band runs from the lowest to the highest of those four models. The thick teal dashed line is the headline temperature for reference.
			A narrow band means the models agree; a widening band means the forecast is less certain. Hover or tap for values.
		</p>
		<h3 class="wx5-sub">Temperature: model differences</h3>
		<div class="wx5-svg-wrap wx5-sp-scroll" id="sp-temp-wrap">
			<svg id="sp-temp-svg" viewBox="0 0 900 260" role="img" aria-label="Temperature forecast by model with model spread band"></svg>
			<div class="wx5-tip" id="sp-temp-tip"></div>
		</div>
		<h3 class="wx5-sub">Rain: model differences <small>(3-hourly totals)</small></h3>
		<div class="wx5-svg-wrap wx5-sp-scroll" id="sp-rain-wrap">
			<svg id="sp-rain-svg" viewBox="0 0 900 230" role="img" aria-label="Three-hourly rainfall forecast by model"></svg>
			<div class="wx5-tip" id="sp-rain-tip"></div>
		</div>
		<div class="wx5-legend" id="sp-legend">
			<span><i class="band"></i>Lowest&ndash;highest model</span>
			<?php foreach (self::MODELS as $mk => $mm): ?>
			<span><i style="background:<?= $mm['color'] ?>"></i><?= self::h($mm['name']) ?></span>
			<?php endforeach; ?>
			<span><i style="background:#333;height:2px"></i>Four-model mean</span>
			<?php if ($origMgSeries): ?><span><i style="background:#008080;height:4px"></i>Headline: <?= self::h($headlineName) ?> (temperature chart)</span><?php endif; ?>
		</div>

		<div class="wx5-controls" style="margin:18px 0 6px">
			<h3 class="wx5-sub" style="margin:0">Ensemble rain spread: 3-hourly heatmap</h3>
			<div class="wx5-ens-ctrls">
				<div class="wx5-seg" id="ens-model" role="group" aria-label="Ensemble model">
					<?php $firstEns = true; foreach ($ensMeta as $em => $mi): ?>
					<button type="button" data-ens="<?= self::h($em) ?>"<?= $firstEns ? ' class="active"' : '' ?>><?= self::h($mi['name']) ?> <small>(<?= (int)$mi['members'] ?>)</small></button>
					<?php $firstEns = false; endforeach; ?>
					<?php if (count($ensMeta) > 1): ?><button type="button" data-ens="avg">Averaged</button><?php endif; ?>
				</div>
				<div class="wx5-seg" id="ens-range" role="group" aria-label="Ensemble range">
					<button type="button" data-days="5">5 days</button>
					<button type="button" data-days="10" class="active">10 days</button>
				</div>
			</div>
		</div>
		<?php if ($ensPayload): ?>
		<p class="wx5-note-muted" style="margin-top:0;margin-bottom:8px">
			Each column is a 3-hour slot. Rows show the spread of 3-hourly rainfall across the ensemble members, from the wettest 10% of members (90th percentile) down to the driest 10% (10th percentile), plus the chance that the slot brings at least 0.2&nbsp;mm. The number in each cell is that row's 3-hour rainfall in mm (&middot; = dry). The outlined <b>Median</b> row is the middle member. <b>Averaged</b> averages these rows across the ensemble models; <b>5 days</b> / <b>10 days</b> changes the range. Darker blue means more rain; hover or tap a cell for details.
			The daily total row covers each full London day, midnight to midnight. It is calculated from each ensemble member's daily total, so it may differ from the sum of the 3-hourly medians.
			Comparison only, separate from the headline <?= self::h($headlineName) ?> forecast. Source: Open-Meteo Ensemble API<?= $ensFetchedStr ? ', updated ' . self::h($ensFetchedStr) : '' ?>.
		</p>
		<div class="wx5-ens-scroll">
			<div class="wx5-ens" id="ens-heat"></div>
		</div>
		<div class="wx5-ens-scale" id="ens-scale"></div>
		<div class="wx5-tip wx5-tip-fixed" id="ens-tip"></div>
		<?php else: ?>
		<p class="wx5-note-muted">Ensemble precipitation data is temporarily unavailable.</p>
		<?php endif; ?>
	</div>

	<?php Forecast::renderPressureChart(); ?>

	<div class="wx5-card" id="model-accuracy">
		<div class="wx5-controls" style="margin-bottom:6px">
			<h2 style="margin:0">Model accuracy at Hampstead <small>(<?= count($winDays) ?> observed days, <?= date('j M Y', strtotime($winStart)) ?>&ndash;<?= date('j M Y', strtotime($end)) ?>)</small></h2>
			<div class="wx5-seg">
				<?php foreach ([30 => '30 days', 90 => '90 days', 365 => '365 days'] as $dw => $lbl): ?>
				<a href="?days=<?= $dw ?>#model-accuracy" class="<?= $daysWin === $dw ? 'active' : '' ?>"><?= $lbl ?></a>
				<?php endforeach; ?>
			</div>
		</div>
		<p class="wx5-note-muted" style="margin-top:0">
			Historical comparison: UKMO, ECMWF IFS, ICON, GFS and their four-model consensus. The headline <?= self::h($headlineName) ?> forecast is not scored here.
			Scored live against Hampstead NW3 station observations.
			<b>Lead time:</b> the League Table and Forecast vs Actual use Open-Meteo&rsquo;s Historical Forecast (same-day / 0&ndash;6&nbsp;h stitched earliest-run hours); <b>Lead-time decay</b> uses Previous Runs (1, 2, 3 and 5 days ahead).
		</p>

		<?php
		$txBest = $BEST['tx_mae'];
		$csiBest = $BEST['csi'];
		$warmestBiasM = null; $warmestBiasV = null;
		foreach (array_keys(self::MODELS) as $m) {
			if (($S[$m]['tx_bias'] ?? null) !== null && ($warmestBiasV === null || abs($S[$m]['tx_bias']) > abs($warmestBiasV))) {
				$warmestBiasV = $S[$m]['tx_bias']; $warmestBiasM = $m;
			}
		}
		?>
		<div class="wx5-kpis">
			<div class="wx5-kpi">
				<div class="wx5-kpi-lbl">Overall leader</div>
				<div class="wx5-kpi-val"><?= $winner ? self::h($ALL[$winner]['name']) : '&ndash;' ?></div>
				<div class="wx5-kpi-sub">Best avg rank across temp, rain &amp; gusts</div>
			</div>
			<div class="wx5-kpi">
				<div class="wx5-kpi-lbl">Sharpest highs</div>
				<div class="wx5-kpi-val"><?= $txBest ? self::h($ALL[$txBest]['name']) . ' ' . self::fmt($S[$txBest]['tx_mae']) . '&deg;C' : '&ndash;' ?></div>
				<div class="wx5-kpi-sub">Mean absolute error on daily Tmax</div>
			</div>
			<div class="wx5-kpi">
				<div class="wx5-kpi-lbl">Best rain skill</div>
				<div class="wx5-kpi-val"><?= $csiBest ? self::h($ALL[$csiBest]['name']) . ' ' . round(($S[$csiBest]['csi'] ?? 0) * 100) . '%' : '&ndash;' ?></div>
				<div class="wx5-kpi-sub">Wet-day CSI (&ge;0.2 mm threshold)</div>
			</div>
			<div class="wx5-kpi">
				<div class="wx5-kpi-lbl">Largest Tmax bias</div>
				<div class="wx5-kpi-val"><?= $warmestBiasM ? self::h($ALL[$warmestBiasM]['name']) . ' ' . self::sgn($warmestBiasV) . '&deg;C' : '&ndash;' ?></div>
				<div class="wx5-kpi-sub"><?= ($warmestBiasV !== null && $warmestBiasV > 0) ? 'Runs warmer than NW3' : 'Runs cooler than NW3' ?></div>
			</div>
		</div>

		<div class="wx5-seg" id="ver-tabs" style="margin-bottom:12px">
			<button type="button" data-pane="ver-fva" class="active">Forecast vs actual</button>
			<button type="button" data-pane="ver-league">League table</button>
			<button type="button" data-pane="ver-decay">Lead-time decay (1&ndash;5d)</button>
			<button type="button" data-pane="ver-misses">Biggest misses &amp; daily log</button>
		</div>

		<div class="wx5-pane active" id="ver-fva">
			<div class="wx5-controls">
				<div class="wx5-seg" id="fva-metric">
					<button type="button" data-k="tx" class="active">High temp (&deg;C)</button>
					<button type="button" data-k="tn">Low temp (&deg;C)</button>
					<button type="button" data-k="rn">Rainfall (mm)</button>
				</div>
				<div class="wx5-chips" id="fva-models">
					<button type="button" class="wx5-chip" data-m="consensus"><span class="sw" style="background:<?= self::CONS['color'] ?>"></span>Consensus</button>
					<?php foreach (self::MODELS as $mk => $mm): ?>
					<button type="button" class="wx5-chip" data-m="<?= self::h($mk) ?>"><span class="sw" style="background:<?= $mm['color'] ?>"></span><?= self::h($mm['name']) ?></button>
					<?php endforeach; ?>
				</div>
			</div>
			<div class="wx5-svg-wrap" id="fva-wrap">
				<svg id="fva-svg" viewBox="0 0 820 280" role="img" aria-label="Forecast vs actual at Hampstead"></svg>
				<div class="wx5-tip" id="fva-tip"></div>
			</div>
			<p class="wx5-note-muted">Solid black line/bars = Hampstead NW3 observed. Click any day to open its Daily Report.</p>
		</div>

		<div class="wx5-pane" id="ver-league">
			<div class="wx5-tbl-scroll">
				<table class="wx5-league">
					<thead>
						<tr>
							<th>Model</th>
							<th>Tmax MAE</th>
							<th>Tmax bias</th>
							<th>Tmin MAE</th>
							<th>Tmin bias</th>
							<th>Mean MAE</th>
							<th>Wet CSI</th>
							<th>Wet Acc</th>
							<th>Rain bias</th>
							<th>Gust MAE</th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ($leagueOrder as $m):
						$meta = $ALL[$m]; $s = $S[$m];
						$bCls = fn(?float $v) => $v === null ? '' : ($v > 0.15 ? 'wx5-bias-w' : ($v < -0.15 ? 'wx5-bias-c' : ''));
					?>
						<tr class="<?= $m === 'consensus' ? 'is-cons' : '' ?>">
							<td><span class="wx5-dot" style="background:<?= $meta['color'] ?>;margin-right:6px"></span><b><?= self::h($meta['name']) ?></b> <small style="color:#667">(<?= $s['n'] ?>d)</small></td>
							<td class="<?= $BEST['tx_mae'] === $m ? 'best' : '' ?>"><?= self::fmt($s['tx_mae']) ?>&deg;</td>
							<td class="<?= $bCls($s['tx_bias']) ?>"><?= self::sgn($s['tx_bias']) ?>&deg;</td>
							<td class="<?= $BEST['tn_mae'] === $m ? 'best' : '' ?>"><?= self::fmt($s['tn_mae']) ?>&deg;</td>
							<td class="<?= $bCls($s['tn_bias']) ?>"><?= self::sgn($s['tn_bias']) ?>&deg;</td>
							<td class="<?= $BEST['tm_mae'] === $m ? 'best' : '' ?>"><?= self::fmt($s['tm_mae']) ?>&deg;</td>
							<td class="<?= $BEST['csi'] === $m ? 'best' : '' ?>"><?= $s['csi'] !== null ? round($s['csi'] * 100) . '%' : '&ndash;' ?></td>
							<td class="<?= $BEST['acc'] === $m ? 'best' : '' ?>"><?= $s['acc'] !== null ? round($s['acc'] * 100) . '%' : '&ndash;' ?></td>
							<td class="<?= $BEST['rain_bias'] === $m ? 'best' : '' ?>"><?= self::sgn($s['rain_bias'], 0) ?> mm</td>
							<td class="<?= $BEST['g_mae'] === $m ? 'best' : '' ?>"><?= $s['g_mae'] !== null ? self::fmt($s['g_mae']) . ' mph' : '&ndash;' ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<p class="wx5-note-muted">Green cells mark the best score in each column. Bias = forecast &minus; observed (positive = model warmer or wetter than Hampstead NW3). Wet day = &ge;0.2 mm.</p>
		</div>

		<div class="wx5-pane" id="ver-decay">
			<div class="wx5-controls">
				<div class="wx5-seg" id="decay-metric">
					<button type="button" data-k="tx" class="active">Tmax MAE (&deg;C)</button>
					<button type="button" data-k="tn">Tmin MAE (&deg;C)</button>
					<button type="button" data-k="csi">Wet-day CSI (%)</button>
				</div>
				<span class="wx5-note-muted" style="margin:0">Based on <?= count($leadDays) ?> recent days of Open-Meteo Previous Runs (1, 2, 3 &amp; 5-day leads).</span>
			</div>
			<div class="wx5-svg-wrap" id="decay-wrap">
				<svg id="decay-svg" viewBox="0 0 820 270" role="img" aria-label="Forecast lead-time skill decay chart"></svg>
				<div class="wx5-tip" id="decay-tip"></div>
			</div>
		</div>

		<div class="wx5-pane" id="ver-misses">
			<div class="wx5-busts">
				<?php
				$bMeta = [
					'warm' => 'Too warm (high forecast above NW3)',
					'cold' => 'Too cold (high forecast below NW3)',
					'soak' => 'Unexpected soakings (wetter than forecast)',
					'dry'  => 'Dry busts (rain forecast, stayed dry)',
				];
				foreach ($bMeta as $bk => $bTitle):
				?>
				<div class="wx5-bust">
					<h3><?= self::h($bTitle) ?></h3>
					<ol>
						<?php foreach ($busts[$bk] as $b): ?>
						<li><?= self::dlink($b['d']) ?>:
							<?php if ($b['k'] === 'rn'): ?>
								<b><?= self::fmt($b['o']) ?> mm</b> fell vs <b><?= self::fmt($b['f']) ?> mm</b> consensus
							<?php else: ?>
								<b><?= self::fmt($b['o']) ?>&deg;C</b> vs <b><?= self::fmt($b['f']) ?>&deg;C</b> consensus (<?= self::sgn($b['e']) ?>&deg;)
							<?php endif; ?>
						</li>
						<?php endforeach; ?>
						<?php if (!$busts[$bk]): ?><li style="color:#667">None in this window.</li><?php endif; ?>
					</ol>
				</div>
				<?php endforeach; ?>
			</div>

			<div class="wx5-controls" style="margin-bottom:6px">
				<b style="font-size:13.5px;color:#05664A">Day-by-day verification (last <?= count($tableDays) ?> days)</b>
				<div class="wx5-seg" id="log-metric">
					<button type="button" data-k="0" class="active">High temp</button>
					<button type="button" data-k="1">Low temp</button>
					<button type="button" data-k="2">Rainfall</button>
				</div>
			</div>
			<div class="wx5-tbl-scroll">
				<table class="wx5-daylog" id="daylog-tbl">
					<thead>
						<tr>
							<th>Date</th>
							<th>NW3 Actual</th>
							<?php foreach ($ALL as $m => $meta): ?>
							<th><span class="wx5-dot" style="background:<?= $meta['color'] ?>;margin-right:4px"></span><?= self::h($meta['name']) ?></th>
							<?php endforeach; ?>
						</tr>
					</thead>
					<tbody id="daylog-body"></tbody>
				</table>
			</div>
		</div>
	</div>
</div>

<script>
(function(){
  const HEAD_TEMP = new Map((<?= json_encode($origMgSeries['temp'] ?? [], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>).filter(p => p && p[1] != null).map(p => [Math.round(p[0] / 1000), p[1]]));
  const FVA = <?= json_encode($fvaPayload, JSON_UNESCAPED_SLASHES) ?>;
  const LEAD = <?= json_encode($leadPayload, JSON_UNESCAPED_SLASHES) ?>;
  const MODELS = <?= json_encode(self::MODELS, JSON_UNESCAPED_SLASHES) ?>;
  const ALL_META = <?= json_encode($ALL, JSON_UNESCAPED_SLASHES) ?>;
  const DAYLOG = <?= json_encode(array_map(function($d) use ($OBS, $FC, $ALL) {
      $mvals = [];
      foreach (array_keys($ALL) as $m) $mvals[$m] = $FC[$m][$d] ?? [null, null, null, null];
      return ['d' => $d, 'lbl' => date('D j M', strtotime($d)), 'o' => [$OBS[$d]['tmax'], $OBS[$d]['tmin'], $OBS[$d]['rain']], 'm' => $mvals];
  }, $tableDays), JSON_UNESCAPED_SLASHES) ?>;

  const NS = 'http://www.w3.org/2000/svg';
  function dayUrl(d) {
    const p = String(d).split('-');
    return 'wxhistday.php?year=' + (+p[0]) + '&month=' + (+p[1]) + '&day=' + (+p[2]);
  }
  function el(tag, attrs, parent) {
    const n = document.createElementNS(NS, tag);
    for (const k in attrs) n.setAttribute(k, attrs[k]);
    if (parent) parent.appendChild(n);
    return n;
  }
  function txt(s, attrs, parent) {
    const n = el('text', attrs, parent);
    n.textContent = s;
    return n;
  }
  function fmtDay(ts) {
    const d = new Date(ts * 1000);
    return d.toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' });
  }
  function fmtDT(ts) {
    const d = new Date(ts * 1000);
    return d.toLocaleDateString('en-GB', { timeZone: 'Europe/London', weekday: 'short', day: 'numeric', month: 'short' }) + ' ' +
           d.toLocaleTimeString('en-GB', { timeZone: 'Europe/London', hour: '2-digit', minute: '2-digit', hour12: false });
  }

  // ---- Generic tab wiring ----
  function wireTabs(segId, paneSelector) {
    const seg = document.getElementById(segId);
    if (!seg) return;
    seg.querySelectorAll('button[data-pane]').forEach(btn => {
      btn.addEventListener('click', () => {
        seg.querySelectorAll('button').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
        const id = btn.dataset.pane;
        document.querySelectorAll(paneSelector).forEach(p => p.classList.toggle('active', p.id === id));
        if (id === 'ver-decay') renderDecay();
        if (id === 'ver-fva') renderFva();
      });
    });
  }
  wireTabs('fc-tbl-tabs', '#fc-3h, #fc-10d');
  wireTabs('ver-tabs', '#ver-league, #ver-decay, #ver-fva, #ver-misses');


  // ---- 1. Original main-site meteogram: 48hr / 5d / 10d range ----
  const OMG = <?= json_encode($origMgSeries, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  (function origMeteogram(){
    const seg = document.getElementById('omg-range');
    if (!OMG || !window.NW3 || typeof NW3.meteogramChart !== 'function' || !document.getElementById('nw3mg')) return;
    let full = null;
    function mgCharts(){
      return (Highcharts.charts || []).filter(c => c && c.renderTo && /^nw3mg-/.test(c.renderTo.id));
    }
    function applyRange(hrs){
      const cs = mgCharts();
      if (!cs.length) return;
      if (!full) {
        const ax = cs[0].xAxis[0];
        full = { min: ax.min, max: ax.max };
      }
      let min = full.min, max = full.max;
      if (hrs < 240) {
        // Start at the beginning of today (London) so the daily header rows line up with day columns.
        const parts = new Intl.DateTimeFormat('en-GB', { timeZone: 'Europe/London', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).formatToParts(new Date(full.min));
        const hh = +parts.find(p => p.type === 'hour').value, mm = +parts.find(p => p.type === 'minute').value;
        const dayStart = full.min - ((hh * 60 + mm) % 1440) * 60000;
        min = Math.max(full.min, dayStart);
        max = Math.min(full.max, dayStart + hrs * 3600000);
      }
      const step = hrs <= 48 ? 3 : (hrs <= 120 ? 6 : 24);
      const ticks = [];
      const first = Math.ceil(min / 3600000) * 3600000;
      // align ticks to London clock hours
      const lp = new Intl.DateTimeFormat('en-GB', { timeZone: 'Europe/London', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).formatToParts(new Date(first));
      const lh = +lp.find(p => p.type === 'hour').value;
      let t = first + ((step - (lh % step)) % step) * 3600000;
      for (; t <= max; t += step * 3600000) ticks.push(t);
      cs.forEach(c => {
        const ax = c.xAxis[0];
        const isBottom = /-wind$/.test(c.renderTo.id);
        ax.update({
          tickPositions: ticks,
          labels: { formatter: function(){
            const d = new Date(this.value);
            if (step === 24) return Highcharts.dateFormat('%a %e', this.value);
            const h = Highcharts.dateFormat('%H', this.value);
            return (h === '00') ? Highcharts.dateFormat('%a %e', this.value) : h + ':00';
          }}
        }, false);
        ax.setExtremes(min, max, false, false, { trigger: 'syncExtremes' });
        c.redraw(false);
      });
      const scroller = document.querySelector('.wx5-orig-mg .fc-mg-scroll');
      if (scroller) scroller.scrollLeft = 0;
    }
    try { NW3.meteogramChart('nw3mg', OMG); } catch (e) { console.error('meteogram', e); return; }
    if (seg) seg.querySelectorAll('button').forEach(btn => {
      btn.addEventListener('click', () => {
        seg.querySelectorAll('button').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
        applyRange(parseInt(btn.dataset.range, 10));
      });
    });
    window.addEventListener('resize', () => {
      const a = seg && seg.querySelector('button.active');
      if (a) setTimeout(() => applyRange(parseInt(a.dataset.range, 10)), 150);
    });
  })();

  // ---- 1b. Model spread: temperature & rain model differences ----
  const SP = <?= json_encode($spreadPayload, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>;
  const ENS = <?= json_encode($ensPayload, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>;
  const ENS_DAILY = <?= json_encode($ensDaily, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>;
  const ENS_META = <?= json_encode($ensMeta, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>;
  let spHrs = 240;
  const londonFmt = new Intl.DateTimeFormat('en-GB', { timeZone: 'Europe/London', weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' });
  const londonDayFmt = new Intl.DateTimeFormat('en-GB', { timeZone: 'Europe/London', weekday: 'short', day: 'numeric' });
  const londonHourFmt = new Intl.DateTimeFormat('en-GB', { timeZone: 'Europe/London', hour: '2-digit', hourCycle: 'h23' });
  function lonHour(ts){ return parseInt(londonHourFmt.format(new Date(ts * 1000)), 10); }
  function niceMax(v){ if (v <= 1) return 1; if (v <= 2) return 2; if (v <= 5) return 5; return Math.ceil(v / 5) * 5; }

  function drawTimeAxis(svg, x0, x1, t0, t1, yBottom, yTop, hrs){
    const span = Math.max(1, t1 - t0);
    const X = t => x0 + (t - t0) / span * (x1 - x0);
    // day boundaries
    for (let t = t0; t <= t1 + 3600; t += 3600) {
      if (lonHour(t) === 0 && t > t0) {
        el('line', { x1: X(t), x2: X(t), y1: yTop, y2: yBottom, stroke: '#d5dfd6', 'stroke-width': 1 }, svg);
      }
    }
    const labelStep = hrs <= 48 ? 6 : (hrs <= 120 ? 24 : 24);
    let lastLabelX = -1e9;
    for (let t = Math.ceil(t0 / 3600) * 3600; t <= t1; t += 3600) {
      const h = lonHour(t);
      const isDay = h === 0;
      if (hrs <= 48 ? (h % 6 !== 0) : !isDay) continue;
      const x = X(t);
      if (x - lastLabelX < 34) continue;
      lastLabelX = x;
      if (hrs <= 48 && !isDay) el('line', { x1: x, x2: x, y1: yTop, y2: yBottom, stroke: '#eef2ee', 'stroke-width': 1 }, svg);
      const lab = (hrs <= 48 && !isDay) ? String(h).padStart(2, '0') + ':00' : londonDayFmt.format(new Date(t * 1000));
      txt(lab, { x: x, y: yBottom + 15, 'text-anchor': 'middle', 'font-size': 11, fill: isDay || hrs > 48 ? '#234' : '#667', 'font-weight': isDay ? 600 : 400 }, svg);
    }
    return X;
  }

  function renderSpreadTemp(){
    const svg = document.getElementById('sp-temp-svg');
    const tip = document.getElementById('sp-temp-tip');
    if (!svg) return;
    svg.innerHTML = '';
    const pts = SP.slice(0, Math.min(SP.length, spHrs + 1));
    if (pts.length < 2) { txt('Forecast data unavailable', { x: 20, y: 40, fill: '#667', 'font-size': 13 }, svg); return; }
    const W = 900, H = 260, L = 44, R = 16, T = 14, B = 230;
    svg.setAttribute('viewBox', '0 0 ' + W + ' ' + H);
    const keys = Object.keys(MODELS);
    let lo = Infinity, hi = -Infinity;
    pts.forEach(p => keys.forEach(m => { const v = p.t[m]; if (v != null) { lo = Math.min(lo, v); hi = Math.max(hi, v); } }));
    pts.forEach(p => { if (HEAD_TEMP.has(p.ts)) { const v = HEAD_TEMP.get(p.ts); lo = Math.min(lo, v); hi = Math.max(hi, v); } });
    lo = Math.floor(lo - 0.5); hi = Math.ceil(hi + 0.5);
    if (hi - lo < 4) hi = lo + 4;
    const Y = v => B - (v - lo) / (hi - lo) * (B - T);
    const t0 = pts[0].ts, t1 = pts[pts.length - 1].ts;
    const X = drawTimeAxis(svg, L, W - R, t0, t1, B, T, spHrs);
    const stepT = (hi - lo) > 12 ? 4 : 2;
    for (let v = Math.ceil(lo / stepT) * stepT; v <= hi; v += stepT) {
      el('line', { x1: L, x2: W - R, y1: Y(v), y2: Y(v), stroke: '#e6ece6', 'stroke-width': 1 }, svg);
      txt(v + '°', { x: L - 6, y: Y(v) + 4, 'text-anchor': 'end', 'font-size': 11, fill: '#556' }, svg);
    }
    if (lo < 0 && hi > 0) el('line', { x1: L, x2: W - R, y1: Y(0), y2: Y(0), stroke: '#9ab', 'stroke-dasharray': '3 3' }, svg);
    // band
    const up = [], dn = [];
    pts.forEach(p => {
      const vs = keys.map(m => p.t[m]).filter(v => v != null);
      if (vs.length < 2) return;
      up.push([X(p.ts), Y(Math.max(...vs))]);
      dn.push([X(p.ts), Y(Math.min(...vs))]);
    });
    if (up.length) {
      const d = 'M' + up.map(a => a[0].toFixed(1) + ',' + a[1].toFixed(1)).join('L') + 'L' + dn.reverse().map(a => a[0].toFixed(1) + ',' + a[1].toFixed(1)).join('L') + 'Z';
      el('path', { d: d, fill: '#d6e4f0', 'fill-opacity': 0.85, stroke: '#b8d4ea', 'stroke-width': 0.6 }, svg);
    }
    keys.forEach(m => {
      let d = '', pen = false;
      pts.forEach(p => { const v = p.t[m]; if (v == null) { pen = false; return; } d += (pen ? 'L' : 'M') + X(p.ts).toFixed(1) + ',' + Y(v).toFixed(1); pen = true; });
      el('path', { d: d, fill: 'none', stroke: MODELS[m].color, 'stroke-width': 1.7 }, svg);
    });
    let dm = '', penm = false;
    pts.forEach(p => { const vs = keys.map(m => p.t[m]).filter(v => v != null); if (!vs.length) { penm = false; return; } const v = vs.reduce((a, b) => a + b, 0) / vs.length; dm += (penm ? 'L' : 'M') + X(p.ts).toFixed(1) + ',' + Y(v).toFixed(1); penm = true; });
    el('path', { d: dm, fill: 'none', stroke: '#333', 'stroke-width': 1.2, 'stroke-dasharray': '4 3' }, svg);
    let dh = '', penh = false;
    pts.forEach(p => { if (!HEAD_TEMP.has(p.ts)) { penh = false; return; } dh += (penh ? 'L' : 'M') + X(p.ts).toFixed(1) + ',' + Y(HEAD_TEMP.get(p.ts)).toFixed(1); penh = true; });
    if (dh) el('path', { d: dh, fill: 'none', stroke: '#008080', 'stroke-width': 3, 'stroke-dasharray': '8 4' }, svg);
    el('line', { x1: L, x2: W - R, y1: B, y2: B, stroke: '#9aa', 'stroke-width': 1 }, svg);

    const cursor = el('line', { y1: T, y2: B, stroke: '#666', 'stroke-width': 1, visibility: 'hidden' }, svg);
    const ov = el('rect', { x: L, y: T, width: W - R - L, height: B - T, fill: 'transparent' }, svg);
    function onMove(ev){
      const r = svg.getBoundingClientRect();
      const cx = (ev.touches ? ev.touches[0].clientX : ev.clientX);
      const sx = (cx - r.left) / r.width * W;
      const t = t0 + (sx - L) / (W - R - L) * (t1 - t0);
      let best = 0, bd = Infinity;
      pts.forEach((p, i) => { const dd = Math.abs(p.ts - t); if (dd < bd) { bd = dd; best = i; } });
      const p = pts[best];
      cursor.setAttribute('x1', X(p.ts)); cursor.setAttribute('x2', X(p.ts)); cursor.setAttribute('visibility', 'visible');
      const vs = keys.map(m => p.t[m]).filter(v => v != null);
      let htm = '<b>' + fmtDT(p.ts) + '</b>';
      keys.forEach(m => { htm += '<br><span style="color:' + MODELS[m].color + '">&#9632;</span> ' + MODELS[m].name + ': ' + (p.t[m] == null ? '&ndash;' : p.t[m].toFixed(1) + ' &deg;C'); });
      if (HEAD_TEMP.has(p.ts)) htm += '<br><span style="color:#008080">&#9632;</span> <b>Headline <?= self::h($headlineName) ?>:</b> ' + HEAD_TEMP.get(p.ts).toFixed(1) + ' &deg;C';
      if (vs.length >= 2) htm += '<br>Spread: <b>' + (Math.max(...vs) - Math.min(...vs)).toFixed(1) + ' &deg;C</b> (' + Math.min(...vs).toFixed(1) + ' to ' + Math.max(...vs).toFixed(1) + ')';
      tip.innerHTML = htm;
      tip.style.display = 'block';
      const wrap = document.getElementById('sp-temp-wrap').getBoundingClientRect();
      let left = cx - wrap.left + 12;
      if (left + tip.offsetWidth > wrap.width - 4) left = cx - wrap.left - tip.offsetWidth - 12;
      tip.style.left = Math.max(0, left) + 'px';
      tip.style.top = ((ev.touches ? ev.touches[0].clientY : ev.clientY) - wrap.top + 12) + 'px';
    }
    ov.addEventListener('mousemove', onMove);
    ov.addEventListener('touchmove', onMove, { passive: true });
    ov.addEventListener('mouseleave', () => { cursor.setAttribute('visibility', 'hidden'); tip.style.display = 'none'; });
  }

  function rainSlots(hrs){
    const slots = new Map();
    SP.forEach(p => {
      const h = lonHour(p.ts);
      // bin key: day + 3h slot in London time
      const dayKey = londonDayFmt.format(new Date(p.ts * 1000));
      const key = dayKey + '|' + Math.floor(h / 3);
      if (!slots.has(key)) {
        const startH = Math.floor(h / 3) * 3;
        slots.set(key, { ts: p.ts - (h - startH) * 3600 - 0, label: dayKey, h: startH, m: {}, n: {} });
      }
      const s = slots.get(key);
      Object.keys(MODELS).forEach(m => { const v = p.pr[m]; if (v != null) { s.m[m] = (s.m[m] || 0) + v; s.n[m] = (s.n[m] || 0) + 1; } });
    });
    let arr = Array.from(slots.values());
    const limit = SP.length ? SP[0].ts + hrs * 3600 : 0;
    arr = arr.filter(s => s.ts < limit);
    return arr;
  }

  function renderSpreadRain(){
    const svg = document.getElementById('sp-rain-svg');
    const tip = document.getElementById('sp-rain-tip');
    if (!svg) return;
    svg.innerHTML = '';
    const slots = rainSlots(spHrs);
    if (!slots.length) { txt('Forecast data unavailable', { x: 20, y: 40, fill: '#667', 'font-size': 13 }, svg); return; }
    const W = 900, H = 230, L = 44, R = 16, T = 12, B = 200;
    svg.setAttribute('viewBox', '0 0 ' + W + ' ' + H);
    const keys = Object.keys(MODELS);
    let hi = 0;
    slots.forEach(s => keys.forEach(m => { if (s.m[m] != null) hi = Math.max(hi, s.m[m]); }));
    hi = niceMax(hi * 1.1);
    const Y = v => B - v / hi * (B - T);
    const n = slots.length;
    const bw = (W - R - L) / n;
    [0, 0.25, 0.5, 0.75, 1].forEach(f => {
      const v = hi * f;
      el('line', { x1: L, x2: W - R, y1: Y(v), y2: Y(v), stroke: '#e6ece6' }, svg);
      txt((Math.round(v * 10) / 10) + '', { x: L - 6, y: Y(v) + 4, 'text-anchor': 'end', 'font-size': 11, fill: '#556' }, svg);
    });
    txt('mm', { x: L - 6, y: T - 1, 'text-anchor': 'end', 'font-size': 10, fill: '#556' }, svg);
    let lastDay = null, lastLabelX = -1e9;
    slots.forEach((s, i) => {
      const x = L + i * bw;
      if (s.label !== lastDay) {
        if (lastDay !== null) el('line', { x1: x, x2: x, y1: T, y2: B, stroke: '#d5dfd6' }, svg);
        if (x - lastLabelX > 40 || lastDay === null) {
          txt(s.label, { x: x + 3, y: B + 15, 'text-anchor': 'start', 'font-size': 11, fill: '#234', 'font-weight': 600 }, svg);
          lastLabelX = x;
        }
        lastDay = s.label;
      } else if (spHrs <= 48 && bw > 14) {
        txt(String(s.h).padStart(2, '0'), { x: x + bw / 2, y: B + 15, 'text-anchor': 'middle', 'font-size': 10, fill: '#667' }, svg);
      }
      const vs = keys.filter(m => s.m[m] != null);
      // spread band: min..max model total as a light backdrop bar
      if (vs.length >= 2) {
        const mn = Math.min(...vs.map(m => s.m[m])), mx = Math.max(...vs.map(m => s.m[m]));
        el('rect', { x: x + 1, y: Y(mx), width: Math.max(1, bw - 2), height: Math.max(0, Y(mn) - Y(mx)), fill: '#d6e4f0', 'fill-opacity': 0.9 }, svg);
      }
      const gw = (bw - 2) / keys.length;
      keys.forEach((m, k) => {
        if (s.m[m] == null || s.m[m] <= 0) return;
        el('rect', { x: x + 1 + k * gw, y: Y(s.m[m]), width: Math.max(0.8, gw - 0.4), height: B - Y(s.m[m]), fill: MODELS[m].color, 'fill-opacity': 0.9 }, svg);
      });
      const hit = el('rect', { x: x, y: T, width: bw, height: B - T, fill: 'transparent' }, svg);
      function show(ev){
        let htm = '<b>' + s.label + ' ' + String(s.h).padStart(2, '0') + ':00&ndash;' + String((s.h + 3) % 24).padStart(2, '0') + ':00</b> (3 h rain)';
        keys.forEach(m => { htm += '<br><span style="color:' + MODELS[m].color + '">&#9632;</span> ' + MODELS[m].name + ': ' + (s.m[m] == null ? '&ndash;' : s.m[m].toFixed(1) + ' mm'); });
        if (vs.length >= 2) { const a = vs.map(m => s.m[m]); htm += '<br>Model range: <b>' + Math.min(...a).toFixed(1) + '&ndash;' + Math.max(...a).toFixed(1) + ' mm</b>'; }
        tip.innerHTML = htm;
        tip.style.display = 'block';
        const wrap = document.getElementById('sp-rain-wrap').getBoundingClientRect();
        const cx = ev.touches ? ev.touches[0].clientX : ev.clientX;
        const cy = ev.touches ? ev.touches[0].clientY : ev.clientY;
        let left = cx - wrap.left + 12;
        if (left + tip.offsetWidth > wrap.width - 4) left = cx - wrap.left - tip.offsetWidth - 12;
        tip.style.left = Math.max(0, left) + 'px';
        tip.style.top = (cy - wrap.top + 12) + 'px';
      }
      hit.addEventListener('mousemove', show);
      hit.addEventListener('touchstart', show, { passive: true });
      hit.addEventListener('mouseleave', () => { tip.style.display = 'none'; });
    });
    el('line', { x1: L, x2: W - R, y1: B, y2: B, stroke: '#9aa' }, svg);
  }

  document.querySelectorAll('#sp-range button').forEach(btn => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('#sp-range button').forEach(b => b.classList.remove('active'));
      btn.classList.add('active');
      spHrs = parseInt(btn.dataset.hrs, 10);
      renderSpreadTemp();
      renderSpreadRain();
    });
  });

  // ---- 1c. Ensemble rain spread: 3-hourly heatmap ----
  const RAIN_SCALE = [
    { max: 0.05, c: '#f4f7f5', t: 'dry' },
    { max: 0.2,  c: '#e3f0fa', t: '<0.2' },
    { max: 0.5,  c: '#c6e2f5', t: '0.2' },
    { max: 1,    c: '#9ccbee', t: '0.5' },
    { max: 2,    c: '#6aade0', t: '1' },
    { max: 4,    c: '#3d8bcb', t: '2' },
    { max: 8,    c: '#1f66ad', t: '4' },
    { max: 1e9,  c: '#0d3f7a', t: '8+' },
  ];
  function rainColor(v){ for (const s of RAIN_SCALE) if (v < s.max) return s.c; return RAIN_SCALE[RAIN_SCALE.length - 1].c; }
  function probColor(p){ const a = Math.max(0, Math.min(100, p)) / 100; return 'rgba(123,63,160,' + (0.06 + 0.84 * a).toFixed(2) + ')'; }
  let ensModel = Object.keys(ENS)[0] || null;
  let ensDays = 10;
  const ENS_AVG = (() => {
    const keys = Object.keys(ENS);
    if (keys.length < 2) return null;
    const byTs = new Map();
    keys.forEach(k => (ENS[k] || []).forEach(r => {
      if (!byTs.has(r.ts)) byTs.set(r.ts, []);
      byTs.get(r.ts).push(r);
    }));
    const out = [];
    Array.from(byTs.keys()).sort((a, b) => a - b).forEach(ts => {
      const rs = byTs.get(ts);
      if (rs.length < 2) return;
      const avg = f => rs.reduce((s, r) => s + (r[f] || 0), 0) / rs.length;
      out.push({ ts: ts, n: rs.reduce((s, r) => s + r.n, 0), models: rs.length,
        p10: avg('p10'), p25: avg('p25'), p50: avg('p50'), p75: avg('p75'), p90: avg('p90'),
        mean: avg('mean'), max: Math.max.apply(null, rs.map(r => r.max)),
        prob: Math.round(avg('prob')), prob1: Math.round(avg('prob1')) });
    });
    return out;
  })();
  const ENS_DAILY_AVG = (() => {
    const byDay = {};
    Object.keys(ENS_DAILY).forEach(k => Object.keys(ENS_DAILY[k] || {}).forEach(d => {
      if (!byDay[d]) byDay[d] = [];
      byDay[d].push(ENS_DAILY[k][d]);
    }));
    const out = {};
    Object.keys(byDay).forEach(d => {
      const rs = byDay[d];
      const avg = f => rs.reduce((s, r) => s + r[f], 0) / rs.length;
      out[d] = { n: rs.reduce((s, r) => s + r.n, 0), models: rs.length,
        p10: avg('p10'), p50: avg('p50'), p90: avg('p90'), prob1: Math.round(avg('prob1')) };
    });
    return out;
  })();
  function ensCellText(v){
    if (v == null || v < 0.05) return '&middot;';
    if (v < 9.95) return v.toFixed(1);
    return String(Math.round(v));
  }

  function renderEnsemble(){
    const host = document.getElementById('ens-heat');
    const tip = document.getElementById('ens-tip');
    if (!host || !ensModel) return;
    let rows = ensModel === 'avg' ? ENS_AVG : ENS[ensModel];
    if (!rows || !rows.length) return;
    if (ensDays < 10) {
      const parts = new Intl.DateTimeFormat('en-GB', { timeZone: 'Europe/London', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).formatToParts(new Date(rows[0].ts * 1000));
      const hh = +parts.find(p => p.type === 'hour').value, mm = +parts.find(p => p.type === 'minute').value;
      const dayStart = rows[0].ts - ((hh * 60 + mm) % 1440) * 60;
      rows = rows.filter(r => r.ts < dayStart + ensDays * 86400);
    }
    host.innerHTML = '';
    const n = rows.length;
    host.style.gridTemplateColumns = '118px repeat(' + n + ', minmax(0, 1fr))';
    host.style.minWidth = (118 + n * (ensDays < 10 ? 24 : 21)) + 'px';
    const dayOf = ts => londonDayFmt.format(new Date(ts * 1000));
    // day header
    const corner = document.createElement('div'); host.appendChild(corner);
    let i = 0;
    while (i < n) {
      const d = dayOf(rows[i].ts);
      let j = i;
      while (j < n && dayOf(rows[j].ts) === d) j++;
      const c = document.createElement('div');
      c.className = 'day';
      c.style.gridColumn = 'span ' + (j - i);
      c.textContent = d;
      host.appendChild(c);
      i = j;
    }
    const blank = document.createElement('div'); host.appendChild(blank);
    rows.forEach(r => {
      const c = document.createElement('div');
      const h = lonHour(r.ts);
      c.className = 'hr' + (h === 0 ? ' dstart' : '');
      // Columns are narrow over 10 days: label 00 and 12 only, full times are in the tooltip.
      c.textContent = (ensDays < 10 || h === 0 || h === 12) ? String(h).padStart(2, '0') : '';
      host.appendChild(c);
    });
    const defs = [
      ['p90', '90th pct (wettest)'],
      ['p75', '75th percentile'],
      ['p50', 'Median'],
      ['p25', '25th percentile'],
      ['p10', '10th pct (driest)'],
      ['prob', 'Chance &ge;0.2 mm'],
    ];
    defs.forEach(([k, label]) => {
      const l = document.createElement('div');
      l.className = 'lbl' + (k === 'p50' ? ' med' : '');
      l.innerHTML = label;
      host.appendChild(l);
      rows.forEach(r => {
        const c = document.createElement('div');
        const h = lonHour(r.ts);
        c.className = 'cell' + (h === 0 ? ' sep' : '') + (k === 'p50' ? ' med' : '');
        if (k === 'prob') {
          c.style.background = probColor(r.prob);
          c.style.color = r.prob >= 60 ? '#fff' : '#2a1a38';
          c.innerHTML = r.prob >= 1 ? String(r.prob) : '&middot;';
        } else {
          const v = r[k];
          c.style.background = rainColor(v);
          c.style.color = v >= 4 ? '#fff' : '#123';
          c.innerHTML = ensCellText(v);
        }
        const show = (ev) => {
          host.querySelectorAll('.cell.hov').forEach(x => x.classList.remove('hov'));
          c.classList.add('hov');
          const hh = lonHour(r.ts);
          tip.innerHTML = '<b>' + dayOf(r.ts) + ' ' + String(hh).padStart(2, '0') + ':00&ndash;' + String((hh + 3) % 24).padStart(2, '0') + ':00</b> &middot; ' + (ensModel === 'avg' ? 'Averaged across ' + r.models + ' ensemble models' : (ENS_META[ensModel] ? ENS_META[ensModel].name : '') + ', ' + r.n + ' members')
            + '<br>90th pct: ' + r.p90.toFixed(1) + ' mm &middot; 75th: ' + r.p75.toFixed(1) + ' mm'
            + '<br>Median: <b>' + r.p50.toFixed(1) + ' mm</b> &middot; mean ' + r.mean.toFixed(1) + ' mm'
            + '<br>25th: ' + r.p25.toFixed(1) + ' mm &middot; 10th pct: ' + r.p10.toFixed(1) + ' mm'
            + '<br>Wettest member: ' + r.max.toFixed(1) + ' mm'
            + '<br>Chance &ge;0.2 mm: <b>' + r.prob + '%</b> &middot; &ge;1 mm: ' + r.prob1 + '%';
          tip.style.display = 'block';
          const cx = ev.touches ? ev.touches[0].clientX : ev.clientX;
          const cy = ev.touches ? ev.touches[0].clientY : ev.clientY;
          let left = cx + 14;
          if (left + tip.offsetWidth > window.innerWidth - 6) left = cx - tip.offsetWidth - 14;
          tip.style.left = Math.max(4, left) + 'px';
          tip.style.top = Math.min(window.innerHeight - tip.offsetHeight - 6, cy + 14) + 'px';
        };
        c.addEventListener('mouseenter', show);
        c.addEventListener('mousemove', show);
        c.addEventListener('click', show);
        c.addEventListener('mouseleave', () => { tip.style.display = 'none'; c.classList.remove('hov'); });
        host.appendChild(c);
      });
    });
    const dailyData = ensModel === 'avg' ? ENS_DAILY_AVG : (ENS_DAILY[ensModel] || {});
    const dailyFmt = new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/London', year: 'numeric', month: '2-digit', day: '2-digit' });
    const dailyKey = ts => {
      const p = dailyFmt.formatToParts(new Date(ts * 1000));
      const get = t => p.find(x => x.type === t).value;
      return get('year') + '-' + get('month') + '-' + get('day');
    };
    const dailyLabel = document.createElement('div');
    dailyLabel.className = 'lbl daily';
    dailyLabel.innerHTML = '<b>Daily total</b><span>Median</span><span>10th&ndash;90th pct</span><span>Chance &ge;1 mm</span>';
    host.appendChild(dailyLabel);
    for (let i = 0; i < n; ) {
      const key = dailyKey(rows[i].ts);
      let j = i + 1;
      while (j < n && dailyKey(rows[j].ts) === key) j++;
      const c = document.createElement('div');
      c.className = 'daily-total';
      c.dataset.date = key;
      c.style.gridColumn = 'span ' + (j - i);
      const dd = dailyData[key];
      if (dd) {
        const fmt = v => v < 0.2 ? '0' : (v < 9.95 ? v.toFixed(1) : v.toFixed(0));
        const med = document.createElement('b');
        med.textContent = dd.p50 < 0.2 ? 'Dry' : fmt(dd.p50) + ' mm';
        const range = document.createElement('span');
        range.textContent = fmt(dd.p10) + '–' + fmt(dd.p90) + ' mm';
        const chance = document.createElement('span');
        chance.textContent = dd.prob1 + '% ≥1 mm';
        c.appendChild(med); c.appendChild(range); c.appendChild(chance);
        c.title = dayOf(rows[i].ts) + ', full London day (midnight to midnight)'
          + (ensModel === 'avg' ? ', averaged across ' + dd.models + ' ensemble models' : ', ' + dd.n + ' members')
          + ': median ' + dd.p50.toFixed(1) + ' mm; 10th–90th percentile ' + dd.p10.toFixed(1) + '–' + dd.p90.toFixed(1)
          + ' mm; chance of at least 1 mm: ' + dd.prob1 + '%';
      } else {
        c.textContent = 'No full-day data';
      }
      host.appendChild(c);
      i = j;
    }
    const scale = document.getElementById('ens-scale');
    if (scale && !scale.dataset.done) {
      scale.dataset.done = '1';
      scale.innerHTML = '<span>3 h rain (mm):</span>' + RAIN_SCALE.map(s => '<span class="sw"><i style="background:' + s.c + '"></i>' + s.t + '</span>').join('')
        + '<span style="margin-left:8px">Chance:</span><span class="sw"><i style="background:' + probColor(10) + '"></i>10%</span><span class="sw"><i style="background:' + probColor(50) + '"></i>50%</span><span class="sw"><i style="background:' + probColor(90) + '"></i>90%</span>';
    }
  }
  document.querySelectorAll('#ens-model button').forEach(btn => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('#ens-model button').forEach(b => b.classList.remove('active'));
      btn.classList.add('active');
      ensModel = btn.dataset.ens;
      renderEnsemble();
    });
  });
  document.querySelectorAll('#ens-range button').forEach(btn => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('#ens-range button').forEach(b => b.classList.remove('active'));
      btn.classList.add('active');
      ensDays = parseInt(btn.dataset.days, 10);
      renderEnsemble();
    });
  });

  // ---- 2. Lead-time skill decay chart ----
  let decayKey = 'tx';
  document.querySelectorAll('#decay-metric button').forEach(btn => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('#decay-metric button').forEach(b => b.classList.remove('active'));
      btn.classList.add('active');
      decayKey = btn.dataset.k;
      renderDecay();
    });
  });

  function renderDecay() {
    const svg = document.getElementById('decay-svg');
    const tip = document.getElementById('decay-tip');
    svg.innerHTML = '';
    const W = 820, H = 270, L = 52, R = 110, T = 20, B = 36;
    const pw = W - L - R, ph = H - T - B;
    const leads = [1, 2, 3, 5];
    let vMin = Infinity, vMax = -Infinity;
    Object.values(LEAD).forEach(m => leads.forEach(ld => {
      const v = m.pts[ld] ? m.pts[ld][decayKey] : null;
      if (v !== null && v !== undefined) { vMin = Math.min(vMin, v); vMax = Math.max(vMax, v); }
    }));
    if (!isFinite(vMin)) { txt('Not enough previous-runs data yet.', { x: 20, y: 40, fill: '#667', 'font-size': 13 }, svg); return; }
    const pad = Math.max(0.2, (vMax - vMin) * 0.15);
    vMin = Math.max(0, vMin - pad); vMax = vMax + pad;
    const xAt = ld => L + ((ld - 1) / 4) * pw;
    const yAt = v => T + ph - ((v - vMin) / Math.max(0.01, vMax - vMin)) * ph;

    for (let i = 0; i <= 4; i++) {
      const v = vMin + (i / 4) * (vMax - vMin);
      const y = yAt(v);
      el('line', { x1: L, x2: W - R, y1: y, y2: y, stroke: '#e8f1e7' }, svg);
      txt(decayKey === 'csi' ? Math.round(v) + '%' : v.toFixed(2) + '°', { x: L - 7, y: y + 4, fill: '#556', 'font-size': 10.5, 'text-anchor': 'end' }, svg);
    }
    leads.forEach(ld => {
      const x = xAt(ld);
      el('line', { x1: x, x2: x, y1: T, y2: T + ph, stroke: '#eef5ed' }, svg);
      txt(ld + ' day' + (ld > 1 ? 's' : '') + ' ahead', { x, y: H - 12, fill: '#345', 'font-size': 11, 'text-anchor': 'middle' }, svg);
    });

    Object.keys(LEAD).forEach(mk => {
      const m = LEAD[mk];
      let d = ''; let lastPt = null;
      leads.forEach(ld => {
        const v = m.pts[ld] ? m.pts[ld][decayKey] : null;
        if (v === null || v === undefined) return;
        const x = xAt(ld), y = yAt(v);
        d += (d ? 'L' : 'M') + x.toFixed(1) + ',' + y.toFixed(1);
        lastPt = { x, y, v, ld };
      });
      if (!d) return;
      el('path', { d, fill: 'none', stroke: m.color, 'stroke-width': mk === 'consensus' ? 2.8 : 2, 'stroke-dasharray': mk === 'consensus' ? '5,3' : '' }, svg);
      leads.forEach(ld => {
        const v = m.pts[ld] ? m.pts[ld][decayKey] : null;
        if (v === null || v === undefined) return;
        const c = el('circle', { cx: xAt(ld), cy: yAt(v), r: 4, fill: m.color, stroke: '#fff', 'stroke-width': 1.2, style: 'cursor:pointer' }, svg);
        c.addEventListener('mouseenter', () => {
          tip.innerHTML = '<b>' + m.name + '</b> (' + ld + 'd lead)<br>' + (decayKey === 'csi' ? 'Wet-day CSI: <b>' + v + '%</b>' : (decayKey === 'tx' ? 'Tmax' : 'Tmin') + ' MAE: <b>' + v.toFixed(2) + '°C</b>');
          tip.style.display = 'block';
          const r = svg.getBoundingClientRect();
          tip.style.left = Math.min(r.width - 170, Math.max(8, (xAt(ld) / W) * r.width + 10)) + 'px';
          tip.style.top = Math.max(8, (yAt(v) / H) * r.height - 20) + 'px';
        });
        c.addEventListener('mouseleave', () => { tip.style.display = 'none'; });
      });
      if (lastPt) txt(m.name, { x: W - R + 8, y: lastPt.y + 4, fill: m.color, 'font-size': 11, 'font-weight': 700 }, svg);
    });
  }

  // ---- 3. Forecast vs Actual chart ----
  let fvaKey = 'tx';
  const fvaShow = { consensus: true, ukmo_seamless: true, ecmwf_ifs025: true, icon_seamless: true, gfs_seamless: true };
  document.querySelectorAll('#fva-metric button').forEach(btn => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('#fva-metric button').forEach(b => b.classList.remove('active'));
      btn.classList.add('active');
      fvaKey = btn.dataset.k;
      renderFva();
    });
  });
  document.querySelectorAll('#fva-models button').forEach(btn => {
    btn.addEventListener('click', () => {
      const m = btn.dataset.m;
      fvaShow[m] = !fvaShow[m];
      btn.classList.toggle('off', !fvaShow[m]);
      renderFva();
    });
  });

  function renderFva() {
    const svg = document.getElementById('fva-svg');
    const tip = document.getElementById('fva-tip');
    svg.innerHTML = '';
    if (!FVA.length) return;
    const W = 820, H = 280, L = 46, R = 16, T = 18, B = 32;
    const pw = W - L - R, ph = H - T - B;
    const n = FVA.length;
    const kIdx = fvaKey === 'tx' ? 0 : (fvaKey === 'tn' ? 1 : 2);
    const xAt = i => L + (n > 1 ? (i / (n - 1)) * pw : 0);

    let vMin = fvaKey === 'rn' ? 0 : Infinity, vMax = fvaKey === 'rn' ? 2 : -Infinity;
    FVA.forEach(r => {
      const ov = r[fvaKey];
      if (ov !== null) { vMin = Math.min(vMin, ov); vMax = Math.max(vMax, ov); }
      Object.keys(fvaShow).forEach(m => {
        if (!fvaShow[m] || !r.m[m]) return;
        const fv = r.m[m][kIdx];
        if (fv !== null && fv !== undefined) { vMin = Math.min(vMin, fv); vMax = Math.max(vMax, fv); }
      });
    });
    if (fvaKey !== 'rn') { vMin = Math.floor(vMin - 1); vMax = Math.ceil(vMax + 1); } else { vMax = Math.ceil(vMax * 1.15); }
    const yAt = v => T + ph - ((v - vMin) / Math.max(1, vMax - vMin)) * ph;

    for (let i = 0; i <= 4; i++) {
      const v = vMin + (i / 4) * (vMax - vMin);
      const y = yAt(v);
      el('line', { x1: L, x2: W - R, y1: y, y2: y, stroke: '#e8f1e7' }, svg);
      txt(fvaKey === 'rn' ? Math.round(v) + 'mm' : v.toFixed(0) + '°', { x: L - 6, y: y + 4, fill: '#556', 'font-size': 10, 'text-anchor': 'end' }, svg);
    }
    const stepLbl = Math.max(1, Math.floor(n / 7));
    FVA.forEach((r, i) => {
      if (i % stepLbl === 0 || i === n - 1) {
        const dt = new Date(r.d + 'T12:00:00');
        txt(dt.toLocaleDateString('en-GB', { day: 'numeric', month: 'short' }), { x: xAt(i), y: H - 10, fill: '#556', 'font-size': 10, 'text-anchor': 'middle' }, svg);
      }
    });

    if (fvaKey === 'rn') {
      const bw = Math.max(2, (pw / n) * 0.55);
      FVA.forEach((r, i) => {
        if (r.rn > 0) {
          const y = yAt(r.rn);
          el('rect', { x: xAt(i) - bw / 2, y, width: bw, height: T + ph - y, fill: '#111', opacity: 0.72 }, svg);
        }
      });
    } else {
      let dObs = '';
      FVA.forEach((r, i) => {
        if (r[fvaKey] !== null) dObs += (dObs ? 'L' : 'M') + xAt(i).toFixed(1) + ',' + yAt(r[fvaKey]).toFixed(1);
      });
      if (dObs) el('path', { d: dObs, fill: 'none', stroke: '#111', 'stroke-width': 2.2 }, svg);
    }

    Object.keys(fvaShow).forEach(m => {
      if (!fvaShow[m]) return;
      let d = '';
      FVA.forEach((r, i) => {
        const fv = r.m[m] ? r.m[m][kIdx] : null;
        if (fv !== null && fv !== undefined) d += (d ? 'L' : 'M') + xAt(i).toFixed(1) + ',' + yAt(fv).toFixed(1);
      });
      if (d) el('path', { d, fill: 'none', stroke: ALL_META[m].color, 'stroke-width': 1.7, 'stroke-dasharray': m === 'consensus' ? '5,3' : '' }, svg);
    });

    const cursor = el('line', { x1: L, x2: L, y1: T, y2: T + ph, stroke: '#05664A', 'stroke-dasharray': '3,2', visibility: 'hidden' }, svg);
    const ov = el('rect', { x: L, y: T, width: pw, height: ph, fill: 'transparent', style: 'cursor:pointer' }, svg);
    let curIdx = -1;
    ov.addEventListener('mousemove', ev => {
      const r = svg.getBoundingClientRect();
      const sx = ((ev.clientX - r.left) / r.width) * W;
      curIdx = Math.max(0, Math.min(n - 1, Math.round(((sx - L) / pw) * (n - 1))));
      const row = FVA[curIdx];
      const x = xAt(curIdx);
      cursor.setAttribute('x1', x); cursor.setAttribute('x2', x); cursor.setAttribute('visibility', 'visible');
      const unit = fvaKey === 'rn' ? ' mm' : '°C';
      let lines = ['<b>' + row.d + '</b> · NW3: <b>' + (row[fvaKey] !== null ? row[fvaKey].toFixed(1) + unit : '–') + '</b>'];
      Object.keys(fvaShow).forEach(m => {
        if (!fvaShow[m] || !row.m[m] || row.m[m][kIdx] == null) return;
        const fv = row.m[m][kIdx];
        const err = row[fvaKey] !== null ? (fv - row[fvaKey]) : null;
        lines.push('<span style="color:' + ALL_META[m].color + '">●</span> ' + ALL_META[m].name + ': ' + fv.toFixed(1) + unit + (err !== null ? ' (' + (err >= 0 ? '+' : '') + err.toFixed(1) + ')' : ''));
      });
      tip.innerHTML = lines.join('<br>');
      tip.style.display = 'block';
      const px = (x / W) * r.width;
      tip.style.left = Math.min(r.width - 210, Math.max(6, px + (px > r.width * 0.65 ? -205 : 12))) + 'px';
      tip.style.top = '22px';
    });
    ov.addEventListener('mouseleave', () => { cursor.setAttribute('visibility', 'hidden'); tip.style.display = 'none'; });
    ov.addEventListener('click', () => { if (curIdx >= 0) location.href = dayUrl(FVA[curIdx].d); });
  }

  // ---- 4. Day-by-day verification table ----
  let logIdx = 0;
  function renderDayLog() {
    const tbody = document.getElementById('daylog-body');
    if (!tbody) return;
    const keys = Object.keys(ALL_META);
    const unit = logIdx === 2 ? ' mm' : '°';
    const thresh = logIdx === 2 ? 2.0 : 1.0;
    tbody.innerHTML = DAYLOG.map(row => {
      const ov = row.o[logIdx];
      let tds = '<td><a href="' + dayUrl(row.d) + '">' + row.lbl + '</a></td>';
      tds += '<td><b>' + (ov !== null ? ov.toFixed(1) + unit : '–') + '</b></td>';
      keys.forEach(m => {
        const fv = row.m[m] ? row.m[m][logIdx] : null;
        if (fv === null || fv === undefined) { tds += '<td>–</td>'; return; }
        const err = ov !== null ? (fv - ov) : null;
        const cls = err === null ? '' : (err >= thresh ? 'err-w' : (err <= -thresh ? 'err-c' : ''));
        const eStr = err !== null ? ' <small style="color:#556">(' + (err >= 0 ? '+' : '') + err.toFixed(1) + ')</small>' : '';
        tds += '<td class="' + cls + '">' + fv.toFixed(1) + unit + eStr + '</td>';
      });
      return '<tr>' + tds + '</tr>';
    }).join('');
  }
  document.querySelectorAll('#log-metric button').forEach(btn => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('#log-metric button').forEach(b => b.classList.remove('active'));
      btn.classList.add('active');
      logIdx = parseInt(btn.dataset.k, 10);
      renderDayLog();
    });
  });

  renderSpreadTemp();
  renderSpreadRain();
  renderEnsemble();
  renderFva();
  renderDayLog();
})();
</script>
<?php
	}

	private static function renderStyles(): void {
?>
<style>
.wx5-mg-head{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px}
.wx5-mg-head h2{margin-bottom:0.2rem}
.wx5-orig-mg{margin:14px 0}
.wx5-sub{font-size:14.5px;color:#05664A;margin:12px 0 4px 0}
.wx5-sub small{font-weight:400;color:#556;font-size:12px}
.wx5-legend{display:flex;flex-wrap:wrap;gap:12px;font:12px system-ui,sans-serif;color:#334;margin-top:6px}
.wx5-legend span{display:inline-flex;align-items:center;gap:5px}
.wx5-legend i{display:inline-block;width:16px;height:3px;border-radius:2px}
.wx5-legend i.band{height:10px;background:#d6e4f0;border:1px solid #b8d4ea}
.wx5-ens-scroll{overflow-x:auto;-webkit-overflow-scrolling:touch;padding-bottom:4px}
.wx5-ens{display:grid;gap:1px;min-width:760px;font:11px system-ui,sans-serif;color:#223}
.wx5-ens .lbl{font-size:11.5px;color:#334;white-space:nowrap;padding-right:6px;display:flex;align-items:center;justify-content:flex-end;background:#fff}
.wx5-ens .cell{height:22px;cursor:pointer;display:flex;align-items:center;justify-content:center;font-size:9.5px;color:#123;font-variant-numeric:tabular-nums}
.wx5-ens .cell.hov{outline:2px solid #0B3D91;outline-offset:-2px}
.wx5-ens .day{font-size:11.5px;font-weight:600;color:#05664A;text-align:left;padding:2px 0 2px 3px;border-left:1px solid #9fb8a2;white-space:nowrap;overflow:hidden}
.wx5-ens .hr{font-size:9.5px;color:#667;text-align:center;line-height:1.2}
.wx5-ens .hr.dstart{border-left:1px solid #9fb8a2}
.wx5-ens .sep{border-left:1px solid #c3d6c6}
.wx5-ens-scale{display:flex;flex-wrap:wrap;align-items:center;gap:4px 10px;font:11.5px system-ui,sans-serif;color:#445;margin-top:6px}
.wx5-ens-scale .sw{display:inline-flex;align-items:center;gap:3px}
.wx5-ens-scale i{display:inline-block;width:18px;height:11px;border:1px solid rgba(0,0,0,.08)}
.wx5-sp-scroll{overflow-x:auto;-webkit-overflow-scrolling:touch}
@media (max-width: 760px){
  .wx5-sp-scroll svg{min-width:680px}
  .wx5-ens{min-width:820px}
}
.wx5-fc-icon{display:inline-block;width:28px;height:28px;vertical-align:middle;margin-right:5px;object-fit:contain}
.wx5-fc-tbl td.wx5-cond{white-space:normal;min-width:110px}
@media (max-width:760px){
 #fc-3h .wx5-fc-tbl,#fc-10d .wx5-fc-tbl{min-width:620px}
 .wx5-fc-tbl td.wx5-cond{min-width:140px}
 .wx5-fc-icon{width:24px;height:24px}
}
.wx5-tip-fixed{position:fixed;z-index:9998;max-width:260px}
.wx5-strip{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;background:#f4faf4;border:1px solid #cfe6cc;border-left:4px solid #05664A;border-radius:6px;padding:9px 12px;margin:10px 0 14px;font:13px/1.45 system-ui,sans-serif;color:#223}
.wx5-strip-pills{display:flex;flex-wrap:wrap;gap:6px;align-items:center}
.wx5-pill{display:inline-flex;align-items:center;gap:5px;padding:2px 9px;border-radius:12px;background:#fff;border:1px solid #cfe6cc;font-size:12.5px}
.wx5-dot{display:inline-block;width:9px;height:9px;border-radius:50%;flex:none}
.wx5-jump{font-weight:600;color:#05664A !important;text-decoration:none;white-space:nowrap}
.wx5-jump:hover{text-decoration:underline}

.wx5-card{background:#fff;border:1px solid #cfe6cc;border-radius:6px;padding:12px 14px;margin:14px 0;box-sizing:border-box}
.wx5-card h2{margin:0 0 8px 0;font-size:17px;color:#05664A}
.wx5-card h2 small{font-weight:400;color:#556;font-size:12.5px}

.wx5-controls{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px;margin-bottom:10px}
.wx5-seg{display:inline-flex;border:1px solid #bdd9ba;border-radius:5px;overflow:hidden;background:#f7fbf7}
.wx5-seg button,.wx5-seg a{border:0;background:transparent;padding:5px 10px;font:12.5px system-ui,sans-serif;color:#234;cursor:pointer;text-decoration:none;border-right:1px solid #d5e8d3}
.wx5-seg button:last-child,.wx5-seg a:last-child{border-right:0}
.wx5-seg button.active,.wx5-seg a.active{background:#05664A;color:#fff !important;font-weight:600}
.wx5-chips{display:flex;flex-wrap:wrap;gap:6px;align-items:center}
.wx5-chip{display:inline-flex;align-items:center;gap:5px;padding:3px 9px;border-radius:14px;border:1px solid #cbd9ca;background:#fff;font:12px system-ui,sans-serif;color:#223;cursor:pointer;user-select:none}
.wx5-chip.off{opacity:.42;background:#f4f6f4}
.wx5-chip .sw{width:10px;height:3px;border-radius:2px;display:inline-block}

.wx5-svg-wrap{position:relative;width:100%;overflow:hidden}
.wx5-svg-wrap svg{display:block;width:100%;height:auto}
.wx5-tip{position:absolute;pointer-events:none;background:rgba(20,30,24,.94);color:#fff;padding:7px 10px;border-radius:5px;font:12px/1.45 system-ui,sans-serif;box-shadow:0 3px 12px rgba(0,0,0,.22);z-index:20;display:none;max-width:250px}

.wx5-tbl-scroll{overflow-x:auto;-webkit-overflow-scrolling:touch}
.wx5-fc-tbl{width:100%;border-collapse:collapse;font:13px/1.35 system-ui,sans-serif}
.wx5-fc-tbl th{background:#e7f3e6;color:#0B6121;text-align:left;padding:6px 8px;border-bottom:2px solid #b8d8b5;font-weight:600;white-space:nowrap}
.wx5-fc-tbl td{padding:6px 8px;border-bottom:1px solid #e8f1e7;vertical-align:middle}
.wx5-fc-tbl tr:nth-child(even) td{background:#fafdfa}
.wx5-fc-tbl .num{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}
.wx5-spr{display:inline-block;padding:1px 6px;border-radius:10px;font-size:11.5px;font-variant-numeric:tabular-nums;white-space:nowrap}
.wx5-spr.tight{background:#e7f6ea;color:#0b6121}
.wx5-spr.med{background:#fef7e0;color:#7a5100}
.wx5-spr.wide{background:#fdecea;color:#8c2218}

.wx5-kpis{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px;margin:10px 0 12px}
.wx5-kpi{background:#f7fbf7;border:1px solid #d5e8d3;border-radius:6px;padding:8px 10px}
.wx5-kpi-lbl{font:11.5px system-ui,sans-serif;color:#556;text-transform:uppercase;letter-spacing:.03em}
.wx5-kpi-val{font:700 17px/1.25 system-ui,sans-serif;color:#05664A;margin-top:2px}
.wx5-kpi-sub{font:12px/1.35 system-ui,sans-serif;color:#445;margin-top:2px}

.wx5-league{width:100%;border-collapse:collapse;font:13px/1.35 system-ui,sans-serif}
.wx5-league th{background:#edf6ec;color:#123;padding:7px 8px;text-align:right;border-bottom:2px solid #b8d8b5;font-weight:600;white-space:nowrap}
.wx5-league th:first-child,.wx5-league td:first-child{text-align:left}
.wx5-league td{padding:7px 8px;text-align:right;border-bottom:1px solid #e6f0e5;font-variant-numeric:tabular-nums;white-space:nowrap}
.wx5-league tr.is-cons td{background:#f7f3fb}
.wx5-league td.best{background:#e3f5e6;color:#08571e;font-weight:700}
.wx5-bias-w{color:#a82419}
.wx5-bias-c{color:#185796}
.wx5-note-muted{font:12px/1.45 system-ui,sans-serif;color:#556;margin:6px 0 0}

.wx5-busts{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin-bottom:12px}
.wx5-bust{background:#fafdfa;border:1px solid #d9ead7;border-radius:6px;padding:9px 11px}
.wx5-bust h3{margin:0 0 6px;font-size:14px;color:#05664A}
.wx5-bust ol{margin:0;padding-left:18px;font:12.5px/1.55 system-ui,sans-serif;color:#223}

.wx5-daylog{width:100%;border-collapse:collapse;font:12.5px/1.35 system-ui,sans-serif}
.wx5-daylog th{background:#edf6ec;padding:6px 7px;text-align:right;border-bottom:2px solid #b8d8b5;white-space:nowrap}
.wx5-daylog th:first-child,.wx5-daylog td:first-child{text-align:left}
.wx5-daylog td{padding:5px 7px;text-align:right;border-bottom:1px solid #ebf2ea;font-variant-numeric:tabular-nums;white-space:nowrap}
.wx5-daylog td.err-w{background:#fce8e5}
.wx5-daylog td.err-c{background:#e6f1fb}

.wx5-pane{display:none}
.wx5-pane.active{display:block}


@media (max-width: 760px){
  .wx5-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}
  .wx5-busts{grid-template-columns:1fr}
  .wx5-card{padding:10px}
}

.wx5-rb-wrap{display:inline-flex;align-items:center;gap:6px;white-space:nowrap}
.wx5-rb{position:relative;display:inline-flex;align-items:flex-end;gap:2px;width:46px;height:26px;border-bottom:1px solid #b8c8ba;box-sizing:border-box}
.wx5-rb i{display:block;flex:1 1 0;border-radius:1px 1px 0 0;min-height:2px}
.wx5-rb b{position:absolute;left:-2px;right:-2px;height:0;border-top:2px solid #111;margin-bottom:-1px}
.wx5-rb-wrap small{font-size:11px;color:#445;font-variant-numeric:tabular-nums}
.wx5-rb-legend{display:flex;flex-wrap:wrap;gap:6px 12px;align-items:center;font:12px system-ui,sans-serif;color:#445;margin:-6px 0 12px}
.wx5-rb-legend span{display:inline-flex;align-items:center;gap:4px}
.wx5-rb-legend i{display:inline-block;width:9px;height:12px;border-radius:1px}
.wx5-rb-legend b{display:inline-block;width:14px;border-top:2px solid #111}
.wx5-ens-ctrls{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.wx5-ens .cell{font-size:8.5px;line-height:1}
.wx5-ens .lbl.med{font-weight:700;color:#0b3d91;border-top:2px solid #0b3d91;border-bottom:2px solid #0b3d91}
.wx5-ens .cell.med{border-top:2px solid #0b3d91;border-bottom:2px solid #0b3d91;font-weight:700;height:24px;box-sizing:border-box}
.wx5-ens .cell.med.sep{border-left:2px solid #0b3d91}
#model-accuracy .wx5-seg a,
#model-accuracy .wx5-seg a:link,
#model-accuracy .wx5-seg a:visited,
#model-accuracy .wx5-seg a:active,
#model-accuracy .wx5-seg a:focus{background:#f7fbf7;color:#234;text-decoration:none}
#model-accuracy .wx5-seg a:hover{background:#e1f0df;color:#123;text-decoration:none}
#model-accuracy .wx5-seg a.active,
#model-accuracy .wx5-seg a.active:link,
#model-accuracy .wx5-seg a.active:visited,
#model-accuracy .wx5-seg a.active:hover,
#model-accuracy .wx5-seg a.active:active,
#model-accuracy .wx5-seg a.active:focus{background:#05664A;color:#fff !important;font-weight:700;text-decoration:none}
#model-accuracy .wx5-seg a:focus-visible{outline:2px solid #0b3d91;outline-offset:-3px}
.wx5-ens .lbl.daily{flex-direction:column;align-items:flex-end;justify-content:center;gap:2px;color:#123;background:#fff;border-top:2px solid #05664A;border-bottom:2px solid #05664A;padding:5px 6px 5px 2px;font-size:11px;line-height:1.2}
.wx5-ens .lbl.daily b{font-size:12px;color:#05664A}
.wx5-ens .daily-total{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:2px;min-width:0;box-sizing:border-box;padding:5px 2px;background:#eaf4ec;border:1px solid #a9cbb0;border-top:2px solid #05664A;border-bottom:2px solid #05664A;color:#123;text-align:center;font:11px/1.2 system-ui,sans-serif;font-variant-numeric:tabular-nums;overflow-wrap:anywhere}
.wx5-ens .daily-total b{font-size:14px;color:#05664A}
.wx5-ens .lbl{position:sticky;left:0;z-index:2}
@media (max-width:760px){
 #ens-model{display:flex;flex-wrap:wrap;max-width:100%}
 #ens-model button{padding:5px 7px;white-space:normal}
 .wx5-ens-ctrls{max-width:100%}
}
</style>
<?php
	}
}
