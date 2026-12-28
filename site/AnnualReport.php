<?php
/**
 * Annual report (wxhistyear.php): summary cards with percentile gauges,
 * interactive year-at-a-glance charts, monthly breakdown with inline bars,
 * records & longest spells, standout days, multi-year comparison, manual/auto
 * written summaries, and collapsed monthly chart selector.
 */
class AnnualReport {
	/** A year counts for the rankings/gauges when it has at least this share of days. */
	const RANK_COVERAGE = 0.9;
	const HOT_DAY = 25;
	const VERY_HOT_DAY = 30;
	const GALE_GUST = 30; // mph, as the monthly report's "Gusts > 30mph"

	public $year;
	public $partial;   // current year, so data only run to $endM / $endD
	public $endM = 12;
	public $endD = 31;
	public $lastMonth; // last month with any data in the span
	private $cache = [];
	private $allYears = [];
	private $metricStatsCache = [];

	function __construct($year) {
		$this->year = (int)$year;
		$this->partial = ($this->year === (int)Date::$dyear);
		if ($this->partial) {
			$this->endM = (int)Date::$mon_yest;
			$this->endD = (int)Date::$day_yest;
			if ((int)Date::$yr_yest !== $this->year) { $this->endM = 0; $this->endD = 0; }
		}
		$this->lastMonth = $this->partial ? $this->endM : 12;
	}

	/** True when the span holds at least one day. */
	function hasData() {
		return $this->endM > 0 && $this->count($this->values('tmean')) > 0;
	}

	/** Last day of month $m inside the span (0 when the month is beyond it). */
	function monthEnd($m) {
		if ($m > $this->endM) { return 0; }
		$dim = (int)Date::get_days_in_month($m, $this->year);
		return ($m === $this->endM) ? min($dim, $this->endD) : $dim;
	}

	/** True when month $m is only partly inside the span. */
	function monthPartial($m) {
		$e = $this->monthEnd($m);
		return $e > 0 && $e < (int)Date::get_days_in_month($m, $this->year);
	}

	/** Number of calendar days in the span. */
	function spanDays() {
		$n = 0;
		for ($m = 1; $m <= 12; $m++) { $n += $this->monthEnd($m); }
		return $n;
	}

	/** [m][d] => float for this year, clipped to the span, numeric values only. */
	function series($var) {
		if (!isset($this->cache[$var])) {
			$this->cache[$var] = $this->clip(Data::getDailyDataForYear($var, $this->year), $this->year);
		}
		return $this->cache[$var];
	}

	private function allYearsVar($var) {
		if (!isset($this->allYears[$var])) {
			$this->allYears[$var] = Data::varToDatArray($var);
		}
		return $this->allYears[$var];
	}

	private function clip($months, $year) {
		$out = [];
		if (!is_array($months)) { return $out; }
		for ($m = 1; $m <= $this->endM; $m++) {
			if (!isset($months[$m]) || !is_array($months[$m])) { continue; }
			$e = ($m === $this->endM) ? $this->endD : 31;
			foreach ($months[$m] as $d => $v) {
				$d = (int)$d;
				if ($d > $e || $d > (int)Date::get_days_in_month($m, $year)) { continue; }
				if (Util::isBlank($v) || !nw3_is_numeric($v)) { continue; }
				$out[$m][$d] = (float)$v;
			}
		}
		return $out;
	}

	/** Flat list of values, for the whole span or one month. */
	function values($var, $m = null) {
		$s = $this->series($var);
		if ($m !== null) { return isset($s[$m]) ? array_values($s[$m]) : []; }
		$out = [];
		foreach ($s as $days) { foreach ($days as $v) { $out[] = $v; } }
		return $out;
	}

	function count($arr) { return count($arr); }

	function mean($var, $m = null) {
		$v = $this->values($var, $m);
		return $v ? array_sum($v) / count($v) : null;
	}

	function sum($var, $m = null) {
		$v = $this->values($var, $m);
		return $v ? array_sum($v) : null;
	}

	/** Days matching $fn (null when there are no readings). */
	function countIf($var, $fn, $m = null) {
		$v = $this->values($var, $m);
		if (!$v) { return null; }
		$n = 0;
		foreach ($v as $x) { if ($fn($x)) { $n++; } }
		return $n;
	}

	/** Days with sunshine > 25% of astronomical maximum possible daylight. */
	function sunOver25PctDays($m = null) {
		LTA::init();
		$sun = $this->series('sunhr');
		$hits = 0;
		$total = 0;
		foreach ($sun as $mm => $days) {
			if ($m !== null && $mm !== $m) { continue; }
			foreach ($days as $d => $val) {
				$maxSun = LTA::getDailyAnom('maxsun', $mm, $d, $this->year);
				if (!nw3_is_numeric($maxSun) || (float)$maxSun <= 0) { continue; }
				$total++;
				if ($val > 0.25 * (float)$maxSun) { $hits++; }
			}
		}
		return $total > 0 ? ['days' => $hits, 'total' => $total] : null;
	}

	/** ['v' => value, 'm' => month, 'd' => day] of the highest / lowest day, or null. Ties keep the first. */
	function extreme($var, $high, $m = null) {
		$best = null;
		foreach ($this->series($var) as $mm => $days) {
			if ($m !== null && $mm !== $m) { continue; }
			foreach ($days as $d => $v) {
				if ($best === null || ($high ? $v > $best['v'] : $v < $best['v'])) {
					$best = ['v' => $v, 'm' => $mm, 'd' => $d];
				}
			}
		}
		return $best;
	}

	/** First / last day matching $fn within months $m1..$m2, or null. */
	function firstLast($var, $fn, $m1, $m2, $last) {
		$hit = null;
		foreach ($this->series($var) as $m => $days) {
			if ($m < $m1 || $m > $m2) { continue; }
			foreach ($days as $d => $v) {
				if ($fn($v)) {
					if (!$last) { return ['v' => $v, 'm' => $m, 'd' => $d]; }
					$hit = ['v' => $v, 'm' => $m, 'd' => $d];
				}
			}
		}
		return $hit;
	}

	/** Climate normal for the span (or one month of it): mean, or sum for summable variables. */
	function normal($type, $m = null) {
		LTA::init();
		if ($m !== null) {
			$e = $this->monthEnd($m);
			if ($e <= 0) { return null; }
			return $this->monthPartial($m)
				? LTA::getSpanAnom($type, $m, 1, $m, $e, $this->year)
				: LTA::getMonthlyAnom($type, $m);
		}
		if (!$this->partial) { return LTA::getYearlyAnom($type); }
		return LTA::getSpanAnom($type, 1, 1, $this->endM, $this->endD, $this->year);
	}

	private static function percentile($sorted, $p) {
		$n = count($sorted);
		if ($n === 0) { return null; }
		$idx = $p * ($n - 1);
		$lo = (int)floor($idx);
		$hi = (int)ceil($idx);
		if ($lo === $hi) { return (float)$sorted[$lo]; }
		return $sorted[$lo] + ($sorted[$hi] - $sorted[$lo]) * ($idx - $lo);
	}

	/**
	 * Multi-year distribution & rank for a metric over the exact same date slice.
	 * @param string $var
	 * @param string $agg 'mean' | 'sum' | 'count_lt0' | 'count_ge25'
	 * @return array|null ['val','min','max','p10','p50','p90','n','first','last','rank','tied','high','byYear']
	 */
	function metricStats($var, $agg) {
		$key = $var . ':' . $agg;
		if (array_key_exists($key, $this->metricStatsCache)) {
			return $this->metricStatsCache[$key];
		}
		$all = $this->allYearsVar($var);
		$need = self::RANK_COVERAGE * $this->spanDays();
		$byYear = [];
		foreach ($all as $y => $months) {
			$y = (int)$y;
			if ($y < Site::BASE_YEAR || $y > (int)Date::$yr_yest) { continue; }
			if ($y === (int)Date::$dyear && !$this->partial && $y !== $this->year) { continue; }
			$flat = [];
			foreach ($this->clip($months, $y) as $days) { foreach ($days as $v) { $flat[] = $v; } }
			if (count($flat) < $need || !$flat) { continue; }
			if ($agg === 'sum') {
				$v = array_sum($flat);
			} elseif ($agg === 'mean') {
				$v = array_sum($flat) / count($flat);
			} elseif ($agg === 'count_lt0') {
				$c = 0; foreach ($flat as $x) { if ($x < 0) { $c++; } } $v = (float)$c;
			} elseif ($agg === 'count_ge25') {
				$c = 0; foreach ($flat as $x) { if ($x >= self::HOT_DAY) { $c++; } } $v = (float)$c;
			} else {
				continue;
			}
			$byYear[$y] = $v;
		}
		if (!isset($byYear[$this->year]) || count($byYear) < 3) {
			return $this->metricStatsCache[$key] = null;
		}
		$mine = $byYear[$this->year];
		$vals = array_values($byYear);
		sort($vals);
		$hi = Report::rankStats($vals, $mine, true);
		$lo = Report::rankStats($vals, $mine, false);
		$useHi = $hi['rank'] <= $lo['rank'];
		$st = $useHi ? $hi : $lo;
		$years = array_keys($byYear);
		return $this->metricStatsCache[$key] = [
			'val'    => $mine,
			'min'    => $vals[0],
			'max'    => $vals[count($vals) - 1],
			'p10'    => self::percentile($vals, 0.10),
			'p50'    => self::percentile($vals, 0.50),
			'p90'    => self::percentile($vals, 0.90),
			'n'      => count($vals),
			'first'  => min($years),
			'last'   => max($years),
			'rank'   => $st['rank'],
			'tied'   => $st['tied'],
			'high'   => $useHi,
			'byYear' => $byYear,
		];
	}

	/** Legacy wrapper for rank(). */
	function rank($var, $agg) {
		return $this->metricStats($var, $agg);
	}

	/** Lab-style percentile mini gauge for a summary card. */
	private function renderMiniGauge($st, $unitType, $color, $dec = 1, $unitSuffix = null) {
		if ($st === null || $st['n'] < 3) { return ''; }
		$conv = function ($v) use ($unitType) {
			if ($unitType === null) { return (float)$v; }
			$c = Wx::convNum($v, $unitType);
			return ($c !== null) ? (float)$c : (float)$v;
		};
		$val = $conv($st['val']);
		$min = $conv($st['min']);
		$max = $conv($st['max']);
		$p10 = $conv($st['p10']);
		$p50 = $conv($st['p50']);
		$p90 = $conv($st['p90']);
		$span = max(0.0001, $max - $min);
		$pct = function ($x) use ($min, $span) {
			return max(0.0, min(100.0, (($x - $min) / $span) * 100.0));
		};
		$u = $unitSuffix !== null ? $unitSuffix : ($unitType !== null ? Wx::getUnitsText($unitType) : '');
		if ($u !== '' && $u[0] !== '°' && $u[0] !== 'h' && $u[0] !== '%') { $u = ' ' . $u; }
		$f = function ($x) use ($dec) { return number_format($x, $dec); };
		$p10p = $pct($p10);
		$p90p = $pct($p90);
		$medp = $pct($p50);
		$curp = $pct($val);
		$title = $st['first'] . '–' . $st['last'] . ' range: min ' . $f($min) . $u
			. ', median ' . $f($p50) . $u . ', max ' . $f($max) . $u;
		return '<div class="ar-gauge" title="' . htmlspecialchars($title) . '">'
			. '<div class="ar-gauge-track">'
			. '<div class="ar-gauge-band" style="left:' . number_format($p10p, 1) . '%;width:' . number_format(max(1.0, $p90p - $p10p), 1) . '%"></div>'
			. '<div class="ar-gauge-med" style="left:' . number_format($medp, 1) . '%"></div>'
			. '<div class="ar-gauge-dot" style="left:' . number_format($curp, 1) . '%;background:' . htmlspecialchars($color) . '"></div>'
			. '</div>'
			. '<div class="ar-gauge-lbls"><span>' . $f($min) . $u . '</span>'
			. '<span>med ' . $f($p50) . '</span>'
			. '<span>' . $f($max) . $u . '</span></div>'
			. '</div>';
	}

	// ---- Formatting ----

	function ts($m, $d) { return Date::mkdate($m, $d, $this->year); }

	/** "1 Jul" linked to the daily report. */
	function dayLink($m, $d) {
		$url = Report::reportDayUrl($this->year, $m, $d);
		return Report::hiddenDateLink($url, date('j M', $this->ts($m, $d)), 'View daily report for ' . date('j M Y', $this->ts($m, $d)));
	}

	/** "Jun" linked to the monthly report. */
	function monthLink($m, $long = false) {
		$url = Report::reportMonthUrl($this->year, $m);
		$label = $long ? Date::monthfull($m) : Date::$months3[$m - 1];
		return Report::hiddenDateLink($url, $label, 'View monthly report for ' . Date::monthfull($m) . ' ' . $this->year);
	}

	static function tempAnom($v, $norm) {
		if ($v === null || $norm === null) { return ''; }
		$a = $v - $norm;
		return Wx::conv(abs($a) < 0.05 ? 0 : $a, Wx::AbsTemp, true, true);
	}

	static function pctOf($v, $norm) {
		if ($v === null || $norm === null || (float)$norm <= 0) { return ''; }
		return Util::percent($v, $norm, 0, true, false);
	}

	static function anomSpan($txt, $label = '') {
		if ($txt === '') { return ''; }
		return ' <span class="ar-anom"' . ($label !== '' ? ' title="' . htmlspecialchars($label) . '"' : '') . '>' . $txt . '</span>';
	}

	/** "2nd warmest" style text, or ''. */
	function rankText($r, $hiWord, $loWord) {
		if ($r === null) { return ''; }
		$span = $this->partial ? (' to ' . date('j M', $this->ts($this->endM, $this->endD))) : '';
		$word = $r['high'] ? $hiWord : $loWord;
		$pos = ($r['rank'] === 1 && !$r['tied']) ? '' : (($r['tied'] ? '=' : '') . Report::ordinal($r['rank']) . ' ');
		$cls = ($r['rank'] <= 3) ? ' ar-rank-top' : '';
		return '<span class="ar-rank' . $cls . '">' . $pos . $word . $span . ' of ' . $r['n']
			. ' years (' . $r['first'] . '&ndash;' . $r['last'] . ')</span>';
	}

	/** Month with the highest / lowest per-month metric. */
	private function pickMonth($fn, $high) {
		$best = null;
		for ($m = 1; $m <= $this->lastMonth; $m++) {
			$v = $fn($m);
			if ($v === null) { continue; }
			if ($best === null || ($high ? $v > $best[1] : $v < $best[1])) { $best = [$m, $v]; }
		}
		return $best;
	}

	/** Count-type day normal (afdays etc.) for the span, rounded for display. */
	private function countNormalText($type) {
		$n = $this->normal($type);
		return ($n === null) ? '' : ('normal ' . nw3_round($n));
	}

	// ---- Cards ----

	private static function card($mod, $icon, $label, $href, $nowHtml, $subHtml, $gaugeHtml, $rows) {
		$h = '<div class="wx-card ar-card wx-card-' . $mod . '">';
		$h .= '<div class="wx-card-head">';
		if ($icon) {
			$src = preg_match('/\.(svg|png)$/', $icon) ? Site::IMG_ROOT . $icon : Site::IMG_ROOT . $icon . '_small.png';
			$h .= '<img class="wx-card-icon" src="' . $src . '" alt="" width="30" height="30" />';
		}
		$h .= $href ? '<a class="hidden-link wx-card-label" href="' . $href . '">' . $label . '</a>' : '<span class="wx-card-label">' . $label . '</span>';
		$h .= '</div>';
		if ($nowHtml !== '') { $h .= '<div class="wx-card-now">' . $nowHtml . '</div>'; }
		if ($subHtml !== '') { $h .= '<div class="wx-card-sub">' . $subHtml . '</div>'; }
		if ($gaugeHtml !== '') { $h .= $gaugeHtml; }
		$h .= '<div class="wx-card-rows">';
		foreach ($rows as $r) {
			if ($r === null) { continue; }
			$h .= '<div><span class="k">' . $r[0] . '</span><span class="v">' . $r[1] . '</span></div>';
		}
		return $h . '</div></div>';
	}

	private function extremeRow($label, $var, $high, $unit) {
		$e = $this->extreme($var, $high);
		if ($e === null || ($high && $e['v'] <= 0)) { return null; }
		return [$label, Wx::conv($e['v'], $unit) . ' <span class="wx-when">' . $this->dayLink($e['m'], $e['d']) . '</span>'];
	}

	private function countRow($label, $n, $normType = null) {
		if ($n === null) { return null; }
		$norm = $normType ? $this->countNormalText($normType) : '';
		return [$label, '<b>' . $n . '</b>' . ($norm !== '' ? ' <span class="wx-when">' . $norm . '</span>' : '')];
	}

	function cardsHtml() {
		$T = Wx::Temperature;
		$out = [];

		// Temperature
		$tmean = $this->mean('tmean'); $tmax = $this->mean('tmax'); $tmin = $this->mean('tmin');
		$stTemp = $this->metricStats('tmean', 'mean');
		$warm = $this->pickMonth(function ($m) { $v = $this->mean('tmean', $m); $n = $this->normal('tmean', $m); return ($v === null || $n === null) ? null : $v - $n; }, true);
		$cool = $this->pickMonth(function ($m) { $v = $this->mean('tmean', $m); $n = $this->normal('tmean', $m); return ($v === null || $n === null) ? null : $v - $n; }, false);
		$out[] = self::card('temp', 'thermom8', 'Temperature', 'wx14.php', $tmean === null ? 'n/a' :
			Wx::conv($tmean, $T) . self::anomSpan(self::tempAnom($tmean, $this->normal('tmean')), 'vs 1991-2020 normal'),
			$this->rankText($stTemp, 'warmest', 'coldest'),
			$this->renderMiniGauge($stTemp, $T, '#d94e28', 1),
			[
				$tmax === null ? null : ['Mean max', Wx::conv($tmax, $T) . self::anomSpan(self::tempAnom($tmax, $this->normal('tmax')))],
				$tmin === null ? null : ['Mean min', Wx::conv($tmin, $T) . self::anomSpan(self::tempAnom($tmin, $this->normal('tmin')))],
				$this->extremeRow('Highest', 'tmax', true, $T),
				$this->extremeRow('Lowest', 'tmin', false, $T),
				$warm === null ? null : ['Warmest vs normal', $this->monthLink($warm[0]) . ' ' . self::anomSpan(Wx::conv($warm[1], Wx::AbsTemp, true, true))],
				$cool === null ? null : ['Coolest vs normal', $this->monthLink($cool[0]) . ' ' . self::anomSpan(Wx::conv($cool[1], Wx::AbsTemp, true, true))],
			]);

		// Rainfall
		$rain = $this->sum('rain');
		$stRain = $this->metricStats('rain', 'sum');
		$wet = $this->pickMonth(function ($m) { return $this->sum('rain', $m); }, true);
		$dry = $this->pickMonth(function ($m) { return $this->sum('rain', $m); }, false);
		$rainDec = (Wx::getUnitsText(Wx::Rain) === 'in') ? 1 : 0;
		$out[] = self::card('rain', 'icon-rain.svg', 'Rainfall', 'wx12.php', $rain === null ? 'n/a' :
			Wx::conv($rain, Wx::Rain) . self::anomSpan(self::pctOf($rain, $this->normal('rain')), '% of the 1991-2020 normal'),
			$this->rankText($stRain, 'wettest', 'driest'),
			$this->renderMiniGauge($stRain, Wx::Rain, '#0077b6', $rainDec),
			[
				$this->countRow('Days &ge; ' . Wx::conv(1, Wx::Rain, true, false, -1), $this->countIf('rain', function ($v) { return $v >= 1; }), 'rdays'),
				$this->countRow('Days &ge; ' . Wx::conv(0.2, Wx::Rain), $this->countIf('rain', function ($v) { return $v >= 0.2; })),
				$this->extremeRow('Wettest day', 'rain', true, Wx::Rain),
				$this->extremeRow('Wettest hour', 'hrmax', true, Wx::Rain),
				$wet === null ? null : ['Wettest month', $this->monthLink($wet[0]) . ' ' . Wx::conv($wet[1], Wx::Rain) . self::anomSpan(self::pctOf($wet[1], $this->normal('rain', $wet[0])))],
				$dry === null ? null : ['Driest month', $this->monthLink($dry[0]) . ' ' . Wx::conv($dry[1], Wx::Rain) . self::anomSpan(self::pctOf($dry[1], $this->normal('rain', $dry[0])))],
			]);

		// Sunshine
		$sun = $this->sum('sunhr');
		$stSun = $this->metricStats('sunhr', 'sum');
		$poss = $this->normal('maxsun');
		$sun25 = $this->sunOver25PctDays();
		$sunny = $this->pickMonth(function ($m) { return $this->sum('sunhr', $m); }, true);
		$dull = $this->pickMonth(function ($m) { return $this->sum('sunhr', $m); }, false);
		$out[] = self::card('sun', 'icon-sun.svg', 'Sunshine', 'wx11.php', $sun === null ? 'n/a' :
			Wx::conv($sun, Wx::Hours) . self::anomSpan(self::pctOf($sun, $this->normal('sunhr')), '% of the 1991-2020 normal'),
			$this->rankText($stSun, 'sunniest', 'dullest'),
			$this->renderMiniGauge($stSun, Wx::Hours, '#d68910', 0, 'h'),
			[
				($sun === null || !$poss) ? null : ['Of the possible', '<b>' . Util::roundi(100 * $sun / $poss) . '%</b> <span class="wx-when">of ' . nw3_round($poss) . ' hrs</span>'],
				$sun25 === null ? null : ['Days &gt; 25% possible', '<b>' . $sun25['days'] . '</b> <span class="wx-when">' . Util::roundi(100 * $sun25['days'] / $sun25['total']) . '% of days</span>'],
				$this->extremeRow('Sunniest day', 'sunhr', true, Wx::Hours),
				$this->countRow('Sunless days', $this->countIf('sunhr', function ($v) { return $v <= 0; })),
				$sunny === null ? null : ['Sunniest month', $this->monthLink($sunny[0]) . ' ' . Wx::conv($sunny[1], Wx::Hours) . self::anomSpan(self::pctOf($sunny[1], $this->normal('sunhr', $sunny[0])))],
				$dull === null ? null : ['Dullest month', $this->monthLink($dull[0]) . ' ' . Wx::conv($dull[1], Wx::Hours) . self::anomSpan(self::pctOf($dull[1], $this->normal('sunhr', $dull[0])))],
			]);

		// Wind
		$wmean = $this->mean('wmean');
		$stWind = $this->metricStats('wmean', 'mean');
		$windy = $this->pickMonth(function ($m) { return $this->mean('wmean', $m); }, true);
		$out[] = self::card('wind', 'icon-wind.svg', 'Wind', 'wx13.php', $wmean === null ? 'n/a' :
			Wx::conv($wmean, Wx::Wind) . self::anomSpan(($n = $this->normal('wmean')) === null ? '' : Wx::conv($wmean - $n, Wx::Wind, true, true), 'vs 1991-2020 normal'),
			$stWind ? $this->rankText($stWind, 'windiest', 'calmest') : 'Mean speed',
			$this->renderMiniGauge($stWind, Wx::Wind, '#168843', 1),
			[
				$this->extremeRow('Highest gust', 'gust', true, Wx::Wind),
				$this->extremeRow('Windiest day', 'wmean', true, Wx::Wind),
				$this->countRow('Days with gusts &gt; ' . Wx::conv(self::GALE_GUST, Wx::Wind, true, false, -1), $this->countIf('gust', function ($v) { return $v > self::GALE_GUST; })),
				$windy === null ? null : ['Windiest month', $this->monthLink($windy[0]) . ' ' . Wx::conv($windy[1], Wx::Wind)],
			]);

		// Frost & snow
		$af = $this->countIf('nightmin', function ($v) { return $v < 0; });
		$stFrost = $this->metricStats('nightmin', 'count_lt0');
		$lastFrost = $this->firstLast('nightmin', function ($v) { return $v < 0; }, 1, 6, true);
		$firstFrost = $this->firstLast('nightmin', function ($v) { return $v < 0; }, 7, 12, false);
		$depth = $this->extreme('lysnw', true);
		$out[] = self::card('frost', 'snow.png', 'Frost &amp; snow', 'wx14.php', $af === null ? 'n/a' :
			$af . ' <span class="ar-unit">air frosts</span>' . self::anomSpan($this->countNormalText('afdays')),
			$stFrost ? $this->rankText($stFrost, 'frostiest', 'least frosty') : '',
			$this->renderMiniGauge($stFrost, null, '#2B7BB9', 0, ''),
			[
				$lastFrost === null ? null : ['Last spring frost', $this->dayLink($lastFrost['m'], $lastFrost['d'])],
				$firstFrost === null ? null : ['First autumn frost', $this->dayLink($firstFrost['m'], $firstFrost['d'])],
				$this->countRow('Falling snow days', $this->countIf('snow', function ($v) { return $v > 0; }), 'fsdays'),
				$this->countRow('Lying snow days', $this->countIf('lysnw', function ($v) { return $v > 0; }), 'lsdays'),
				($depth === null || $depth['v'] <= 0) ? null : ['Deepest snow', Wx::conv($depth['v'], Wx::Snow) . ' <span class="wx-when">' . $this->dayLink($depth['m'], $depth['d']) . '</span>'],
			]);

		// Heat & storms
		$hot = $this->countIf('tmax', function ($v) { return $v >= self::HOT_DAY; });
		$stHot = $this->metricStats('tmax', 'count_ge25');
		$out[] = self::card('storm', 'sky3', 'Heat &amp; storms', 'wx14.php', $hot === null ? 'n/a' :
			$hot . ' <span class="ar-unit">days &ge; ' . Wx::conv(self::HOT_DAY, $T, true, false, -1) . '</span>',
			$stHot ? $this->rankText($stHot, 'most hot days', 'fewest hot days') : '',
			$this->renderMiniGauge($stHot, null, '#6B5B95', 0, ''),
			[
				$this->countRow('Days &ge; ' . Wx::conv(self::VERY_HOT_DAY, $T, true, false, -1), $this->countIf('tmax', function ($v) { return $v >= self::VERY_HOT_DAY; })),
				$this->countRow('Nights &ge; ' . Wx::conv(15, $T, true, false, -1), $this->countIf('tmin', function ($v) { return $v >= 15; })),
				$this->countRow('Thunder days', $this->countIf('thunder', function ($v) { return $v > 0; }), 'tsdays'),
				$this->countRow('Hail days', $this->countIf('hail', function ($v) { return $v > 0; })),
				$this->countRow('Dense fog days', $this->countIf('fog', function ($v) { return $v > 0; })),
			]);

		return '<div class="wx-cards ar-cards">' . implode('', $out) . '</div>';
	}

	// ---- Interactive "The year at a glance" + Multi-year compare data ----

	function yearAtAGlanceHtml() {
		return '<div class="ar-chart-panel">'
			. '<div class="ar-tabs" id="ar-glance-tabs" role="tablist" aria-label="Annual chart views">'
			. '<button type="button" class="ar-tab-btn active" role="tab" aria-selected="true" data-chart="daily">365-day temp &amp; rain</button>'
			. '<button type="button" class="ar-tab-btn" role="tab" aria-selected="false" data-chart="wind">Daily wind &amp; gusts</button>'
			. '<button type="button" class="ar-tab-btn" role="tab" aria-selected="false" data-chart="sun">Daily sunshine</button>'
			. '<button type="button" class="ar-tab-btn" role="tab" aria-selected="false" data-chart="rain">Cumulative rainfall race</button>'
			. '<button type="button" class="ar-tab-btn" role="tab" aria-selected="false" data-chart="temp">Running mean temp race</button>'
			. '</div>'
			. '<div id="ar-chart-legend" class="ar-chart-legend"></div>'
			. '<div id="ar-chart-wrap" class="ar-chart-wrap"></div>'
			. '<div id="ar-chart-cap" class="ar-chart-cap"></div>'
			. '</div>'
			. '<div id="ar-tip" class="ar-tip" role="tooltip" style="display:none"></div>';
	}

	function compareYearsHtml() {
		$T = Wx::getUnitsText(Wx::Temperature);
		$hotLbl = 'Days &ge; ' . Wx::conv(self::HOT_DAY, Wx::Temperature, true, false, -1);
		$latestY = (int)Date::$yr_yest;
		$endShort = date('j M', $this->ts($this->endM, $this->endD));
		$cap = 'Comparing ' . Site::BASE_YEAR . '&ndash;' . $latestY
			. ($this->partial ? (' over the same dates (1 Jan &ndash; ' . $endShort . ')') : '')
			. '. Click any year to open its report.';
		return '<div class="ar-chart-panel">'
			. '<div class="ar-tabs" id="ar-cmp-tabs" role="tablist" aria-label="Comparison metric">'
			. '<button type="button" class="ar-tab-btn active" data-m="tmean">Mean temp</button>'
			. '<button type="button" class="ar-tab-btn" data-m="rain">Rainfall</button>'
			. '<button type="button" class="ar-tab-btn" data-m="sun">Sunshine</button>'
			. '<button type="button" class="ar-tab-btn" data-m="frosts">Air frosts</button>'
			. '<button type="button" class="ar-tab-btn" data-m="hot25">' . $hotLbl . '</button>'
			. '</div>'
			. '<div id="ar-cmp-bars" class="ar-cmp-bars"></div>'
			. '<p class="ar-chart-cap">' . $cap . '</p>'
			. '</div>';
	}

	/** Compact JSON payload for ar-charts.js, already converted to active display units. */
	function chartPayload() {
		LTA::init();
		$convT = function ($v) { if ($v === null) return null; $c = Wx::convNum($v, Wx::Temperature); return round($c !== null ? (float)$c : (float)$v, 1); };
		$convAT = function ($v) { if ($v === null) return null; $c = Wx::convNum($v, Wx::AbsTemp); return round($c !== null ? (float)$c : (float)$v, 1); };
		$convR = function ($v) { if ($v === null) return null; $c = Wx::convNum($v, Wx::Rain); return round($c !== null ? (float)$c : (float)$v, 2); };
		$convW = function ($v) { if ($v === null) return null; $c = Wx::convNum($v, Wx::Wind); return round($c !== null ? (float)$c : (float)$v, 1); };

		// 1) Station daily climate envelope (p10 / med / p90 / mean of tmean per DOY 0..364)
		$allTmean = $this->allYearsVar('tmean');
		$allRain  = $this->allYearsVar('rain');
		$doyBuckets = array_fill(0, 365, []);
		$years = [];
		$latestY = (int)Date::$yr_yest;
		for ($y = Site::BASE_YEAR; $y <= $latestY; $y++) {
			if (!empty($allTmean[$y])) { $years[] = $y; }
		}
		foreach ($years as $y) {
			if (!isset($allTmean[$y])) { continue; }
			foreach ($allTmean[$y] as $m => $days) {
				if (!is_array($days)) { continue; }
				foreach ($days as $d => $v) {
					if (Util::isBlank($v) || !nw3_is_numeric($v)) { continue; }
					$z = (int)date('z', Date::mkdate((int)$m, (int)$d, $y));
					if ($z >= 365) { $z = 364; }
					$doyBuckets[$z][] = (float)$v;
				}
			}
		}
		$jsClim = [];
		$doyMeanRaw = array_fill(0, 365, null);
		for ($z = 0; $z < 365; $z++) {
			$vals = [];
			for ($off = -3; $off <= 3; $off++) {
				$idx = ($z + $off + 365) % 365;
				foreach ($doyBuckets[$idx] as $v) { $vals[] = $v; }
			}
			if ($vals) {
				sort($vals);
				$doyMeanRaw[$z] = array_sum($vals) / count($vals);
				$jsClim[] = [
					$convT(self::percentile($vals, 0.10)),
					$convT(self::percentile($vals, 0.50)),
					$convT(self::percentile($vals, 0.90)),
				];
			} else {
				$jsClim[] = [null, null, null];
			}
		}

		// 2) Selected year daily series
		$sTmin = $this->series('tmin');
		$sTmax = $this->series('tmax');
		$sTmean = $this->series('tmean');
		$sRain = $this->series('rain');
		$sSun  = $this->series('sunhr');
		$sWind = $this->series('wmean');
		$sGust = $this->series('gust');

		$jsDays = [];
		for ($m = 1; $m <= $this->endM; $m++) {
			$e = $this->monthEnd($m);
			for ($d = 1; $d <= $e; $d++) {
				$z = (int)date('z', Date::mkdate($m, $d, $this->year));
				$zc = min(364, $z);
				$tm = isset($sTmean[$m][$d]) ? $sTmean[$m][$d] : null;
				$tn = isset($sTmin[$m][$d]) ? $sTmin[$m][$d] : null;
				$tx = isset($sTmax[$m][$d]) ? $sTmax[$m][$d] : null;
				$rn = isset($sRain[$m][$d]) ? $sRain[$m][$d] : null;
				$sn = isset($sSun[$m][$d]) ? $sSun[$m][$d] : null;
				$wm = isset($sWind[$m][$d]) ? $sWind[$m][$d] : null;
				$wg = isset($sGust[$m][$d]) ? $sGust[$m][$d] : null;
				if ($tm === null && $tn === null && $tx === null && $rn === null && $sn === null && $wm === null) {
					continue;
				}
				$ms = LTA::getDailyAnom('maxsun', $m, $d, $this->year);
				$msVal = (nw3_is_numeric($ms) && (float)$ms > 0) ? round((float)$ms, 2) : null;
				$anRaw = ($tm !== null && $doyMeanRaw[$zc] !== null) ? ($tm - $doyMeanRaw[$zc]) : null;
				$jsDays[] = [
					'doy' => $z,
					'm'   => $m,
					'd'   => $d,
					'ymd' => sprintf('%04d-%02d-%02d', $this->year, $m, $d),
					'tn'  => $convT($tn),
					'tx'  => $convT($tx),
					'tm'  => $convT($tm),
					'an'  => $convAT($anRaw),
					'anC' => $anRaw !== null ? round($anRaw, 1) : null,
					'rn'  => $convR($rn),
					'sn'  => $sn !== null ? round($sn, 1) : null,
					'ms'  => $msVal,
					'wm'  => $convW($wm),
					'wg'  => $convW($wg),
				];
			}
		}

		// 3) Cumulative rainfall & running mean temp race tracks for every year
		$jsTracks = [];
		foreach ($years as $y) {
			$rPts = []; $tPts = [];
			$rSum = 0.0; $tSum = 0.0; $tCnt = 0;
			$ymT = isset($allTmean[$y]) ? $allTmean[$y] : [];
			$ymR = isset($allRain[$y]) ? $allRain[$y] : [];
			$maxM = ($y === (int)Date::$dyear) ? (int)Date::$mon_yest : 12;
			$maxD = ($y === (int)Date::$dyear) ? (int)Date::$day_yest : 31;
			$idx = 0;
			$lastR = null; $lastT = null;
			for ($m = 1; $m <= $maxM; $m++) {
				$dim = (int)Date::get_days_in_month($m, $y);
				$lim = ($m === $maxM) ? min($dim, $maxD) : $dim;
				for ($d = 1; $d <= $lim; $d++) {
					$z = (int)date('z', Date::mkdate($m, $d, $y));
					$hasAny = false;
					if (isset($ymR[$m][$d]) && !Util::isBlank($ymR[$m][$d]) && nw3_is_numeric($ymR[$m][$d])) {
						$rSum += (float)$ymR[$m][$d];
						$hasAny = true;
					}
					if (isset($ymT[$m][$d]) && !Util::isBlank($ymT[$m][$d]) && nw3_is_numeric($ymT[$m][$d])) {
						$tSum += (float)$ymT[$m][$d];
						$tCnt++;
						$hasAny = true;
					}
					if (!$hasAny) { continue; }
					$lastR = [$z, $convR($rSum)];
					if ($tCnt >= 5) { $lastT = [$z, $convT($tSum / $tCnt)]; }
					if ($idx % 3 === 0) {
						$rPts[] = $lastR;
						if ($lastT !== null) { $tPts[] = $lastT; }
					}
					$idx++;
				}
			}
			if ($lastR !== null && (!$rPts || $rPts[count($rPts) - 1][0] !== $lastR[0])) { $rPts[] = $lastR; }
			if ($lastT !== null && (!$tPts || $tPts[count($tPts) - 1][0] !== $lastT[0])) { $tPts[] = $lastT; }
			if ($rPts || $tPts) {
				$jsTracks[] = ['y' => $y, 'rain' => $rPts, 'temp' => $tPts];
			}
		}

		// 4) Multi-year comparison bars (same date slice for partial year)
		$stTemp  = $this->metricStats('tmean', 'mean');
		$stRain  = $this->metricStats('rain', 'sum');
		$stSun   = $this->metricStats('sunhr', 'sum');
		$stFrost = $this->metricStats('nightmin', 'count_lt0');
		$stHot   = $this->metricStats('tmax', 'count_ge25');
		$jsCompare = [];
		foreach ($years as $y) {
			$jsCompare[] = [
				'y'      => $y,
				'tmean'  => isset($stTemp['byYear'][$y])  ? $convT($stTemp['byYear'][$y])  : null,
				'rain'   => isset($stRain['byYear'][$y])  ? $convR($stRain['byYear'][$y])  : null,
				'sun'    => isset($stSun['byYear'][$y])   ? (int)round($stSun['byYear'][$y]) : null,
				'frosts' => isset($stFrost['byYear'][$y]) ? (int)round($stFrost['byYear'][$y]) : null,
				'hot25'  => isset($stHot['byYear'][$y])   ? (int)round($stHot['byYear'][$y]) : null,
			];
		}

		$galeConv = Wx::convNum(self::GALE_GUST, Wx::Wind);
		return [
			'reqY'      => $this->year,
			'isPartial' => $this->partial,
			'endShort'  => date('j M', $this->ts($this->endM, $this->endD)),
			'units'     => [
				'T' => Wx::getUnitsText(Wx::Temperature),
				'R' => Wx::getUnitsText(Wx::Rain),
				'W' => Wx::getUnitsText(Wx::Wind),
				'gale' => $galeConv !== null ? round((float)$galeConv, 1) : self::GALE_GUST,
			],
			'days'      => $jsDays,
			'clim'      => $jsClim,
			'tracks'    => $jsTracks,
			'compare'   => $jsCompare,
		];
	}

	// ---- Monthly breakdown with inline bars ----

	private static function cellHtml($html, $class, $extra = '') {
		return '<td class="' . htmlspecialchars(trim($class . ' ' . $extra)) . '">' . $html . '</td>';
	}

	private static function blank() { return '<td class="reportday">-</td>'; }

	/** Colour class for a monthly (or annual) total on the per-day scale, as the data tables do. */
	private static function sumClass($type, $value, $unit, $months = 1) {
		$num = Wx::convNum($value, $unit);
		return Report::valcolForType($type, ($num === null ? 0 : $num) / Report::valcolSumOffsetForType($type) / max(1, $months));
	}

	private static function valClass($type, $value, $unit) {
		$num = Wx::convNum($value, $unit);
		return Report::valcolForType($type, $num === null ? (float)$value : $num);
	}

	/** Diverging mini bar for temperature anomaly (scaled to ±4 °C). */
	private static function tempAnomBar($anomC) {
		if ($anomC === null) { return ''; }
		$mag = min(50.0, abs($anomC) / 4.0 * 50.0);
		if ($mag < 2.0) { $mag = 2.0; }
		if ($anomC >= 0) {
			$left = 50.0;
			$col = ($anomC >= 1.5) ? '#c0392b' : '#e07a5f';
		} else {
			$left = 50.0 - $mag;
			$col = ($anomC <= -1.5) ? '#1b6ca8' : '#5fa8d3';
		}
		return '<span class="ar-div-bar" aria-hidden="true">'
			. '<span class="ar-div-mid"></span>'
			. '<span class="ar-div-fill" style="left:' . number_format($left, 1) . '%;width:' . number_format($mag, 1) . '%;background:' . $col . '"></span>'
			. '</span>';
	}

	/** Horizontal proportional mini bar for rain/sun % of normal (100% tick at 50% width, max 200%). */
	private static function pctBar($pct, $kind) {
		if ($pct === null) { return ''; }
		$w = min(100.0, max(3.0, $pct / 2.0));
		if ($kind === 'rain') {
			$col = ($pct >= 120) ? '#0077b6' : (($pct <= 70) ? '#d68910' : '#5fa8d3');
		} else {
			$col = ($pct >= 115) ? '#d68910' : (($pct <= 85) ? '#8d99ae' : '#e9b44c');
		}
		return '<span class="ar-pct-bar" aria-hidden="true">'
			. '<span class="ar-pct-tick"></span>'
			. '<span class="ar-pct-fill" style="width:' . number_format($w, 1) . '%;background:' . $col . '"></span>'
			. '</span>';
	}

	/** One row of the breakdown: $m = 1..12, or null for the year total. */
	private function breakdownRow($m) {
		$T = Wx::Temperature;
		$year = ($m === null);
		$months = $year ? max(1, $this->lastMonth) : 1;
		$h = '';

		// Mean temp (with diverging anomaly bar)
		$tm = $this->mean('tmean', $m);
		if ($tm === null) { $h .= self::blank(); }
		else {
			$n = $this->normal('tmean', $m);
			$anomC = ($n !== null) ? ($tm - $n) : null;
			$h .= self::cellHtml(
				Wx::conv($tm, $T, false)
				. '<span class="ar-sub">' . self::tempAnom($tm, $n) . '</span>'
				. self::tempAnomBar($anomC),
				self::valClass('tmean', $tm, $T)
			);
		}

		// Mean Max & Mean Min
		foreach (['tmax', 'tmin'] as $v) {
			$x = $this->mean($v, $m);
			if ($x === null) { $h .= self::blank(); continue; }
			$h .= self::cellHtml(Wx::conv($x, $T, false) . '<span class="ar-sub">' . self::tempAnom($x, $this->normal($v, $m)) . '</span>', self::valClass($v, $x, $T));
		}

		// Highest Max & Lowest Min
		foreach ([['tmax', true], ['tmin', false]] as $e) {
			$x = $this->extreme($e[0], $e[1], $m);
			if ($x === null) { $h .= self::blank(); continue; }
			$h .= self::cellHtml(Wx::conv($x['v'], $T, false) . '<span class="ar-sub">' . $this->dayLink($x['m'], $x['d']) . '</span>', self::valClass($e[0], $x['v'], $T));
		}

		// Rain (with % of avg bar), Rain days, Wettest day
		$rain = $this->sum('rain', $m);
		if ($rain === null) { $h .= self::blank() . self::blank() . self::blank(); }
		else {
			$rn = $this->normal('rain', $m);
			$rpct = ($rn !== null && (float)$rn > 0) ? (100.0 * $rain / (float)$rn) : null;
			$h .= self::cellHtml(
				Wx::conv($rain, Wx::Rain, false)
				. '<span class="ar-sub">' . self::pctOf($rain, $rn) . '</span>'
				. self::pctBar($rpct, 'rain'),
				self::sumClass('rain', $rain, Wx::Rain, $months)
			);
			$rd = $this->countIf('rain', function ($v) { return $v >= 1; }, $m);
			$h .= self::cellHtml($rd, Report::dayCountClass($year ? $rd / $months : $rd));
			$x = $this->extreme('rain', true, $m);
			$h .= self::cellHtml(Wx::conv($x['v'], Wx::Rain, false) . ($x['v'] > 0 ? '<span class="ar-sub">' . $this->dayLink($x['m'], $x['d']) . '</span>' : ''), self::valClass('rain', $x['v'], Wx::Rain));
		}

		// Sunshine (with % of avg bar)
		$sun = $this->sum('sunhr', $m);
		if ($sun === null) { $h .= self::blank(); }
		else {
			$sn = $this->normal('sunhr', $m);
			$spct = ($sn !== null && (float)$sn > 0) ? (100.0 * $sun / (float)$sn) : null;
			$h .= self::cellHtml(
				Wx::conv($sun, Wx::Hours, false)
				. '<span class="ar-sub">' . self::pctOf($sun, $sn) . '</span>'
				. self::pctBar($spct, 'sun'),
				self::sumClass('sunhr', $sun, Wx::Hours, $months)
			);
		}

		// Wind mean & max gust
		$w = $this->mean('wmean', $m);
		$h .= ($w === null) ? self::blank() : self::cellHtml(Wx::conv($w, Wx::Wind, false), self::valClass('wmean', $w, Wx::Wind));
		$g = $this->extreme('gust', true, $m);
		$h .= ($g === null) ? self::blank() : self::cellHtml(Wx::conv($g['v'], Wx::Wind, false) . '<span class="ar-sub">' . $this->dayLink($g['m'], $g['d']) . '</span>', self::valClass('gust', $g['v'], Wx::Wind));

		// Snow days (air frosts, days >= 25, and thunder trimmed to keep the table compact)
		$snow = $this->countIf('snow', function ($v) { return $v > 0; }, $m);
		$h .= ($snow === null) ? self::blank() : self::cellHtml($snow, $snow ? Report::dayCountClass($year ? $snow / $months : $snow) : 'ar-zero');
		return $h;
	}

	function breakdownHtml() {
		$T = Wx::getUnitsText(Wx::Temperature);
		$R = Wx::getUnitsText(Wx::Rain);
		$W = Wx::getUnitsText(Wx::Wind);
		$cols = [
			['Mean', "Mean temperature ($T) and anomaly vs 1991-2020 normal"],
			['Max', "Mean maximum temperature ($T) and anomaly"],
			['Min', "Mean minimum temperature ($T) and anomaly"],
			['High', "Highest maximum ($T)"],
			['Low', "Lowest minimum ($T)"],
			['Rain', "Rainfall ($R) and % of 1991-2020 normal"],
			['Rain days', 'Days with at least ' . Wx::conv(1, Wx::Rain, true, false, -1)],
			['Wettest', "Wettest day ($R)"],
			['Sun', 'Sunshine (hrs) and % of 1991-2020 normal'],
			['Wind', "Mean wind speed ($W)"],
			['Gust', "Highest gust ($W)"],
			['Snow', 'Days of falling snow'],
		];
		$h = '<div class="hm-break-scroll ar-break-scroll"><table class="hm-break ar-break">';
		$h .= '<thead><tr><th class="hm-day" scope="col">Month</th>';
		foreach ($cols as $c) { $h .= '<th scope="col" title="' . htmlspecialchars(html_entity_decode($c[1])) . '">' . $c[0] . '</th>'; }
		$h .= '</tr><tr class="ar-units"><th class="hm-day"></th>';
		foreach ([$T, $T, $T, $T, $T, $R, '', $R, 'hrs', $W, $W, ''] as $u) { $h .= '<th>' . $u . '</th>'; }
		$h .= '</tr></thead><tbody>';
		for ($m = 1; $m <= 12; $m++) {
			$h .= '<tr><th class="hm-day" scope="row">';
			if ($m > $this->endM) {
				$h .= Date::$months3[$m - 1] . '</th>';
				$h .= str_repeat('<td class="ar-future"></td>', count($cols));
			} else {
				$h .= $this->monthLink($m);
				if ($this->monthPartial($m)) { $h .= ' <span class="rkf-prov" title="to ' . date('j M', $this->ts($m, $this->monthEnd($m))) . '">so far</span>'; }
				$h .= '</th>' . $this->breakdownRow($m);
			}
			$h .= '</tr>';
		}
		$h .= '<tr class="ar-total"><th class="hm-day" scope="row">' . ($this->partial ? 'Year so far' : 'Year') . '</th>' . $this->breakdownRow(null) . '</tr>';
		return $h . '</tbody></table></div>';
	}

	// ---- Records & longest spells ----

	private function longestSpell($var, $pred) {
		$s = $this->series($var);
		$best = null;
		$curLen = 0;
		$curStart = null;
		$prev = null;
		for ($m = 1; $m <= $this->endM; $m++) {
			$e = $this->monthEnd($m);
			for ($d = 1; $d <= $e; $d++) {
				if (isset($s[$m][$d]) && $pred($s[$m][$d])) {
					if ($curLen === 0) { $curStart = [$m, $d]; }
					$curLen++;
					$prev = [$m, $d];
					if ($best === null || $curLen > $best['len']) {
						$best = ['len' => $curLen, 'sM' => $curStart[0], 'sD' => $curStart[1], 'eM' => $prev[0], 'eD' => $prev[1]];
					}
				} else {
					$curLen = 0;
				}
			}
		}
		return ($best !== null && $best['len'] >= 2) ? $best : null;
	}

	private function calendarRecords($var, $high, $minVal = null) {
		$all = $this->allYearsVar($var);
		$latestY = (int)Date::$yr_yest;
		$bestByDate = [];
		for ($y = Site::BASE_YEAR; $y <= $latestY; $y++) {
			if (!isset($all[$y]) || !is_array($all[$y])) { continue; }
			foreach ($all[$y] as $m => $days) {
				if (!is_array($days)) { continue; }
				$m = (int)$m;
				foreach ($days as $d => $v) {
					$d = (int)$d;
					if (Util::isBlank($v) || !nw3_is_numeric($v)) { continue; }
					$fv = (float)$v;
					if ($minVal !== null && $fv < $minVal) { continue; }
					$key = sprintf('%02d-%02d', $m, $d);
					if (!isset($bestByDate[$key]) || ($high ? $fv > $bestByDate[$key]['v'] : $fv < $bestByDate[$key]['v'])) {
						$bestByDate[$key] = ['y' => $y, 'm' => $m, 'd' => $d, 'v' => $fv];
					}
				}
			}
		}
		$hits = [];
		foreach ($bestByDate as $r) {
			if ($r['y'] === $this->year) { $hits[] = $r; }
		}
		usort($hits, function ($a, $b) use ($high) {
			if ($a['v'] == $b['v']) { return 0; }
			return $high ? ($b['v'] <=> $a['v']) : ($a['v'] <=> $b['v']);
		});
		return $hits;
	}

	function recordsAndSpellsHtml() {
		$recHi   = $this->calendarRecords('tmax', true);
		$recLo   = $this->calendarRecords('tmin', false);
		$recRain = $this->calendarRecords('rain', true, 1.0);
		$recSun  = $this->calendarRecords('sunhr', true, 0.5);

		$fmtRecList = function ($list, $unit) {
			$top = array_slice($list, 0, 3);
			$parts = [];
			foreach ($top as $r) {
				$parts[] = $this->dayLink($r['m'], $r['d']) . ' (' . Wx::conv($r['v'], $unit) . ')';
			}
			return implode(', ', $parts);
		};

		$left = '<div class="ar-box">'
			. '<h3>Daily calendar records set in ' . $this->year . ' <small>(since ' . Site::BASE_YEAR . ')</small></h3>'
			. '<div class="ar-rec-pills">'
			. '<span class="ar-rec-pill warm"><b>' . count($recHi) . '</b> warmest-for-date</span>'
			. '<span class="ar-rec-pill cold"><b>' . count($recLo) . '</b> coldest-for-date</span>'
			. '<span class="ar-rec-pill wet"><b>' . count($recRain) . '</b> wettest-for-date</span>'
			. '<span class="ar-rec-pill sun"><b>' . count($recSun) . '</b> sunniest-for-date</span>'
			. '</div><ul class="ar-rec-list">';
		if ($recHi)   { $left .= '<li><b>Top warm records:</b> ' . $fmtRecList($recHi, Wx::Temperature) . '</li>'; }
		if ($recLo)   { $left .= '<li><b>Top cold records:</b> ' . $fmtRecList($recLo, Wx::Temperature) . '</li>'; }
		if ($recRain) { $left .= '<li><b>Top rain records:</b> ' . $fmtRecList($recRain, Wx::Rain) . '</li>'; }
		if ($recSun)  { $left .= '<li><b>Top sun records:</b> ' . $fmtRecList($recSun, Wx::Hours) . '</li>'; }
		if (!$recHi && !$recLo && !$recRain && !$recSun) {
			$left .= '<li>No daily calendar records currently held by ' . $this->year . '.</li>';
		}
		$left .= '</ul></div>';

		$spDry   = $this->longestSpell('rain', function ($v) { return $v < 0.2; });
		$spWet   = $this->longestSpell('rain', function ($v) { return $v >= 1.0; });
		$spHot   = $this->longestSpell('tmax', function ($v) { return $v >= self::HOT_DAY; });
		$spFrost = $this->longestSpell('nightmin', function ($v) { return $v < 0.0; });
		$spSun   = $this->longestSpell('sunhr', function ($v) { return $v >= 6.0; });

		$spells = [
			['Dry spell (&lt; ' . Wx::conv(0.2, Wx::Rain) . ')', $spDry],
			['Wet spell (&ge; ' . Wx::conv(1, Wx::Rain, true, false, -1) . ')', $spWet],
			['Warm run (&ge; ' . Wx::conv(self::HOT_DAY, Wx::Temperature, true, false, -1) . ')', $spHot],
			['Air frost run (&lt; ' . Wx::conv(0, Wx::Temperature, true, false, -1) . ')', $spFrost],
			['Sunny run (&ge; 6 hrs)', $spSun],
		];

		$right = '<div class="ar-box">'
			. '<h3>Longest spells in ' . $this->year . '</h3>'
			. '<ul class="ar-spell-list">';
		$anySpell = false;
		foreach ($spells as $sp) {
			if ($sp[1] === null) { continue; }
			$anySpell = true;
			$s = $sp[1];
			$right .= '<li><span>' . $sp[0] . '</span>'
				. '<span><b>' . $s['len'] . ' days</b> <small>('
				. $this->dayLink($s['sM'], $s['sD']) . ' &ndash; ' . $this->dayLink($s['eM'], $s['eD'])
				. ')</small></span></li>';
		}
		if (!$anySpell) { $right .= '<li>No multi-day spells recorded.</li>'; }
		$right .= '</ul></div>';

		return '<div class="ar-twocol">' . $left . $right . '</div>';
	}

	// ---- Standout days cards ----

	function standoutDaysHtml() {
		$items = [
			['Hottest day',       $this->extreme('tmax', true),    Wx::Temperature, 'warm'],
			['Coldest night',     $this->extreme('tmin', false),   Wx::Temperature, 'cold'],
			['Coldest day',       $this->extreme('tmax', false),   Wx::Temperature, 'cold'],
			['Warmest night',     $this->extreme('tmin', true),    Wx::Temperature, 'warm'],
			['Wettest day',       $this->extreme('rain', true),    Wx::Rain,        'blue'],
			['Windiest gust',     $this->extreme('gust', true),    Wx::Wind,        'muted'],
			['Sunniest day',      $this->extreme('sunhr', true),   Wx::Hours,       'amber'],
			['Widest temp swing', $this->extreme('trange', true),  Wx::AbsTemp,     'green'],
			['Lowest pressure',   $this->extreme('pmin', false),   Wx::Pressure,    'muted'],
			['Highest pressure',  $this->extreme('pmax', true),    Wx::Pressure,    'green'],
		];
		$h = '<div class="ar-standout-grid">';
		foreach ($items as $it) {
			list($label, $row, $unit, $tone) = $it;
			$h .= '<div class="ar-scard t-' . $tone . '">';
			$h .= '<div class="sc-l">' . $label . '</div>';
			if ($row !== null) {
				$h .= '<div class="sc-v">' . Wx::conv($row['v'], $unit) . '</div>';
				$h .= '<div class="sc-d">' . $this->dayLink($row['m'], $row['d']) . '</div>';
			} else {
				$h .= '<div class="sc-v">&ndash;</div>';
			}
			$h .= '</div>';
		}
		return $h . '</div>';
	}

	// ---- Manual annual report splitter ----

	/**
	 * Parses site/annual-reports/YYYY.php into ['written', 'website_stats', 'timelapse'],
	 * removing legacy embedded charts and "Key averages and extremes" / "Summary of Data".
	 */
	static function parseManualReport($year) {
		$path = __DIR__ . '/annual-reports/' . (int)$year . '.php';
		if (!is_file($path)) { return null; }
		if (!defined('NW3_ANNUAL_REPORT')) { define('NW3_ANNUAL_REPORT', true); }
		ob_start();
		include $path;
		$html = (string)ob_get_clean();

		// 1) Strip legacy embedded charts (2020-2025 Highcharts block, 2016-2019 static PNG block)
		$html = preg_replace('~<div[^>]*>\s*<h3>Monthly charts</h3>.*?<a href="/charts\.php">More charts</a>\s*</div>~is', '', $html);
		$html = preg_replace('~<div[^>]*>\s*<img src="/201\d/.*?<a href="/charts\.php">More charts</a>\s*</div>~is', '', $html);

		// 2) Extract Weather cam timelapse (from its <h3> to end of file)
		$timelapse = '';
		if (preg_match('~(?:<p>\s*)?(<h3[^>]*>\s*Weather cam timelapse.*)~is', $html, $m, PREG_OFFSET_CAPTURE)) {
			$timelapse = trim($m[1][0]);
			$html = substr($html, 0, $m[0][1]);
		}

		// 3) Extract Website stats (2020-2025 <h3>Website stats</h3> block)
		$webStats = '';
		if (preg_match('~(<h3[^>]*>\s*Website stats\s*</h3>.*)~is', $html, $m, PREG_OFFSET_CAPTURE)) {
			$webStats = trim($m[1][0]);
			$html = substr($html, 0, $m[0][1]);
		}

		// 4) Junk "Key averages and extremes" (2020-2025) and "Summary of Data" (2014-2019)
		$html = preg_replace('~<h3[^>]*>\s*(?:Key averages and extremes|Summary of Data)\s*</h3>.*$~is', '', $html);

		// Clean up trailing empty <p> tags left by legacy markup
		$html = trim(preg_replace('~(?:</?p>\s*)+$~i', '', trim($html)));

		return [
			'written'       => $html,
			'website_stats' => $webStats,
			'timelapse'     => $timelapse,
		];
	}

	// ---- Collapsed monthly chart with selector ----

	function monthlyChartSelectorHtml() {
		$quickVars = ['tmean', 'rain', 'sunhr', 'wmean', 'gust', 'pmean'];
		$options = [];
		$firstUrl = '';
		$firstVar = 'tmean';
		$selectHtml = '<select id="ar-mchart-sel" class="ar-mchart-select" aria-label="Select monthly chart variable">';
		foreach (Report::$categories as $cat => $vars) {
			$groupOpts = '';
			foreach ($vars as $v) {
				if (!isset(Wx::$daily[$v])) { continue; }
				$summable = !empty(Wx::$daily[$v]['summable']) || !empty(Wx::$daily[$v]['count-only']);
				$params = [
					'type'         => $v,
					'mode'         => 'monthly',
					'year'         => $this->year,
					'summary_type' => $summable ? Data::SUMMARY_SUM : Data::SUMMARY_MEAN,
				];
				if (!empty(Wx::$daily[$v]['anomaly'])) { $params['lta'] = 1; }
				$url = Charts::url('histdata.php', $params);
				$label = Wx::$daily[$v]['description'];
				$options[$v] = ['label' => $label, 'url' => $url];
				$sel = ($v === $firstVar) ? ' selected="selected"' : '';
				if ($v === $firstVar) { $firstUrl = $url; }
				$groupOpts .= '<option value="' . htmlspecialchars($v) . '" data-url="' . htmlspecialchars($url) . '"' . $sel . '>' . htmlspecialchars($label) . '</option>';
			}
			if ($groupOpts !== '') {
				$selectHtml .= '<optgroup label="' . htmlspecialchars($cat) . '">' . $groupOpts . '</optgroup>';
			}
		}
		$selectHtml .= '</select>';

		$quickHtml = '<div class="ar-tabs ar-mchart-quick">';
		foreach ($quickVars as $qv) {
			if (!isset($options[$qv])) { continue; }
			$short = [
				'tmean' => 'Mean temp',
				'rain'  => 'Rainfall',
				'sunhr' => 'Sunshine',
				'wmean' => 'Mean wind',
				'gust'  => 'Max gust',
				'pmean' => 'Pressure',
			][$qv];
			$cls = ($qv === $firstVar) ? 'ar-tab-btn active' : 'ar-tab-btn';
			$quickHtml .= '<button type="button" class="' . $cls . '" data-var="' . htmlspecialchars($qv) . '">' . htmlspecialchars($short) . '</button>';
		}
		$quickHtml .= '</div>';

		$h = '<div class="ar-chart-panel ar-mchart-panel">'
			. '<div class="ar-mchart-bar">'
			. $quickHtml
			. '<label class="ar-mchart-picker"><span>All variables:</span> ' . $selectHtml . '</label>'
			. '</div>'
			. '<div id="ar-mchart-box" class="wxchart wxchart-loading" style="min-height:320px;" data-init-url="' . htmlspecialchars($firstUrl) . '"></div>'
			. '<p class="ar-chart-cap">Monthly summary for ' . $this->year . ' with 1991&ndash;2020 climate normals where available. '
			. '<a href="/wxhistmonth.php?year=' . $this->year . '&amp;month=1">View detailed monthly reports</a>.</p>'
			. '</div>';
		return $h;
	}
}
