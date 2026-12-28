<?php
/**
 * Sun & Moon (wx6.php) and Sunshine Detail (wx11.php) page sections.
 *
 * Astronomy: solar elevation arc, 24-hour twilight bar, solstice milestones, annual daylight/sunshine curve,
 * moon phase discs (Meeus). Sunshine hours: last 14 days of minute-by-minute webcam sunshine ribbons and
 * station sunshine totals, streaks and records from the daily datm files (2009 onwards).
 *
 * Data: ROOT . 'datmYYYY.csv' (daily sunshine hours) and the webcam sunlog (NW3_SUNLOG_DIR, sunlog/YYYYMMDD.csv
 * and latest.json). Aggregates are cached in CACHE_ROOT.
 */
class SunPages {
	const FIRST_YEAR = 2009;

	public static $d = [];

	public static function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
	public static function lat(): float { return (float)Site::LATITUDE; }
	public static function lon(): float { return (float)Site::LONGITUDE; }
	public static function sunlogDir(): string {
		return defined('NW3_SUNLOG_DIR') ? NW3_SUNLOG_DIR : ROOT . 'sunlog/';
	}

public static function is_leap_y(int $y): bool { return ($y % 4 === 0 && $y % 100 !== 0) || ($y % 400 === 0); }
public static function s_num($v): ?float {
    if ($v === null) return null;
    $t = trim((string)$v);
    if ($t === '' || !is_numeric($t)) return null;
    return (float)$t;
}
public static function s_rng(?float $v, float $lo, float $hi): ?float {
    return ($v !== null && $v >= $lo && $v <= $hi) ? $v : null;
}
public static function fmt_hm(float $sec): string {
    $s = max(0, (int)round($sec));
    $h = intdiv($s, 3600);
    $m = intdiv($s % 3600, 60);
    return sprintf('%02d:%02d', $h, $m);
}
public static function fmt_hm_words(float $sec): string {
    $s = max(0, (int)round($sec));
    $h = intdiv($s, 3600);
    $m = intdiv($s % 3600, 60);
    return sprintf('%dh %02dm', $h, $m);
}
public static function fmt_delta_hms(float $sec): string {
    $sign = $sec >= 0 ? '+' : '-';
    $a = (int)round(abs($sec));
    $h = intdiv($a, 3600);
    $m = intdiv($a % 3600, 60);
    $s = $a % 60;
    return sprintf('%s%02d:%02d:%02d', $sign, $h, $m, $s);
}
public static function fmt_delta_ms(float $sec): string {
    $sign = $sec >= 0 ? '+' : '−';
    $a = (int)round(abs($sec));
    $m = intdiv($a, 60);
    $s = $a % 60;
    return $m > 0 ? sprintf('%s%dm %02ds', $sign, $m, $s) : sprintf('%s%ds', $sign, $s);
}
public static function fmt_delta_hm(float $sec): string {
    $sign = $sec >= 0 ? '+' : '−';
    $a = (int)round(abs($sec));
    $h = intdiv($a, 3600);
    $m = intdiv($a % 3600, 60);
    return $h > 0 ? sprintf('%s%dh %02dm', $sign, $h, $m) : sprintf('%s%dm', $sign, $m);
}
public static function solar_declination_rad(int $doy): float {
    $g = 2.0 * M_PI * ($doy - 1) / 365.0;
    return 0.006918 - 0.399912 * cos($g) + 0.070257 * sin($g)
         - 0.006758 * cos(2 * $g) + 0.000907 * sin(2 * $g)
         - 0.002697 * cos(3 * $g) + 0.00148  * sin(3 * $g);
}
public static function solar_max_alt_deg(int $doy): float {
    $latR = deg2rad(self::lat());
    $dec = self::solar_declination_rad($doy);
    $sinA = sin($latR) * sin($dec) + cos($latR) * cos($dec);
    return rad2deg(asin(max(-1.0, min(1.0, $sinA))));
}
public static function sun_info_day(string $ymd): array {
    $noon = strtotime($ymd . ' 12:00:00');
    $si = date_sun_info($noon, self::lat(), self::lon());
    $doy = (int)date('z', $noon) + 1;
    $sr = is_int($si['sunrise']) ? $si['sunrise'] : null;
    $ss = is_int($si['sunset']) ? $si['sunset'] : null;
    $len = ($sr !== null && $ss !== null) ? max(0, $ss - $sr) : 0;
    $dayStart = strtotime($ymd . ' 00:00:00');
    $toMin = function (?int $ts) use ($dayStart): ?float {
        return $ts !== null ? ($ts - $dayStart) / 60.0 : null;
    };
    return [
        'date' => $ymd,
        'doy' => $doy,
        'sr_ts' => $sr,
        'ss_ts' => $ss,
        'tr_ts' => is_int($si['transit']) ? $si['transit'] : null,
        'ctb_ts' => is_int($si['civil_twilight_begin']) ? $si['civil_twilight_begin'] : null,
        'cte_ts' => is_int($si['civil_twilight_end']) ? $si['civil_twilight_end'] : null,
        'ntb_ts' => is_int($si['nautical_twilight_begin']) ? $si['nautical_twilight_begin'] : null,
        'nte_ts' => is_int($si['nautical_twilight_end']) ? $si['nautical_twilight_end'] : null,
        'atb_ts' => is_int($si['astronomical_twilight_begin']) ? $si['astronomical_twilight_begin'] : null,
        'ate_ts' => is_int($si['astronomical_twilight_end']) ? $si['astronomical_twilight_end'] : null,
        'sr_min' => $toMin($sr),
        'ss_min' => $toMin($ss),
        'tr_min' => $toMin(is_int($si['transit']) ? $si['transit'] : null),
        'ctb_min' => $toMin(is_int($si['civil_twilight_begin']) ? $si['civil_twilight_begin'] : null),
        'cte_min' => $toMin(is_int($si['civil_twilight_end']) ? $si['civil_twilight_end'] : null),
        'ntb_min' => $toMin(is_int($si['nautical_twilight_begin']) ? $si['nautical_twilight_begin'] : null),
        'nte_min' => $toMin(is_int($si['nautical_twilight_end']) ? $si['nautical_twilight_end'] : null),
        'atb_min' => $toMin(is_int($si['astronomical_twilight_begin']) ? $si['astronomical_twilight_begin'] : null),
        'ate_min' => $toMin(is_int($si['astronomical_twilight_end']) ? $si['astronomical_twilight_end'] : null),
        'len_s' => $len,
        'len_h' => $len / 3600.0,
        'max_alt' => round(self::solar_max_alt_deg($doy), 1),
    ];
}
public static function fmt_clock(?int $ts): string {
    return $ts !== null ? date('H:i', $ts) : '—';
}
public static function pctile(array $sorted, float $p): ?float {
    $n = count($sorted);
    if ($n === 0) return null;
    $idx = $p * ($n - 1);
    $lo = (int)floor($idx);
    $hi = (int)ceil($idx);
    if ($lo === $hi) return $sorted[$lo];
    return $sorted[$lo] + ($sorted[$hi] - $sorted[$lo]) * ($idx - $lo);
}

// --- Astronomical Ephemeris (Meeus) for Moon phases, Moonrise/set/transit, Equinoxes/Solstices ---
public static function unix_to_jd(float $ts): float { return $ts / 86400.0 + 2440587.5; }
public static function jd_to_unix(float $jd): int { return (int)round(($jd - 2440587.5) * 86400.0); }
public static function norm_deg(float $d): float { $r = fmod($d, 360.0); return $r < 0 ? $r + 360.0 : $r; }

// Meeus Ch. 49: True phase time (k integer=New, +0.25=First Q, +0.5=Full, +0.75=Last Q)
public static function meeus_moon_phase_ts(float $k): int {
    $T = $k / 1236.85;
    $T2 = $T * $T;
    $T3 = $T2 * $T;
    $T4 = $T3 * $T;
    $jde = 2451550.09766 + 29.530588861 * $k + 0.00015437 * $T2 - 0.000000150 * $T3 + 0.00000000073 * $T4;
    $E = 1.0 - 0.002516 * $T - 0.0000074 * $T2;
    $M  = deg2rad(self::norm_deg(2.5534 + 29.10535670 * $k - 0.0000014 * $T2 - 0.00000011 * $T3));
    $Mp = deg2rad(self::norm_deg(201.5643 + 385.81693528 * $k + 0.0107582 * $T2 + 0.00001238 * $T3 - 0.000000058 * $T4));
    $F  = deg2rad(self::norm_deg(160.7108 + 390.67050284 * $k - 0.0016118 * $T2 - 0.00000227 * $T3 + 0.000000011 * $T4));
    $Om = deg2rad(self::norm_deg(124.7746 - 1.56375588 * $k + 0.0020672 * $T2 + 0.00000215 * $T3));
    $frac = $k - floor($k);
    $corr = 0.0;
    if (abs($frac) < 0.01) { // New Moon
        $corr = -0.40720 * sin($Mp) + 0.17241 * $E * sin($M) + 0.01608 * sin(2 * $Mp)
              + 0.01039 * sin(2 * $F) + 0.00739 * $E * sin($Mp - $M) - 0.00514 * $E * sin($Mp + $M)
              + 0.00208 * $E * $E * sin(2 * $M) - 0.00111 * sin($Mp - 2 * $F) - 0.00057 * sin($Mp + 2 * $F)
              + 0.00056 * $E * sin(2 * $Mp + $M) - 0.00042 * sin(3 * $Mp) + 0.00042 * $E * sin($M + 2 * $F)
              + 0.00038 * $E * sin($M - 2 * $F) - 0.00024 * $E * sin(2 * $Mp - $M) - 0.00017 * sin($Om);
    } elseif (abs($frac - 0.5) < 0.01) { // Full Moon
        $corr = -0.40614 * sin($Mp) + 0.17302 * $E * sin($M) + 0.01614 * sin(2 * $Mp)
              + 0.01043 * sin(2 * $F) + 0.00734 * $E * sin($Mp - $M) - 0.00515 * $E * sin($Mp + $M)
              + 0.00209 * $E * $E * sin(2 * $M) - 0.00111 * sin($Mp - 2 * $F) - 0.00057 * sin($Mp + 2 * $F)
              + 0.00056 * $E * sin(2 * $Mp + $M) - 0.00042 * sin(3 * $Mp) + 0.00042 * $E * sin($M + 2 * $F)
              + 0.00038 * $E * sin($M - 2 * $F) - 0.00024 * $E * sin(2 * $Mp - $M) - 0.00017 * sin($Om);
    } else { // First or Last Quarter
        $corr = -0.62801 * sin($Mp) + 0.17172 * $E * sin($M) - 0.01183 * $E * sin($Mp + $M)
              + 0.00862 * sin(2 * $Mp) + 0.00804 * sin(2 * $F) + 0.00454 * $E * sin($Mp - $M)
              + 0.00204 * $E * $E * sin(2 * $M) - 0.00180 * sin($Mp - 2 * $F) - 0.00070 * sin($Mp + 2 * $F)
              - 0.00040 * sin(3 * $Mp) - 0.00034 * $E * sin(2 * $Mp - $M) + 0.00032 * $E * sin($M + 2 * $F)
              + 0.00032 * $E * sin($M - 2 * $F) - 0.00028 * $E * $E * sin($Mp + 2 * $M)
              + 0.00027 * $E * sin(2 * $Mp + $M) - 0.00017 * sin($Om);
        $W = 0.00306 - 0.00038 * $E * cos($M) + 0.00026 * cos($Mp) - 0.00002 * cos($Mp - $M) + 0.00002 * cos($Mp + $M) + 0.00002 * cos(2 * $F);
        $corr += (abs($frac - 0.25) < 0.01) ? $W : -$W;
    }
    // Delta-T ~ 69s for 2020s (convert JDE to UTC)
    return self::jd_to_unix($jde + $corr - 69.0 / 86400.0);
}

// Meeus Ch. 47 truncated lunar position -> topocentric altitude & distance
public static function moon_position(float $ts): array {
    $jd = self::unix_to_jd($ts);
    $T = ($jd - 2451545.0) / 36525.0;
    $Lp = self::norm_deg(218.3164477 + 481267.88123421 * $T - 0.0015786 * $T * $T);
    $D  = self::norm_deg(297.8501921 + 445267.1114034 * $T - 0.0018819 * $T * $T);
    $M  = self::norm_deg(357.5291092 + 35999.0502909 * $T - 0.0001536 * $T * $T);
    $Mp = self::norm_deg(134.9633964 + 477198.8675055 * $T + 0.0087414 * $T * $T);
    $F  = self::norm_deg(93.2720950  + 483202.0175233 * $T - 0.0036539 * $T * $T);

    $Dr = deg2rad($D); $Mr = deg2rad($M); $Mpr = deg2rad($Mp); $Fr = deg2rad($F);
    $lon = $Lp
         + 6.288774 * sin($Mpr)
         + 1.274027 * sin(2 * $Dr - $Mpr)
         + 0.658314 * sin(2 * $Dr)
         + 0.213618 * sin(2 * $Mpr)
         - 0.185116 * sin($Mr)
         - 0.114332 * sin(2 * $Fr)
         + 0.058793 * sin(2 * $Dr - 2 * $Mpr)
         + 0.057066 * sin(2 * $Dr - $Mr - $Mpr)
         + 0.053322 * sin(2 * $Dr + $Mpr)
         + 0.045758 * sin(2 * $Dr - $Mr);
    $lat = 5.128122 * sin($Fr)
         + 0.280602 * sin($Mpr + $Fr)
         + 0.277693 * sin($Mpr - $Fr)
         + 0.173237 * sin(2 * $Dr - $Fr)
         + 0.055413 * sin(2 * $Dr - $Mpr + $Fr)
         + 0.046271 * sin(2 * $Dr - $Mpr - $Fr);
    $distKm = 385000.56
            - 20905.355 * cos($Mpr)
            - 3699.111 * cos(2 * $Dr - $Mpr)
            - 2955.968 * cos(2 * $Dr)
            - 569.925 * cos(2 * $Mpr)
            + 246.158 * cos(2 * $Dr - 2 * $Mpr)
            - 204.586 * cos(2 * $Dr - $Mr)
            - 170.733 * cos(2 * $Dr + $Mpr);

    // Phase angle & illumination (Meeus Ch. 48)
    $iDeg = 180.0 - $D - 6.289 * sin($Mpr) + 2.100 * sin($Mr) - 1.274 * sin(2 * $Dr - $Mpr)
          - 0.658 * sin(2 * $Dr) - 0.214 * sin(2 * $Mpr) - 0.110 * sin($Dr);
    $illum = (1.0 + cos(deg2rad($iDeg))) / 2.0;

    // Ecliptic to Equatorial
    $eps = deg2rad(23.439291 - 0.0130042 * $T);
    $lam = deg2rad(self::norm_deg($lon));
    $bet = deg2rad($lat);
    $ra  = atan2(sin($lam) * cos($eps) - tan($bet) * sin($eps), cos($lam));
    $dec = asin(max(-1.0, min(1.0, sin($bet) * cos($eps) + cos($bet) * sin($eps) * sin($lam))));

    // Local sidereal time & topocentric altitude
    $gmst = self::norm_deg(280.46061837 + 360.98564736629 * ($jd - 2451545.0));
    $lst = deg2rad(self::norm_deg($gmst + self::lon()));
    $ha = $lst - $ra;
    $phi = deg2rad(self::lat());
    $sinAlt = sin($phi) * sin($dec) + cos($phi) * cos($dec) * cos($ha);
    $altGeo = rad2deg(asin(max(-1.0, min(1.0, $sinAlt))));
    $parallax = rad2deg(asin(6378.14 / $distKm));
    $altTopo = $altGeo - $parallax * cos(deg2rad($altGeo));

    return [
        'alt' => $altTopo,
        'dist_km' => $distKm,
        'illum' => max(0.0, min(1.0, $illum)),
        'elong_deg' => $D,
    ];
}

public static function moon_events_day(string $ymd): array {
    $t0 = strtotime($ymd . ' 00:00:00');
    $step = 300; // 5-minute steps
    $h0 = -0.5667; // apparent horizon (refraction + semidiameter)
    $rise = null; $set = null; $transit = null; $maxAlt = -99.0;
    $prevAlt = self::moon_position((float)$t0)['alt'];
    for ($s = $step; $s <= 86400; $s += $step) {
        $ts = $t0 + $s;
        $curAlt = self::moon_position((float)$ts)['alt'];
        if ($curAlt > $maxAlt) {
            $maxAlt = $curAlt;
            $transit = $ts;
        }
        if ($rise === null && $prevAlt < $h0 && $curAlt >= $h0) {
            $f = ($h0 - $prevAlt) / max(1e-6, $curAlt - $prevAlt);
            $rise = (int)round($ts - $step + $f * $step);
        }
        if ($set === null && $prevAlt >= $h0 && $curAlt < $h0) {
            $f = ($prevAlt - $h0) / max(1e-6, $prevAlt - $curAlt);
            $set = (int)round($ts - $step + $f * $step);
        }
        $prevAlt = $curAlt;
    }
    return ['rise_ts' => $rise, 'set_ts' => $set, 'transit_ts' => $transit, 'max_alt' => round($maxAlt, 1)];
}

// Meeus Ch. 27 Equinoxes & Solstices (UTC timestamps for year Y)
public static function equinox_solstice_ts(int $year): array {
    $y = ($year - 2000.0) / 1000.0;
    $y2 = $y * $y; $y3 = $y2 * $y; $y4 = $y3 * $y;
    $jdes = [
        'vernal' => 2451623.80984 + 365242.37404 * $y + 0.05169 * $y2 - 0.00411 * $y3 - 0.00057 * $y4,
        'summer' => 2451716.56767 + 365241.62603 * $y + 0.00325 * $y2 + 0.00888 * $y3 - 0.00030 * $y4,
        'autumn' => 2451810.21715 + 365242.01767 * $y - 0.11575 * $y2 + 0.00337 * $y3 + 0.00078 * $y4,
        'winter' => 2451900.05952 + 365242.74049 * $y - 0.06223 * $y2 - 0.00823 * $y3 + 0.00032 * $y4,
    ];
    $out = [];
    foreach ($jdes as $k => $jde) {
        $out[$k] = self::jd_to_unix($jde - 69.0 / 86400.0);
    }
    return $out;
}

// Render crisp inline SVG Moon phase disc (phaseFrac 0=New, 0.25=FirstQ, 0.5=Full, 0.75=LastQ)
public static function render_moon_svg(float $phaseFrac, int $size = 76, string $label = 'Moon phase'): string {
    $f = fmod($phaseFrac, 1.0);
    if ($f < 0) $f += 1.0;
    $r = 36.0; $cx = 40.0; $cy = 40.0;
    $lit = '#f7e6a1'; $dark = '#1e293b'; $rim = '#64748b';
    // Illuminated half-ellipse terminator radius
    $rx = abs(cos($f * 2.0 * M_PI)) * $r;
    $waxing = ($f < 0.5);
    $gibbous = ($f > 0.25 && $f < 0.75);
    if ($f < 0.015 || $f > 0.985) {
        $path = '';
    } elseif (abs($f - 0.5) < 0.015) {
        $path = sprintf('<circle cx="%.1f" cy="%.1f" r="%.1f" fill="%s"/>', $cx, $cy, $r, $lit);
    } else {
        // Outer limb: right side for waxing (sweep=1), left side for waning (sweep=0)
        $outerSweep = $waxing ? 1 : 0;
        // Terminator arc from bottom (40, 76) back to top (40, 4)
        $termSweep = $waxing ? ($gibbous ? 1 : 0) : ($gibbous ? 0 : 1);
        $d = sprintf(
            'M %.1f %.1f A %.1f %.1f 0 0 %d %.1f %.1f A %.2f %.1f 0 0 %d %.1f %.1f Z',
            $cx, $cy - $r, $r, $r, $outerSweep, $cx, $cy + $r,
            max(0.2, $rx), $r, $termSweep, $cx, $cy - $r
        );
        $path = '<path d="' . $d . '" fill="' . $lit . '"/>';
    }
    return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 80 80" role="img" aria-label="' . self::h($label) . '" style="display:block;margin:0 auto">'
         . '<circle cx="40" cy="40" r="36" fill="' . $dark . '" stroke="' . $rim . '" stroke-width="1.5"/>'
         . $path
         . '<circle cx="40" cy="40" r="36" fill="none" stroke="' . $rim . '" stroke-width="1.2" opacity="0.5"/>'
         . '</svg>';
}

public static function moon_phase_name(float $ageDays): string {
    if ($ageDays < 1.0 || $ageDays >= 28.53) return 'New Moon';
    if ($ageDays < 6.38) return 'Waxing Crescent';
    if ($ageDays < 8.38) return 'First Quarter';
    if ($ageDays < 13.77) return 'Waxing Gibbous';
    if ($ageDays < 15.77) return 'Full Moon';
    if ($ageDays < 21.15) return 'Waning Gibbous';
    if ($ageDays < 23.15) return 'Last Quarter';
    return 'Waning Crescent';
}

public static function days_to_md(string $md, string $todayYmd): array {
    $y = (int)substr($todayYmd, 0, 4);
    $t0 = strtotime($todayYmd);
    $cand = [strtotime(($y - 1) . '-' . $md), strtotime($y . '-' . $md), strtotime(($y + 1) . '-' . $md)];
    foreach ($cand as $c) {
        $diff = (int)round(($c - $t0) / 86400);
        if (abs($diff) <= 10) return ['diff' => $diff, 'label' => date('j M', $c)];
    }
    foreach ($cand as $c) {
        $diff = (int)round(($c - $t0) / 86400);
        if ($diff >= 0) return ['diff' => $diff, 'label' => date('j M', $c)];
    }
    return ['diff' => 0, 'label' => $md];
}
public static function fmt_days_rel(int $d): string {
    if ($d === 0) return 'Today!';
    if ($d === 1) return 'Tomorrow';
    if ($d === -1) return 'Yesterday';
    return $d > 0 ? ('in ' . $d . 'd') : (abs($d) . 'd ago');
}
	/** Compute everything once per request. */
	public static function load(): void {
		if (self::$d) { return; }
		$nowTs = time();
		$todayYmd = date('Y-m-d', $nowTs);
		$nowY = (int)date('Y', $nowTs);
		$nowM = (int)date('n', $nowTs);
		$nowD = (int)date('j', $nowTs);
		$todayDoy = (int)date('z', $nowTs) + 1;
		$nowMinOfDay = (int)date('G', $nowTs) * 60 + (int)date('i', $nowTs);

		$moonNow = self::moon_position((float)$nowTs);
		$moonDay = self::moon_events_day($todayYmd);
		$kApprox = floor(($nowTs / 86400.0 + 2440587.5 - 2451550.09766) / 29.530588861);
		$prevNewTs = self::meeus_moon_phase_ts($kApprox);
		while ($prevNewTs > $nowTs) { $kApprox -= 1.0; $prevNewTs = self::meeus_moon_phase_ts($kApprox); }
		while (self::meeus_moon_phase_ts($kApprox + 1.0) <= $nowTs) { $kApprox += 1.0; $prevNewTs = self::meeus_moon_phase_ts($kApprox); }
		$nextNewTs = self::meeus_moon_phase_ts($kApprox + 1.0);
		$synodicLen = max(1.0, (float)($nextNewTs - $prevNewTs));
		$moonAgeSec = max(0, $nowTs - $prevNewTs);
		$moonAgeDays = $moonAgeSec / 86400.0;
		$moonAgeD = intdiv($moonAgeSec, 86400);
		$moonAgeH = intdiv($moonAgeSec % 86400, 3600);
		$moonPhaseFrac = $moonAgeSec / $synodicLen;
		$moonPhaseName = self::moon_phase_name($moonAgeDays);
		$moonIllumPct = (int)round($moonNow['illum'] * 100);

		// 4 lunar phase cards (matching wx6.php order: First Quarter, Full Moon, Last Quarter, New Moon)
		$cyclePhases = [
		    ['name' => 'First Quarter Moon', 'frac' => 0.25, 'ts' => self::meeus_moon_phase_ts($kApprox + 0.25)],
		    ['name' => 'Full Moon',          'frac' => 0.50, 'ts' => self::meeus_moon_phase_ts($kApprox + 0.50)],
		    ['name' => 'Last Quarter Moon',  'frac' => 0.75, 'ts' => self::meeus_moon_phase_ts($kApprox + 0.75)],
		    ['name' => 'New Moon',           'frac' => 0.00, 'ts' => $nextNewTs],
		];

		// Upcoming Solar & Lunar Eclipses (NASA / HMNAO UTC times 2026–2029)
		$solarEclipses = [
		    ['ts' => gmmktime(12, 13, 0, 2, 17, 2026), 'label' => 'Annular eclipse'],
		    ['ts' => gmmktime(17, 47, 0, 8, 12, 2026), 'label' => 'Total eclipse (partial in UK)'],
		    ['ts' => gmmktime(16,  1, 0, 2,  6, 2027), 'label' => 'Annular eclipse'],
		    ['ts' => gmmktime(10,  8, 0, 8,  2, 2027), 'label' => 'Total eclipse (partial in UK)'],
		    ['ts' => gmmktime(15,  8, 0, 1, 26, 2028), 'label' => 'Annular eclipse'],
		    ['ts' => gmmktime( 2, 56, 0, 7, 22, 2028), 'label' => 'Total eclipse'],
		];
		$lunarEclipses = [
		    ['ts' => gmmktime(11, 34, 0, 3,  3, 2026), 'label' => 'Total eclipse'],
		    ['ts' => gmmktime( 4, 14, 0, 8, 28, 2026), 'label' => 'Partial eclipse'],
		    ['ts' => gmmktime(23, 14, 0, 2, 20, 2027), 'label' => 'Penumbral eclipse'],
		    ['ts' => gmmktime( 7, 14, 0, 8, 17, 2027), 'label' => 'Penumbral eclipse'],
		    ['ts' => gmmktime( 4, 13, 0, 1, 12, 2028), 'label' => 'Partial eclipse'],
		    ['ts' => gmmktime(18, 20, 0, 7,  6, 2028), 'label' => 'Partial eclipse'],
		];
		$nextSolarEclipse = null;
		foreach ($solarEclipses as $e) { if ($e['ts'] > $nowTs) { $nextSolarEclipse = $e; break; } }
		$nextLunarEclipse = null;
		foreach ($lunarEclipses as $e) { if ($e['ts'] > $nowTs) { $nextLunarEclipse = $e; break; } }

		$eqSol = self::equinox_solstice_ts($nowY);

		// Read live/latest skycam sunshine JSON
		$sunLatest = null;
		$sunLatestFile = self::sunlogDir() . 'latest.json';
		$sunLatestMtime = is_readable($sunLatestFile) ? (int)filemtime($sunLatestFile) : 0;
		if ($sunLatestMtime > 0) {
		    $tmp = json_decode((string)file_get_contents($sunLatestFile), true);
		    if (is_array($tmp)) $sunLatest = $tmp;
		}

		// Cache the yearly aggregates and recent sunlog ribbons in the v5 cache dir (rebuildable).
		$cacheStamp = $sunLatestMtime;
		foreach (glob(self::sunlogDir() . '20*.csv') ?: [] as $sf) { $cacheStamp = max($cacheStamp, (int)@filemtime($sf)); }
		for ($y = self::FIRST_YEAR; $y <= $nowY; $y++) { $fm = ROOT . 'datm' . $y . '.csv'; if (is_file($fm)) { $cacheStamp = max($cacheStamp, (int)@filemtime($fm)); } }
		$cacheFile = CACHE_ROOT . 'sun-pages-' . $todayYmd . '-' . $cacheStamp . '.json';
		$data = null;
		if (is_readable($cacheFile)) {
		    $dec = json_decode((string)file_get_contents($cacheFile), true);
		    if (is_array($dec) && ($dec['v'] ?? 0) === 1) $data = $dec;
		}
		if ($data === null) {
		    $curveYear = self::is_leap_y($nowY) ? $nowY - 1 : $nowY;
		    $astroYear = [];
		    $shortestDay = $longestDay = $earliestSunset = $latestSunrise = $earliestSunrise = $latestSunset = null;
		    $monthPossH = array_fill(1, 12, 0.0);
		    for ($d = 0; $d < 365; $d++) {
		        $ymd = date('Y-m-d', strtotime($curveYear . '-01-01 +' . $d . ' days'));
		        $m = (int)substr($ymd, 5, 2);
		        $info = self::sun_info_day($ymd);
		        $monthPossH[$m] += $info['len_h'];
		        $astroYear[] = [
		            'd' => $d + 1, 'md' => substr($ymd, 5), 'len_h' => round($info['len_h'], 3),
		            'sr_m' => $info['sr_min'] !== null ? round($info['sr_min'], 1) : null,
		            'ss_m' => $info['ss_min'] !== null ? round($info['ss_min'], 1) : null,
		            'alt' => $info['max_alt'],
		        ];
		        if ($shortestDay === null || $info['len_s'] < $shortestDay['len_s']) $shortestDay = $info;
		        if ($longestDay === null || $info['len_s'] > $longestDay['len_s']) $longestDay = $info;
		        if ($m === 12 || $m === 1) {
		            if ($info['ss_min'] !== null && ($earliestSunset === null || $info['ss_min'] < $earliestSunset['ss_min'])) $earliestSunset = $info;
		            if ($info['sr_min'] !== null && ($latestSunrise === null || $info['sr_min'] > $latestSunrise['sr_min'])) $latestSunrise = $info;
		        }
		        if ($m === 6) {
		            if ($info['sr_min'] !== null && ($earliestSunrise === null || $info['sr_min'] < $earliestSunrise['sr_min'])) $earliestSunrise = $info;
		            if ($info['ss_min'] !== null && ($latestSunset === null || $info['ss_min'] > $latestSunset['ss_min'])) $latestSunset = $info;
		        }
		    }
		    // Parse historical daily sunshine from datmYYYY.csv (col 0 = sun hours, skipping header row)
		    $doyVals = array_fill(1, 365, []);
		    $thisYearDaily = array_fill(1, 365, null);
		    $monthly = [];
		    $annual = [];
		    $ytdByYear = [];
		    $bestDay = $bestMonth = $worstMonth = null;
		    $longestSunless = ['len' => 0, 'start' => null, 'end' => null];
		    $longestSunny   = ['len' => 0, 'start' => null, 'end' => null];
		    $curSunlessLen = 0; $curSunlessStart = null;
		    $curSunnyLen = 0; $curSunnyStart = null;
		    $lastDateSeen = null;
		    $endStreak = ['type' => null, 'len' => 0, 'start' => null, 'end' => null];
		    $ytdPossH = 0.0;
		    for ($d = 0; $d < $todayDoy; $d++) {
		        $ytdPossH += self::sun_info_day(date('Y-m-d', strtotime($nowY . '-01-01 +' . $d . ' days')))['len_h'];
		    }
		    $fullYearPossH = array_sum($monthPossH);

		    for ($y = self::FIRST_YEAR; $y <= $nowY; $y++) {
		        $fm = ROOT . 'datm' . $y . '.csv';
		        if (!is_readable($fm)) continue;
		        $fh = fopen($fm, 'r');
		        if (!$fh) continue;
		        fgetcsv($fh, null, ',', '"', '');
		        $mLens = [1=>31, 2=>(self::is_leap_y($y)?29:28), 3=>31, 4=>30, 5=>31, 6=>30, 7=>31, 8=>31, 9=>30, 10=>31, 11=>30, 12=>31];
		        $m = 1; $d = 1; $doy = 1;
		        $aSum = 0.0; $aN = 0; $aZero = 0; $aBright = 0;
		        $ytdSum = 0.0; $ytdN = 0;
		        for ($mm = 1; $mm <= 12; $mm++) $monthly[$y][$mm] = ['s' => 0.0, 'n' => 0, 'zero' => 0, 'bright' => 0, 'dim' => $mLens[$mm]];
		        while (($r = fgetcsv($fh, null, ',', '"', '')) !== false) {
		            if ($m > 12) break;
		            $ymd = sprintf('%04d-%02d-%02d', $y, $m, $d);
		            if ($y === $nowY && $ymd > $todayYmd) break;
		            $sun = self::s_rng(self::s_num($r[0] ?? ''), 0.0, 17.0);
		            $isTodayRow = ($ymd === $todayYmd);
		            if ($sun !== null && !($isTodayRow && $sun == 0.0 && $sunLatest && ($sunLatest['date'] ?? '') === $todayYmd && ($sunLatest['sun_h'] ?? 0) > 0)) {
		                $aSum += $sun; $aN++;
		                if ($sun <= 0.05) $aZero++;
		                if ($sun >= 6.0) $aBright++;
		                $monthly[$y][$m]['s'] += $sun; $monthly[$y][$m]['n']++;
		                if ($sun <= 0.05) $monthly[$y][$m]['zero']++;
		                if ($sun >= 6.0) $monthly[$y][$m]['bright']++;
		                if ($doy <= $todayDoy) { $ytdSum += $sun; $ytdN++; }
		                if (!($m === 2 && $d === 29)) {
		                    $cDoy = $doy - (self::is_leap_y($y) && $m > 2 ? 1 : 0);
		                    if ($cDoy >= 1 && $cDoy <= 365) {
		                        if ($y < $nowY) $doyVals[$cDoy][] = $sun;
		                        else $thisYearDaily[$cDoy] = $sun;
		                    }
		                }
		                if ($bestDay === null || $sun > $bestDay['val']) $bestDay = ['val' => round($sun, 1), 'date' => $ymd];
		                if (!$isTodayRow) {
		                    $lastDateSeen = $ymd;
		                    if ($sun <= 0.05) {
		                        if ($curSunlessLen === 0) $curSunlessStart = $ymd;
		                        $curSunlessLen++;
		                        if ($curSunlessLen > $longestSunless['len']) $longestSunless = ['len' => $curSunlessLen, 'start' => $curSunlessStart, 'end' => $ymd];
		                        $curSunnyLen = 0; $curSunnyStart = null;
		                    } else {
		                        $curSunlessLen = 0; $curSunlessStart = null;
		                        if ($sun >= 1.0) {
		                            if ($curSunnyLen === 0) $curSunnyStart = $ymd;
		                            $curSunnyLen++;
		                            if ($curSunnyLen > $longestSunny['len']) $longestSunny = ['len' => $curSunnyLen, 'start' => $curSunnyStart, 'end' => $ymd];
		                        } else { $curSunnyLen = 0; $curSunnyStart = null; }
		                    }
		                }
		            } elseif (!$isTodayRow) {
		                $curSunlessLen = 0; $curSunlessStart = null; $curSunnyLen = 0; $curSunnyStart = null;
		            }
		            $d++; $doy++;
		            if ($d > $mLens[$m]) { $d = 1; $m++; }
		        }
		        fclose($fh);
		        $diy = self::is_leap_y($y) ? 366 : 365;
		        $isFull = ($y < $nowY && $aN >= $diy - 5);
		        $annual[$y] = [
		            'y' => $y, 'sum' => round($aSum, 1), 'n' => $aN, 'diy' => $diy, 'full' => $isFull,
		            'zero' => $aZero, 'bright' => $aBright,
		            'pct' => $isFull ? round(100.0 * $aSum / $fullYearPossH, 1) : ($ytdPossH > 0 && $y === $nowY ? round(100.0 * $aSum / $ytdPossH, 1) : null),
		        ];
		        if ($ytdN >= max(1, $todayDoy - 5)) $ytdByYear[$y] = round($ytdSum, 1);
		        for ($mm = 1; $mm <= 12; $mm++) {
		            $mi = $monthly[$y][$mm];
		            if (!($y === $nowY && $mm >= $nowM) && ($mi['n'] >= $mi['dim'] - 2)) {
		                $val = round($mi['s'], 1); $ym = sprintf('%04d-%02d', $y, $mm);
		                if ($bestMonth === null || $val > $bestMonth['val']) $bestMonth = ['val' => $val, 'ym' => $ym];
		                if ($worstMonth === null || $val < $worstMonth['val']) $worstMonth = ['val' => $val, 'ym' => $ym];
		            }
		        }
		    }
		    if ($curSunlessLen > 0) $endStreak = ['type' => 'sunless', 'len' => $curSunlessLen, 'start' => $curSunlessStart, 'end' => $lastDateSeen];
		    elseif ($curSunnyLen > 0) $endStreak = ['type' => 'sunny', 'len' => $curSunnyLen, 'start' => $curSunnyStart, 'end' => $lastDateSeen];

		    $sunCurve = [];
		    for ($c = 1; $c <= 365; $c++) {
		        $pool = [];
		        for ($off = -7; $off <= 7; $off++) {
		            $idx = (($c - 1 + $off + 365) % 365) + 1;
		            foreach ($doyVals[$idx] as $v) $pool[] = $v;
		        }
		        sort($pool);
		        $mean = count($pool) ? array_sum($pool) / count($pool) : 0.0;
		        $p10 = self::pctile($pool, 0.10) ?? 0.0;
		        $p90 = self::pctile($pool, 0.90) ?? 0.0;
		        $tyRoll = null;
		        if ($c <= min(365, $todayDoy)) {
		            $tPool = [];
		            for ($k = max(1, $c - 14); $k <= $c; $k++) { if ($thisYearDaily[$k] !== null) $tPool[] = $thisYearDaily[$k]; }
		            if (count($tPool) >= 5) $tyRoll = round(array_sum($tPool) / count($tPool), 2);
		        }
		        $sunCurve[] = ['d' => $c, 'mean' => round($mean, 2), 'p10' => round($p10, 2), 'p90' => round($p90, 2), 'ty' => $tyRoll];
		    }

		    $monthSummary = [];
		    $mNames = [1=>'Jan',2=>'Feb',3=>'Mar',4=>'Apr',5=>'May',6=>'Jun',7=>'Jul',8=>'Aug',9=>'Sep',10=>'Oct',11=>'Nov',12=>'Dec'];
		    for ($mm = 1; $mm <= 12; $mm++) {
		        $vals = []; $hi = $lo = null;
		        foreach ($monthly as $y => $ms) {
		            if ($y === $nowY && $mm >= $nowM) continue;
		            $mi = $ms[$mm];
		            if ($mi['n'] < $mi['dim'] - 2) continue;
		            $v = round($mi['s'], 1); $vals[] = $v;
		            if ($hi === null || $v > $hi['v']) $hi = ['v' => $v, 'y' => $y];
		            if ($lo === null || $v < $lo['v']) $lo = ['v' => $v, 'y' => $y];
		        }
		        $avg = count($vals) ? array_sum($vals) / count($vals) : 0.0;
		        $poss = $monthPossH[$mm];
		        $tyM = $monthly[$nowY][$mm] ?? ['s' => 0.0, 'n' => 0, 'dim' => 30];
		        $monthSummary[] = [
		            'm' => $mm, 'name' => $mNames[$mm], 'poss_h' => round($poss, 1), 'avg_h' => round($avg, 1),
		            'pct' => $poss > 0 ? round(100.0 * $avg / $poss, 1) : 0.0,
		            'hi' => $hi, 'lo' => $lo,
		            'ty_h' => $tyM['n'] > 0 ? round($tyM['s'], 1) : null, 'ty_n' => $tyM['n'], 'ty_partial' => ($mm === $nowM),
		        ];
		    }

		    // Last 14 days minute-by-minute skycam sunlog ribbons (HHMM col 0, 0/1 col 1, flags col 5)
		    $sunlogFiles = glob(self::sunlogDir() . '20*.csv') ?: [];
		    rsort($sunlogFiles);
		    $recentLogs = [];
		    foreach (array_slice($sunlogFiles, 0, 14) as $sf) {
		        $base = basename($sf, '.csv');
		        if (!preg_match('/^(\d{4})(\d{2})(\d{2})$/', $base, $m)) continue;
		        $ymd = "$m[1]-$m[2]-$m[3]";
		        $fh = fopen($sf, 'r');
		        if (!$fh) continue;
		        fgetcsv($fh, null, ',', '"', '');
		        $runs = []; $sunMin = 0; $totMin = 0; $firstMin = null; $lastMin = null;
		        while (($row = fgetcsv($fh, null, ',', '"', '')) !== false) {
		            $hhmm = trim((string)($row[0] ?? ''));
		            if (strlen($hhmm) !== 4 || !ctype_digit($hhmm)) continue;
		            $min = (int)substr($hhmm, 0, 2) * 60 + (int)substr($hhmm, 2, 2);
		            $val = (int)($row[1] ?? 0);
		            $flags = trim((string)($row[5] ?? ''));
		            $state = ($val === 1) ? 1 : (str_contains($flags, 'lowsun') ? 2 : 0);
		            if ($firstMin === null) $firstMin = $min;
		            $lastMin = $min; $totMin++;
		            if ($state === 1) $sunMin++;
		            $nRuns = count($runs);
		            if ($nRuns > 0 && $runs[$nRuns - 1][2] === $state && $runs[$nRuns - 1][1] + 1 === $min) $runs[$nRuns - 1][1] = $min;
		            else $runs[] = [$min, $min, $state];
		        }
		        fclose($fh);
		        if ($totMin === 0) continue;
		        $recentLogs[] = [
		            'date' => $ymd, 'label' => date('D j M', strtotime($ymd)),
		            'sun_h' => round($sunMin / 60.0, 2), 'tot_min' => $totMin,
		            'pct' => round(100.0 * $sunMin / $totMin, 0),
		            'first' => $firstMin, 'last' => $lastMin, 'runs' => $runs,
		        ];
		    }

		    $bestYear = $worstYear = null; $fullYearSums = [];
		    foreach ($annual as $y => $a) {
		        if (!$a['full']) continue;
		        $fullYearSums[] = $a['sum'];
		        if ($bestYear === null || $a['sum'] > $bestYear['sum']) $bestYear = $a;
		        if ($worstYear === null || $a['sum'] < $worstYear['sum']) $worstYear = $a;
		    }
		    $avgAnnualH = count($fullYearSums) ? round(array_sum($fullYearSums) / count($fullYearSums), 0) : 0;
		    $ytdRank = null; $ytdTotal = count($ytdByYear); $ytdAvg = null;
		    if (isset($ytdByYear[$nowY])) {
		        $sortedYtd = $ytdByYear; arsort($sortedYtd);
		        $pos = 1;
		        foreach ($sortedYtd as $yy => $vv) { if ($yy === $nowY) { $ytdRank = $pos; break; } $pos++; }
		        $prevYtd = array_filter($ytdByYear, fn($k) => $k < $nowY, ARRAY_FILTER_USE_KEY);
		        if (count($prevYtd)) $ytdAvg = round(array_sum($prevYtd) / count($prevYtd), 0);
		    }
		    $data = [
		        'v' => 1, 'built' => $todayYmd, 'astroYear' => $astroYear,
		        'shortestDay' => ['date' => $shortestDay['date'], 'md' => substr($shortestDay['date'], 5), 'len_s' => $shortestDay['len_s'], 'sr' => self::fmt_clock($shortestDay['sr_ts']), 'ss' => self::fmt_clock($shortestDay['ss_ts']), 'alt' => $shortestDay['max_alt']],
		        'longestDay' => ['date' => $longestDay['date'], 'md' => substr($longestDay['date'], 5), 'len_s' => $longestDay['len_s'], 'sr' => self::fmt_clock($longestDay['sr_ts']), 'ss' => self::fmt_clock($longestDay['ss_ts']), 'alt' => $longestDay['max_alt']],
		        'earliestSunset' => ['md' => substr($earliestSunset['date'], 5), 'time' => self::fmt_clock($earliestSunset['ss_ts'])],
		        'latestSunrise' => ['md' => substr($latestSunrise['date'], 5), 'time' => self::fmt_clock($latestSunrise['sr_ts'])],
		        'earliestSunrise' => ['md' => substr($earliestSunrise['date'], 5), 'time' => self::fmt_clock($earliestSunrise['sr_ts'])],
		        'latestSunset' => ['md' => substr($latestSunset['date'], 5), 'time' => self::fmt_clock($latestSunset['ss_ts'])],
		        'sunCurve' => $sunCurve, 'monthSummary' => $monthSummary, 'annual' => array_values($annual),
		        'avgAnnualH' => $avgAnnualH, 'fullYearPossH' => round(array_sum($monthPossH), 0),
		        'ytdRank' => $ytdRank, 'ytdTotal' => $ytdTotal, 'ytdAvg' => $ytdAvg, 'ytdVal' => $ytdByYear[$nowY] ?? null,
		        'records' => [
		            'bestDay' => $bestDay, 'bestMonth' => $bestMonth, 'worstMonth' => $worstMonth,
		            'bestYear' => $bestYear, 'worstYear' => $worstYear,
		            'longestSunless' => $longestSunless, 'longestSunny' => $longestSunny, 'endStreak' => $endStreak,
		        ],
		        'recentLogs' => $recentLogs,
		    ];
		    if (is_dir(CACHE_ROOT) && is_writable(CACHE_ROOT)) {
		        nw3_atomic_write($cacheFile, json_encode($data));
		        // Drop earlier builds for this and previous days.
		        foreach (glob(CACHE_ROOT . 'sun-pages-*.json') ?: [] as $old) { if ($old !== $cacheFile && @filemtime($old) < time() - 2 * 86400) { @unlink($old); } }
		    }
		}

		$todaySun = self::sun_info_day($todayYmd);
		$yestSun  = self::sun_info_day(date('Y-m-d', strtotime($todayYmd . ' -1 day')));
		$dayDeltaS = $todaySun['len_s'] - $yestSun['len_s'];
		$vsShortestS = $todaySun['len_s'] - $data['shortestDay']['len_s'];
		$vsLongestS  = $todaySun['len_s'] - $data['longestDay']['len_s'];

		$msWinter  = self::days_to_md($data['shortestDay']['md'], $todayYmd);
		$msSummer  = self::days_to_md($data['longestDay']['md'], $todayYmd);
		$msEarlySS = self::days_to_md($data['earliestSunset']['md'], $todayYmd);
		$msLateSR  = self::days_to_md($data['latestSunrise']['md'], $todayYmd);

		$isDaytime = ($todaySun['sr_ts'] !== null && $todaySun['ss_ts'] !== null && $nowTs >= $todaySun['sr_ts'] && $nowTs <= $todaySun['ss_ts']);
		$dayProgress = ($isDaytime && $todaySun['len_s'] > 0) ? (($nowTs - $todaySun['sr_ts']) / $todaySun['len_s']) : null;
		$nFullYears = count(array_filter($data['annual'], fn($a) => $a['full']));
		self::$d = compact('nowTs', 'todayYmd', 'nowY', 'nowM', 'nowD', 'todayDoy', 'nowMinOfDay', 'moonNow', 'moonDay', 'moonAgeD', 'moonAgeH', 'moonPhaseFrac', 'moonPhaseName', 'moonIllumPct', 'cyclePhases', 'nextSolarEclipse', 'nextLunarEclipse', 'eqSol', 'sunLatest', 'data', 'todaySun', 'yestSun', 'dayDeltaS', 'vsShortestS', 'vsLongestS', 'msWinter', 'msSummer', 'msEarlySS', 'msLateSR', 'isDaytime', 'dayProgress', 'nFullYears');
	}

	public static function dayUrl(string $ymd): string {
		return '/wxhistday.php?year=' . (int)substr($ymd, 0, 4) . '&month=' . (int)substr($ymd, 5, 2) . '&day=' . (int)substr($ymd, 8, 2);
	}
	public static function monthUrl(string $ym): string {
		return '/wxhistmonth.php?year=' . (int)substr($ym, 0, 4) . '&month=' . (int)substr($ym, 5, 2);
	}
	public static function yearUrl($y): string {
		return '/wxhistyear.php?year=' . (int)$y;
	}

	public static function css(): void {
?>
<style>
/* Sun & Moon / Sunshine Detail sections */
.sm-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin:10px 0 14px}
.sm-card{background:#f9fcf9;border:1px solid #d5e6d3;border-radius:6px;padding:12px 14px}
.sm-card-head{display:flex;align-items:center;gap:12px;margin-bottom:8px}
.sm-card-head h3{margin:0;color:#0B6121;font-size:16px}
.sm-card-head .sm-sub{font-size:12px;color:#556;margin-top:2px}
.sm-kv{display:grid;grid-template-columns:1fr auto;gap:4px 10px;font:13px/1.45 system-ui,sans-serif;border-top:1px solid #e3efe2;padding-top:8px}
.sm-kv span{color:#556}
.sm-kv b{color:#1a2b1d;font-variant-numeric:tabular-nums;text-align:right}

.sm-phases{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin:0 0 16px}
.sm-phase{background:#fff;border:1px solid #d5e6d3;border-radius:6px;padding:10px 8px;text-align:center;font:12.5px/1.35 system-ui,sans-serif}
.sm-phase b{display:block;color:#0B6121;margin-bottom:6px;font-size:12.5px}
.sm-phase .dt{margin-top:6px;color:#334;font-variant-numeric:tabular-nums}
.sm-phase.is-past{opacity:.78;background:#f8faf8}

.sm-box{background:#fff;border:1px solid #d5e6d3;border-radius:6px;padding:14px 16px;margin:14px 0}
.sm-box-head{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:baseline;gap:8px;margin-bottom:8px}
.sm-box-head h2{margin:0;font-size:16px;color:#0B6121;border:none;padding:0}
.sm-muted{font:12.5px/1.4 system-ui,sans-serif;color:#556}
.sm-svg-wrap{width:100%;overflow:hidden}
.sm-svg-wrap svg{display:block;width:100%;height:auto}

.sm-milestones{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin-top:10px}
.sm-ms{background:#f7fbf7;border:1px solid #dce9db;border-radius:5px;padding:8px 10px;font:12px/1.35 system-ui,sans-serif}
.sm-ms b{display:block;color:#0B6121;font-size:12.5px}
.sm-ms .when{display:inline-block;margin:2px 0;font-weight:600;color:#b45309}
.sm-ms .det{color:#556}

.sm-seg{display:inline-flex;border:1px solid #b7d7b4;border-radius:5px;overflow:hidden}
.sm-seg button{background:#fff;border:0;padding:5px 11px;font:12.5px/1.2 system-ui,sans-serif;color:#2e4a35;cursor:pointer}
.sm-seg button+button{border-left:1px solid #b7d7b4}
.sm-seg button.active{background:#0B6121;color:#fff;font-weight:600}

.sm-tip{margin-top:6px;padding:6px 10px;background:#f4f9f4;border:1px solid #dce9db;border-radius:4px;font:12.5px/1.4 system-ui,sans-serif;color:#223;min-height:18px}

/* 14-day skycam sunshine ribbons */
.sm-sky-bar{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:8px;background:#fffbeb;border:1px solid #fde68a;border-radius:5px;padding:8px 12px;margin-bottom:10px;font:13px/1.4 system-ui,sans-serif}
.sm-ribbon-axis{display:grid;grid-template-columns:86px 1fr 78px;gap:8px;font:11px/1.2 system-ui,sans-serif;color:#667;margin-bottom:4px;align-items:end}
.sm-ribbon-axis .ax-inner{display:flex;justify-content:space-between}
.sm-ribbon-list{display:grid;gap:4px}
.sm-ribbon-row{display:grid;grid-template-columns:86px 1fr 78px;gap:8px;align-items:center;font:12.5px/1.2 system-ui,sans-serif}
.sm-ribbon-row .r-date a{color:#0B6121;text-decoration:none;font-weight:600}
.sm-ribbon-row .r-date a:hover{text-decoration:underline}
.sm-ribbon-row .r-bar{background:#e2e8f0;border-radius:3px;overflow:hidden;height:16px}
.sm-ribbon-row .r-val{text-align:right;font-variant-numeric:tabular-nums;color:#334;font-size:12px}
.sm-legend{display:flex;flex-wrap:wrap;gap:12px;align-items:center;margin-top:8px;font:12px/1.3 system-ui,sans-serif;color:#556}
.sm-dot{display:inline-block;width:11px;height:11px;border-radius:2px;vertical-align:-1px;margin-right:4px}

/* Monthly / annual sunshine explorer */
.sm-rec-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin:10px 0 12px}
.sm-rec{background:#f7fbf7;border:1px solid #dce9db;border-radius:5px;padding:8px 10px;font:12px/1.35 system-ui,sans-serif}
.sm-rec .rl{color:#556;font-size:11.5px}
.sm-rec .rv{font-size:15px;font-weight:700;color:#0B6121;margin:2px 0;font-variant-numeric:tabular-nums}
.sm-rec .rd{color:#445}
.sm-rec .rd a{color:#0B6121}

.sm-tbl-wrap{overflow-x:auto;margin-top:8px}
table.sm-tbl{width:100%;border-collapse:collapse;font:12.5px/1.35 system-ui,sans-serif}
table.sm-tbl th{background:#e9f4e8;color:#0B6121;text-align:right;padding:6px 8px;border-bottom:2px solid #b7d7b4;white-space:nowrap}
table.sm-tbl th:first-child,table.sm-tbl td:first-child{text-align:left}
table.sm-tbl td{padding:5px 8px;border-bottom:1px solid #e6efe5;text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}
table.sm-tbl tr.cur-row td{background:#f0f9f0;font-weight:600}
table.sm-tbl a{color:#0B6121}
.sm-mbar-bg{display:inline-block;width:44px;height:8px;background:#e6efe5;border-radius:4px;overflow:hidden;vertical-align:middle;margin-right:5px}
.sm-mbar-fg{display:block;height:100%;background:#f59e0b;border-radius:4px}

/* Earth View + Detail tables */
.sm-earth{text-align:center;margin:10px 0 14px}
.sm-earth img{max-width:100%;height:auto;border-radius:5px;border:1px solid #cdddc9}
.sm-detail-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-top:10px}
.sm-detail-grid h2{margin:0 0 8px;font-size:15.5px;color:#0B6121}
.sm-detail-grid .kv-table{width:100%;margin:0}

@media (max-width: 720px){
  .sm-grid,.sm-detail-grid{grid-template-columns:1fr}
  .sm-phases,.sm-milestones{grid-template-columns:repeat(2,1fr)}
  .sm-rec-grid{grid-template-columns:repeat(2,1fr)}
  .sm-box{padding:11px 10px}
  .sm-ribbon-axis,.sm-ribbon-row{grid-template-columns:72px 1fr 66px;gap:5px}
}
</style>
<?php
	}

	/** wx6.php: Sun & Moon summary, phase cards, solar path, twilight, annual daylight curve, Earth View, detail tables. */
	public static function renderSunMoon(): void {
		self::load();
		$d = self::$d;
		self::css();
?>
<h1>Basic Astronomy Data for London</h1>

<div class="sm-grid">
  <div class="sm-card">
    <div class="sm-card-head">
      <svg width="64" height="64" viewBox="0 0 80 80" role="img" aria-label="Sun" style="flex-shrink:0">
        <defs>
          <radialGradient id="sunG" cx="50%" cy="50%" r="50%">
            <stop offset="0%" stop-color="#fef08a"/>
            <stop offset="65%" stop-color="#f59e0b"/>
            <stop offset="100%" stop-color="#d97706"/>
          </radialGradient>
        </defs>
        <g stroke="#f59e0b" stroke-width="3" stroke-linecap="round">
          <line x1="40" y1="6" x2="40" y2="15"/><line x1="40" y1="65" x2="40" y2="74"/>
          <line x1="6" y1="40" x2="15" y2="40"/><line x1="65" y1="40" x2="74" y2="40"/>
          <line x1="16" y1="16" x2="22" y2="22"/><line x1="58" y1="58" x2="64" y2="64"/>
          <line x1="64" y1="16" x2="58" y2="22"/><line x1="22" y1="58" x2="16" y2="64"/>
        </g>
        <circle cx="40" cy="40" r="21" fill="url(#sunG)"/>
      </svg>
      <div>
        <h3>Sun</h3>
        <div class="sm-sub"><?php echo  $d['isDaytime'] ? 'Above horizon now' : 'Below horizon (' . SunPages::h(date('H:i T', $d['nowTs'])) . ')' ?> &middot; Peak <?php echo  SunPages::h(number_format($d['todaySun']['max_alt'], 1)) ?>&deg;</div>
      </div>
    </div>
    <div class="sm-kv">
      <span>Sunrise</span><b><?php echo  SunPages::h(SunPages::fmt_clock($d['todaySun']['sr_ts'])) ?></b>
      <span>Sunset</span><b><?php echo  SunPages::h(SunPages::fmt_clock($d['todaySun']['ss_ts'])) ?></b>
      <span>Daylight</span><b><?php echo  SunPages::h(SunPages::fmt_hm($d['todaySun']['len_s'])) ?> (<?php echo  SunPages::h(SunPages::fmt_delta_ms($d['dayDeltaS'])) ?> vs yest.)</b>
      <span>Civil twilight</span><b><?php echo  SunPages::h(SunPages::fmt_clock($d['todaySun']['ctb_ts'])) ?> &ndash; <?php echo  SunPages::h(SunPages::fmt_clock($d['todaySun']['cte_ts'])) ?></b>
    </div>
  </div>

  <div class="sm-card">
    <div class="sm-card-head">
      <div style="flex-shrink:0"><?php echo  SunPages::render_moon_svg($d['moonPhaseFrac'], 64, $d['moonPhaseName']) ?></div>
      <div>
        <h3>Moon</h3>
        <div class="sm-sub"><?php echo  SunPages::h($d['moonPhaseName']) ?> &middot; <?php echo  SunPages::h((string)$d['moonIllumPct']) ?>% illuminated</div>
      </div>
    </div>
    <div class="sm-kv">
      <span>Moonrise</span><b><?php echo  SunPages::h(SunPages::fmt_clock($d['moonDay']['rise_ts'])) ?></b>
      <span>Moonset</span><b><?php echo  SunPages::h(SunPages::fmt_clock($d['moonDay']['set_ts'])) ?></b>
      <span>Moon Transit</span><b><?php echo  SunPages::h(SunPages::fmt_clock($d['moonDay']['transit_ts'])) ?> (max <?php echo  SunPages::h(number_format($d['moonDay']['max_alt'], 0)) ?>&deg;)</b>
      <span>Moon Age</span><b><?php echo  SunPages::h($d['moonAgeD'] . 'd ' . $d['moonAgeH'] . 'h') ?></b>
    </div>
  </div>
</div>

<div class="sm-phases">
<?php foreach ($d['cyclePhases'] as $ph): $isPast = ($ph['ts'] < $d['nowTs']); ?>
  <div class="sm-phase <?php echo  $isPast ? 'is-past' : '' ?>">
    <b><?php echo  SunPages::h($ph['name']) ?></b>
    <?php echo  SunPages::render_moon_svg($ph['frac'], 54, $ph['name']) ?>
    <div class="dt"><?php echo  SunPages::h(gmdate('H:i', $ph['ts']) . ' UTC ' . gmdate('j M Y', $ph['ts'])) ?></div>
  </div>
<?php endforeach; ?>
</div>

<section class="sm-box">
  <div class="sm-box-head">
    <h2>Today&rsquo;s solar path &amp; 24-hour twilight <small class="sm-muted">(<?php echo  SunPages::h(date('l j F Y', $d['nowTs'])) ?>)</small></h2>
    <span class="sm-muted">Compared with summer &amp; winter solstices at Hampstead (<?php echo SunPages::h(number_format(SunPages::lat(), 2)) ?>&deg;N)</span>
  </div>
  <div class="sm-svg-wrap" id="solar-arc-wrap"></div>
  <div class="sm-svg-wrap" id="twilight-bar-wrap" style="margin-top:8px"></div>
  <div class="sm-legend" style="margin-top:6px">
    <span><i class="sm-dot" style="background:#fbbf24"></i>Daylight</span>
    <span><i class="sm-dot" style="background:#60a5fa"></i>Civil twilight</span>
    <span><i class="sm-dot" style="background:#2563eb"></i>Nautical</span>
    <span><i class="sm-dot" style="background:#1e3a5f"></i>Astronomical</span>
    <span><i class="sm-dot" style="background:#0f172a"></i>Night</span>
    <span><i class="sm-dot" style="background:#ef4444;width:3px"></i>Now (<?php echo  SunPages::h(date('H:i T', $d['nowTs'])) ?>)</span>
  </div>
  <div class="sm-milestones">
    <div class="sm-ms">
      <b>Winter solstice</b>
      <span class="when"><?php echo  SunPages::h($d['msWinter']['label']) ?> (<?php echo  SunPages::h(SunPages::fmt_days_rel($d['msWinter']['diff'])) ?>)</span>
      <div class="det">Shortest day: <?php echo  SunPages::h(SunPages::fmt_hm_words($d['data']['shortestDay']['len_s'])) ?>, peak <?php echo  SunPages::h((string)$d['data']['shortestDay']['alt']) ?>&deg;</div>
    </div>
    <div class="sm-ms">
      <b>Earliest sunset</b>
      <span class="when"><?php echo  SunPages::h($d['msEarlySS']['label']) ?> (<?php echo  SunPages::h(SunPages::fmt_days_rel($d['msEarlySS']['diff'])) ?>)</span>
      <div class="det">Sets at <?php echo  SunPages::h($d['data']['earliestSunset']['time']) ?> (before solstice)</div>
    </div>
    <div class="sm-ms">
      <b>Latest sunrise</b>
      <span class="when"><?php echo  SunPages::h($d['msLateSR']['label']) ?> (<?php echo  SunPages::h(SunPages::fmt_days_rel($d['msLateSR']['diff'])) ?>)</span>
      <div class="det">Rises at <?php echo  SunPages::h($d['data']['latestSunrise']['time']) ?> (after solstice)</div>
    </div>
    <div class="sm-ms">
      <b>Summer solstice</b>
      <span class="when"><?php echo  SunPages::h($d['msSummer']['label']) ?> (<?php echo  SunPages::h(SunPages::fmt_days_rel($d['msSummer']['diff'])) ?>)</span>
      <div class="det">Longest day: <?php echo  SunPages::h(SunPages::fmt_hm_words($d['data']['longestDay']['len_s'])) ?>, peak <?php echo  SunPages::h((string)$d['data']['longestDay']['alt']) ?>&deg;</div>
    </div>
  </div>
</section>

<section class="sm-box">
  <div class="sm-box-head">
    <h2 id="curve-title">Daylight &amp; sunshine through the year</h2>
    <div class="sm-seg" id="curve-mode" role="group" aria-label="Annual solar chart view">
      <button type="button" data-mode="sun" class="active">Daylight vs sunshine</button>
      <button type="button" data-mode="srss">Sunrise &amp; sunset</button>
    </div>
  </div>
  <div class="sm-svg-wrap" id="annual-curve-wrap"></div>
  <div class="sm-tip" id="curve-tip">Move pointer or tap along the chart to inspect any day of the year.</div>
</section>

<section class="sm-box">
  <div class="sm-box-head">
    <h2>Earth View</h2>
    <span class="sm-muted">Current location of sunlight and darkness across the globe</span>
  </div>
  <div class="sm-earth">
    <a href="http://www.fourmilab.ch/earthview/" target="_blank" rel="noopener">
      <img src="https://www.fourmilab.ch/cgi-bin/Earth?img=learth.evif&amp;imgsize=500&amp;dynimg=y&amp;opt=-p&amp;lat=&amp;lon=&amp;alt=&amp;tle=&amp;date=0&amp;utc=&amp;jd=" width="500" height="250" loading="lazy" alt="Earth Daylight &amp; Darkness" />
    </a>
  </div>

  <div class="sm-detail-grid">
    <div>
      <h2>Sun Detail</h2>
      <div class="kv-table">
        <div class="rowlight"><div>Sun Transit (Solar Noon)</div><div><?php echo  SunPages::h(SunPages::fmt_clock($d['todaySun']['tr_ts'])) ?></div></div>
        <div class="rowdark"><div>AM Civil Twilight Starts</div><div><?php echo  SunPages::h(SunPages::fmt_clock($d['todaySun']['ctb_ts'])) ?></div></div>
        <div class="rowlight"><div>PM Civil Twilight Ends</div><div><?php echo  SunPages::h(SunPages::fmt_clock($d['todaySun']['cte_ts'])) ?></div></div>
        <div class="rowdark"><div>Nautical Twilight</div><div><?php echo  SunPages::h(SunPages::fmt_clock($d['todaySun']['ntb_ts'])) ?> &ndash; <?php echo  SunPages::h(SunPages::fmt_clock($d['todaySun']['nte_ts'])) ?></div></div>
        <div class="rowlight"><div>Day Length</div><div><?php echo  SunPages::h(SunPages::fmt_hm($d['todaySun']['len_s'])) ?></div></div>
        <div class="rowdark"><div>Change since Yesterday</div><div><?php echo  SunPages::h(SunPages::fmt_delta_hms($d['dayDeltaS'])) ?></div></div>
        <div class="rowlight"><div>Change since Summer Solstice</div><div><?php echo  SunPages::h(SunPages::fmt_delta_hm($d['vsLongestS'])) ?></div></div>
        <div class="rowdark"><div>Change since Winter Solstice</div><div><?php echo  SunPages::h(SunPages::fmt_delta_hm($d['vsShortestS'])) ?></div></div>
        <div class="rowlight"><div>Vernal Equinox (<?php echo  $d['nowY'] ?>)</div><div><?php echo  SunPages::h(gmdate('H:i', $d['eqSol']['vernal']) . ' UTC ' . gmdate('j F Y', $d['eqSol']['vernal'])) ?></div></div>
        <div class="rowdark"><div>Summer Solstice (<?php echo  $d['nowY'] ?>)</div><div><?php echo  SunPages::h(gmdate('H:i', $d['eqSol']['summer']) . ' UTC ' . gmdate('j F Y', $d['eqSol']['summer'])) ?></div></div>
        <div class="rowlight"><div>Autumnal Equinox (<?php echo  $d['nowY'] ?>)</div><div><?php echo  SunPages::h(gmdate('H:i', $d['eqSol']['autumn']) . ' UTC ' . gmdate('j F Y', $d['eqSol']['autumn'])) ?></div></div>
        <div class="rowdark"><div>Winter Solstice (<?php echo  $d['nowY'] ?>)</div><div><?php echo  SunPages::h(gmdate('H:i', $d['eqSol']['winter']) . ' UTC ' . gmdate('j F Y', $d['eqSol']['winter'])) ?></div></div>
        <div class="rowlight"><div>Next Solar Eclipse</div><div><?php echo  $d['nextSolarEclipse'] ? SunPages::h(gmdate('H:i', $d['nextSolarEclipse']['ts']) . ' UTC ' . gmdate('j F Y', $d['nextSolarEclipse']['ts']) . ' — ' . $d['nextSolarEclipse']['label']) : '—' ?></div></div>
      </div>
    </div>

    <div>
      <h2>Moon Detail</h2>
      <div class="kv-table">
        <div class="rowlight"><div>Moon Age &amp; Phase</div><div><?php echo  SunPages::h($d['moonAgeD'] . ' days, ' . $d['moonAgeH'] . ' hours (' . $d['moonPhaseName'] . ')') ?></div></div>
        <div class="rowdark"><div>Illumination</div><div><?php echo  SunPages::h($d['moonIllumPct'] . '%') ?></div></div>
        <div class="rowlight"><div>Moonrise</div><div><?php echo  SunPages::h(SunPages::fmt_clock($d['moonDay']['rise_ts'])) ?></div></div>
        <div class="rowdark"><div>Moon Transit</div><div><?php echo  SunPages::h(SunPages::fmt_clock($d['moonDay']['transit_ts'])) ?> <?php echo  SunPages::h(date('j M Y', $d['nowTs'])) ?></div></div>
        <div class="rowlight"><div>Moonset</div><div><?php echo  SunPages::h(SunPages::fmt_clock($d['moonDay']['set_ts'])) ?></div></div>
        <div class="rowdark"><div>Geocentric Distance</div><div><?php echo  SunPages::h(number_format($d['moonNow']['dist_km'], 0)) ?> km</div></div>
        <div class="rowlight"><div>Next Lunar Eclipse</div><div><?php echo  $d['nextLunarEclipse'] ? SunPages::h(gmdate('H:i', $d['nextLunarEclipse']['ts']) . ' UTC ' . gmdate('j F Y', $d['nextLunarEclipse']['ts']) . ' — ' . $d['nextLunarEclipse']['label']) : '—' ?></div></div>
      </div>
      <p class="sm-muted" style="margin-top:8px">If not explicit in the value, times are local London time (<?php echo  SunPages::h(date('T', $d['nowTs'])) ?>). Astronomical calculations for Hampstead (<?php echo SunPages::h(number_format(SunPages::lat(), 3)) ?>&deg;N, <?php echo SunPages::h(number_format(abs(SunPages::lon()), 3)) ?>&deg;W).</p>
    </div>
  </div>
</section>

<?php
		$payload = [
			'todayDoy' => min(365, $d['todayDoy']),
			'nowMin' => $d['nowMinOfDay'],
			'isDaytime' => $d['isDaytime'],
			'dayProgress' => $d['dayProgress'],
			'todaySun' => [
				'sr_m' => $d['todaySun']['sr_min'],
				'ss_m' => $d['todaySun']['ss_min'],
				'ctb_m' => $d['todaySun']['ctb_min'],
				'cte_m' => $d['todaySun']['cte_min'],
				'ntb_m' => $d['todaySun']['ntb_min'],
				'nte_m' => $d['todaySun']['nte_min'],
				'atb_m' => $d['todaySun']['atb_min'],
				'ate_m' => $d['todaySun']['ate_min'],
				'max_alt' => $d['todaySun']['max_alt'],
			],
			'longestAlt' => $d['data']['longestDay']['alt'],
			'shortestAlt' => $d['data']['shortestDay']['alt'],
			'astroYear' => $d['data']['astroYear'],
			'sunCurve' => $d['data']['sunCurve'],
			'nowY' => $d['nowY'],
		];
?>
<script>
(() => {
  const D = <?php echo nw3_json_encode($payload); ?>;
  const NS = 'http://www.w3.org/2000/svg';
  const el = (tag, attrs = {}, text = null) => {
    const n = document.createElementNS(NS, tag);
    for (const [k, v] of Object.entries(attrs)) n.setAttribute(k, String(v));
    if (text !== null) n.textContent = text;
    return n;
  };
  const fmtMin = (m) => {
    if (m == null) return '—';
    const mm = ((Math.round(m) % 1440) + 1440) % 1440;
    return String(Math.floor(mm / 60)).padStart(2, '0') + ':' + String(mm % 60).padStart(2, '0');
  };


  // 1. Solar elevation arc
  function renderSolarArc() {
    const wrap = document.getElementById('solar-arc-wrap');
    const W = 760, H = 180, padL = 40, padR = 16, padT = 16, padB = 26;
    const cw = W - padL - padR, ch = H - padT - padB;
    const svg = el('svg', { viewBox: '0 0 ' + W + ' ' + H, role: 'img', 'aria-label': 'Solar elevation path today compared to summer and winter solstices' });

    const defs = el('defs');
    const lg = el('linearGradient', { id: 'skyGrad', x1: '0', y1: '0', x2: '0', y2: '1' });
    lg.appendChild(el('stop', { offset: '0%', 'stop-color': '#e0f2fe' }));
    lg.appendChild(el('stop', { offset: '100%', 'stop-color': '#fefce8' }));
    defs.appendChild(lg);
    svg.appendChild(defs);
    svg.appendChild(el('rect', { x: padL, y: padT, width: cw, height: ch, fill: 'url(#skyGrad)', rx: 4 }));

    const yAlt = (deg) => padT + ch - (deg / 68) * ch;
    const xHr = (h) => padL + ((h - 3) / 19) * cw;

    [0, 15, 30, 45, 60].forEach(deg => {
      const y = yAlt(deg);
      svg.appendChild(el('line', { x1: padL, y1: y, x2: W - padR, y2: y, stroke: deg === 0 ? '#94a3b8' : '#cbd5e1', 'stroke-width': deg === 0 ? 1.2 : 0.7, 'stroke-dasharray': deg === 0 ? '' : '3,3' }));
      svg.appendChild(el('text', { x: padL - 6, y: y + 4, 'text-anchor': 'end', 'font-size': 10, fill: '#64748b' }, deg + '°'));
    });

    [4, 6, 8, 10, 12, 14, 16, 18, 20, 22].forEach(hr => {
      const x = xHr(hr);
      svg.appendChild(el('line', { x1: x, y1: padT + ch, x2: x, y2: padT + ch + 4, stroke: '#94a3b8' }));
      svg.appendChild(el('text', { x, y: H - 8, 'text-anchor': 'middle', 'font-size': 10, fill: '#64748b' }, String(hr).padStart(2, '0') + ':00'));
    });

    function arcPath(srH, ssH, peakDeg) {
      const pts = [];
      for (let i = 0; i <= 60; i++) {
        const f = i / 60;
        const hr = srH + f * (ssH - srH);
        const alt = peakDeg * Math.sin(Math.PI * f);
        pts.push(xHr(hr).toFixed(1) + ',' + yAlt(alt).toFixed(1));
      }
      return 'M' + pts.join(' L');
    }

    svg.appendChild(el('path', { d: arcPath(4.72, 21.35, D.longestAlt), fill: 'none', stroke: '#94a3b8', 'stroke-width': 1.2, 'stroke-dasharray': '4,4' }));
    svg.appendChild(el('text', { x: xHr(13.0), y: yAlt(D.longestAlt) - 4, 'text-anchor': 'middle', 'font-size': 10, fill: '#64748b' }, 'Summer solstice (' + D.longestAlt + '°)'));

    svg.appendChild(el('path', { d: arcPath(8.07, 15.88, D.shortestAlt), fill: 'none', stroke: '#94a3b8', 'stroke-width': 1.2, 'stroke-dasharray': '2,3' }));
    svg.appendChild(el('text', { x: xHr(16.3), y: yAlt(D.shortestAlt) + 3, 'text-anchor': 'start', 'font-size': 10, fill: '#64748b' }, 'Winter solstice (' + D.shortestAlt + '°)'));

    const srH = (D.todaySun.sr_m ?? 480) / 60;
    const ssH = (D.todaySun.ss_m ?? 960) / 60;
    const dToday = arcPath(srH, ssH, D.todaySun.max_alt);
    svg.appendChild(el('path', { d: dToday + ' L' + xHr(ssH).toFixed(1) + ',' + yAlt(0).toFixed(1) + ' L' + xHr(srH).toFixed(1) + ',' + yAlt(0).toFixed(1) + ' Z', fill: 'rgba(245,158,11,0.28)' }));
    svg.appendChild(el('path', { d: dToday, fill: 'none', stroke: '#d97706', 'stroke-width': 2.5 }));
    svg.appendChild(el('circle', { cx: xHr(srH), cy: yAlt(0), r: 3.5, fill: '#d97706' }));
    svg.appendChild(el('circle', { cx: xHr(ssH), cy: yAlt(0), r: 3.5, fill: '#d97706' }));
    svg.appendChild(el('text', { x: xHr((srH + ssH) / 2), y: yAlt(D.todaySun.max_alt) - 7, 'text-anchor': 'middle', 'font-size': 11, 'font-weight': 700, fill: '#b45309' }, 'Today ' + D.todaySun.max_alt + '°'));

    if (D.isDaytime && D.dayProgress !== null) {
      const curH = srH + D.dayProgress * (ssH - srH);
      const curAlt = D.todaySun.max_alt * Math.sin(Math.PI * D.dayProgress);
      svg.appendChild(el('circle', { cx: xHr(curH), cy: yAlt(curAlt), r: 6.5, fill: '#f59e0b', stroke: '#fff', 'stroke-width': 2 }));
    }
    wrap.appendChild(svg);
  }

  // 2. 24-hour twilight bar
  function renderTwilightBar() {
    const wrap = document.getElementById('twilight-bar-wrap');
    const W = 760, H = 42, padL = 40, padR = 16, cw = W - padL - padR;
    const svg = el('svg', { viewBox: '0 0 ' + W + ' ' + H, role: 'img', 'aria-label': '24-hour night, twilight, and daylight bar' });
    const xM = (m) => padL + (Math.max(0, Math.min(1440, m)) / 1440) * cw;
    const ts = D.todaySun;
    [
      [0, 1440, '#0f172a'],
      [ts.atb_m ?? 0, ts.ate_m ?? 1440, '#1e3a5f'],
      [ts.ntb_m ?? 0, ts.nte_m ?? 1440, '#2563eb'],
      [ts.ctb_m ?? 0, ts.cte_m ?? 1440, '#60a5fa'],
      [ts.sr_m ?? 480, ts.ss_m ?? 960, '#fbbf24'],
    ].forEach(([a, b, col]) => {
      if (b > a) svg.appendChild(el('rect', { x: xM(a), y: 4, width: Math.max(1, xM(b) - xM(a)), height: 18, fill: col, rx: a === 0 ? 3 : 0 }));
    });
    svg.appendChild(el('line', { x1: xM(D.nowMin), y1: 1, x2: xM(D.nowMin), y2: 25, stroke: '#ef4444', 'stroke-width': 2 }));
    [0, 3, 6, 9, 12, 15, 18, 21, 24].forEach(hr => {
      svg.appendChild(el('text', { x: xM(hr * 60), y: 37, 'text-anchor': 'middle', 'font-size': 10, fill: '#64748b' }, String(hr).padStart(2, '0') + ':00'));
    });
    wrap.appendChild(svg);
  }

  // 3. Annual daylight & sunshine curve
  let curveMode = 'sun';
  const monthStarts = [1, 32, 60, 91, 121, 152, 182, 213, 244, 274, 305, 335];
  const monthNames = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];

  function renderAnnualCurve() {
    const wrap = document.getElementById('annual-curve-wrap');
    const tip = document.getElementById('curve-tip');
    wrap.innerHTML = '';
    const W = 760, H = 240, padL = 42, padR = 16, padT = 16, padB = 26;
    const cw = W - padL - padR, ch = H - padT - padB;
    const svg = el('svg', { viewBox: '0 0 ' + W + ' ' + H });
    const xD = (d) => padL + ((d - 1) / 364) * cw;

    monthStarts.forEach((d, idx) => {
      const x = xD(d);
      svg.appendChild(el('line', { x1: x, y1: padT, x2: x, y2: padT + ch, stroke: '#e2e8f0', 'stroke-width': 1 }));
      const nextD = idx < 11 ? monthStarts[idx + 1] : 366;
      svg.appendChild(el('text', { x: xD((d + nextD) / 2), y: H - 7, 'text-anchor': 'middle', 'font-size': 10, fill: '#64748b' }, monthNames[idx]));
    });

    if (curveMode === 'sun') {
      document.getElementById('curve-title').textContent = 'Daylight & sunshine through the year';
      const yH = (hr) => padT + ch - (hr / 18) * ch;
      [0, 4, 8, 12, 16].forEach(hr => {
        const y = yH(hr);
        svg.appendChild(el('line', { x1: padL, y1: y, x2: W - padR, y2: y, stroke: '#e2e8f0', 'stroke-width': 0.8 }));
        svg.appendChild(el('text', { x: padL - 6, y: y + 4, 'text-anchor': 'end', 'font-size': 10, fill: '#64748b' }, hr + 'h'));
      });
      const possPts = D.astroYear.map(a => xD(a.d).toFixed(1) + ',' + yH(a.len_h).toFixed(1));
      svg.appendChild(el('path', { d: 'M' + possPts.join(' L') + ' L' + xD(365).toFixed(1) + ',' + yH(0).toFixed(1) + ' L' + xD(1).toFixed(1) + ',' + yH(0).toFixed(1) + ' Z', fill: 'rgba(14,165,233,0.10)' }));
      svg.appendChild(el('path', { d: 'M' + possPts.join(' L'), fill: 'none', stroke: '#0284c7', 'stroke-width': 2 }));

      const upper = D.sunCurve.map(s => xD(s.d).toFixed(1) + ',' + yH(s.p90).toFixed(1));
      const lower = [...D.sunCurve].reverse().map(s => xD(s.d).toFixed(1) + ',' + yH(s.p10).toFixed(1));
      svg.appendChild(el('path', { d: 'M' + upper.join(' L') + ' L' + lower.join(' L') + ' Z', fill: 'rgba(245,158,11,0.18)' }));
      svg.appendChild(el('path', { d: 'M' + D.sunCurve.map(s => xD(s.d).toFixed(1) + ',' + yH(s.mean).toFixed(1)).join(' L'), fill: 'none', stroke: '#d97706', 'stroke-width': 2 }));
      const tyPts = D.sunCurve.filter(s => s.ty !== null).map(s => xD(s.d).toFixed(1) + ',' + yH(s.ty).toFixed(1));
      if (tyPts.length > 1) svg.appendChild(el('path', { d: 'M' + tyPts.join(' L'), fill: 'none', stroke: '#0B6121', 'stroke-width': 2.2 }));

      svg.appendChild(el('text', { x: xD(172), y: yH(16.8), 'text-anchor': 'middle', 'font-size': 10, fill: '#0369a1', 'font-weight': 600 }, 'Possible daylight'));
      svg.appendChild(el('text', { x: xD(172), y: yH(6.7), 'text-anchor': 'middle', 'font-size': 10, fill: '#b45309', 'font-weight': 600 }, 'Typical sunshine (mean & p10–p90)'));
      svg.appendChild(el('text', { x: padL + 8, y: padT + 13, 'font-size': 10, fill: '#0B6121', 'font-weight': 600 }, 'Green line: ' + D.nowY + ' 15-day rolling'));
    } else {
      document.getElementById('curve-title').textContent = 'Sunrise & sunset times (London local time, inc. BST)';
      const yHr = (hr) => padT + ch - ((hr - 3) / 20) * ch;
      [4, 8, 12, 16, 20, 22].forEach(hr => {
        const y = yHr(hr);
        svg.appendChild(el('line', { x1: padL, y1: y, x2: W - padR, y2: y, stroke: '#e2e8f0', 'stroke-width': 0.8 }));
        svg.appendChild(el('text', { x: padL - 6, y: y + 4, 'text-anchor': 'end', 'font-size': 10, fill: '#64748b' }, String(hr).padStart(2, '0') + ':00'));
      });
      const srPts = D.astroYear.map(a => xD(a.d).toFixed(1) + ',' + yHr((a.sr_m ?? 420) / 60).toFixed(1));
      const ssPts = D.astroYear.map(a => xD(a.d).toFixed(1) + ',' + yHr((a.ss_m ?? 1080) / 60).toFixed(1));
      svg.appendChild(el('path', { d: 'M' + srPts.join(' L') + ' L' + [...ssPts].reverse().join(' L') + ' Z', fill: 'rgba(251,191,36,0.22)' }));
      svg.appendChild(el('path', { d: 'M' + srPts.join(' L'), fill: 'none', stroke: '#ea580c', 'stroke-width': 2 }));
      svg.appendChild(el('path', { d: 'M' + ssPts.join(' L'), fill: 'none', stroke: '#4f46e5', 'stroke-width': 2 }));
      svg.appendChild(el('text', { x: xD(172), y: yHr(21.8), 'text-anchor': 'middle', 'font-size': 10, fill: '#4338ca', 'font-weight': 600 }, 'Sunset'));
      svg.appendChild(el('text', { x: xD(172), y: yHr(4.2), 'text-anchor': 'middle', 'font-size': 10, fill: '#c2410c', 'font-weight': 600 }, 'Sunrise'));
      svg.appendChild(el('text', { x: xD(89), y: yHr(12.2), 'text-anchor': 'middle', 'font-size': 10, fill: '#64748b' }, 'BST starts'));
      svg.appendChild(el('text', { x: xD(299), y: yHr(12.2), 'text-anchor': 'middle', 'font-size': 10, fill: '#64748b' }, 'GMT returns'));
    }

    const tx = xD(D.todayDoy);
    svg.appendChild(el('line', { x1: tx, y1: padT, x2: tx, y2: padT + ch, stroke: '#dc2626', 'stroke-width': 1.4, 'stroke-dasharray': '3,2' }));
    svg.appendChild(el('text', { x: Math.min(W - padR - 24, Math.max(padL + 24, tx)), y: padT + 10, 'text-anchor': 'middle', 'font-size': 10, fill: '#dc2626', 'font-weight': 700 }, 'Today'));

    const hoverLine = el('line', { x1: -10, y1: padT, x2: -10, y2: padT + ch, stroke: '#334155', 'stroke-width': 1, opacity: 0 });
    svg.appendChild(hoverLine);
    const overlay = el('rect', { x: padL, y: padT, width: cw, height: ch, fill: 'transparent', style: 'cursor:crosshair' });
    const updateTip = (clientX) => {
      const rect = svg.getBoundingClientRect();
      const svgX = ((clientX - rect.left) / rect.width) * W;
      const dIdx = Math.max(0, Math.min(364, Math.round(((svgX - padL) / cw) * 364)));
      const a = D.astroYear[dIdx], s = D.sunCurve[dIdx];
      hoverLine.setAttribute('x1', xD(a.d)); hoverLine.setAttribute('x2', xD(a.d)); hoverLine.setAttribute('opacity', '0.7');
      const parts = a.md.split('-').map(Number);
      const dateLbl = parts[1] + ' ' + monthNames[parts[0] - 1];
      if (curveMode === 'sun') {
        const tyTxt = s.ty !== null ? (' · ' + D.nowY + ' 15d avg: ' + s.ty.toFixed(1) + 'h') : '';
        tip.textContent = dateLbl + ': ' + a.len_h.toFixed(1) + 'h daylight (peak ' + a.alt + '°) · Typical sun: ' + s.mean.toFixed(1) + 'h/day (p10–p90: ' + s.p10.toFixed(1) + '–' + s.p90.toFixed(1) + 'h)' + tyTxt;
      } else {
        tip.textContent = dateLbl + ': Sunrise ' + fmtMin(a.sr_m) + ' · Sunset ' + fmtMin(a.ss_m) + ' · Daylight ' + a.len_h.toFixed(1) + 'h · Peak altitude ' + a.alt + '°';
      }
    };
    overlay.addEventListener('mousemove', e => updateTip(e.clientX));
    overlay.addEventListener('touchstart', e => { if (e.touches[0]) updateTip(e.touches[0].clientX); }, { passive: true });
    svg.appendChild(overlay);
    wrap.appendChild(svg);
  }


  document.querySelectorAll('#curve-mode button').forEach(btn => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('#curve-mode button').forEach(b => b.classList.remove('active'));
      btn.classList.add('active');
      curveMode = btn.dataset.mode;
      renderAnnualCurve();
    });
  });


  renderSolarArc();
  renderTwilightBar();
  renderAnnualCurve();
})();
</script>
<?php
	}

	/** wx11.php: last 14 days of minute-by-minute webcam sunshine, and station sunshine totals, streaks and records. */
	public static function renderSunshineHours(): void {
		self::load();
		$d = self::$d;
		self::css();
?>
<!-- Last 14 days: minute-by-minute webcam sunshine -->
<section class="sm-box">
  <div class="sm-box-head">
    <h2>Last 14 days: minute-by-minute webcam sunshine</h2>
    <span class="sm-muted">1-minute webcam classifier, sunrise to sunset</span>
  </div>
<?php if ($d['sunLatest']):
    $slDate = (string)($d['sunLatest']['date'] ?? '');
    $slH = (float)($d['sunLatest']['sun_h'] ?? 0);
    $slPoss = (float)($d['sunLatest']['possible_h'] ?? 0);
    $slPct = $slPoss > 0 ? round(100.0 * $slH / $slPoss) : 0;
    $slIsToday = ($slDate === $d['todayYmd']);
?>
  <div class="sm-sky-bar">
    <div><b>Latest webcam sunshine (<?php echo  $slIsToday ? 'Today' : SunPages::h(date('j M', strtotime($slDate))) ?>):</b> <?php echo  SunPages::h(number_format($slH, 1)) ?> hrs of <?php echo  SunPages::h(number_format($slPoss, 1)) ?> hrs possible (<?php echo  SunPages::h((string)$slPct) ?>%)</div>
    <span class="sm-muted"><?php echo  $slIsToday ? (($d['sunLatest']['partial'] ?? false) ? 'Live so far today' : 'Today complete') : 'Latest completed day' ?></span>
  </div>
<?php endif; ?>
  <div id="ribbon-container"></div>
  <div class="sm-legend">
    <span><i class="sm-dot" style="background:#f59e0b"></i>Sunny</span>
    <span><i class="sm-dot" style="background:#cbd5e1"></i>Overcast / cloudy</span>
    <span><i class="sm-dot" style="background:#e2e8f0;border:1px solid #cbd5e1"></i>Low sun (near horizon)</span>
    <span>Click any date to open its <a href="/wxhistday.php">Daily Report</a>.</span>
  </div>
</section>

<!-- Station sunshine totals, streaks and records -->
<section class="sm-box">
  <div class="sm-box-head">
    <h2>Station sunshine context <small class="sm-muted">(<?php echo  SunPages::FIRST_YEAR ?>&ndash;<?php echo  $d['nowY'] ?>, <?php echo  $d['nFullYears'] ?> full years)</small></h2>
    <div class="sm-seg" id="ctx-tabs" role="group" aria-label="Sunshine context view">
      <button type="button" data-tab="annual" class="active">Annual totals &amp; streaks</button>
      <button type="button" data-tab="monthly">Monthly vs possible</button>
    </div>
  </div>
<?php
    $rec = $d['data']['records'];
    $es = $rec['endStreak'];
    $streakLabel = $es['type'] === 'sunless'
        ? ($es['len'] . ' sunless ' . ($es['len'] === 1 ? 'day' : 'days'))
        : ($es['type'] === 'sunny' ? ($es['len'] . ' sunny ' . ($es['len'] === 1 ? 'day' : 'days') . ' (≥1h)') : 'Mixed (<1h)');
?>
  <div id="pane-annual">
    <div class="sm-rec-grid">
      <div class="sm-rec">
        <div class="rl">Current streak</div>
        <div class="rv"><?php echo  SunPages::h($streakLabel) ?></div>
        <div class="rd"><?php echo  $es['start'] ? ('Since ' . SunPages::h(date('j M', strtotime($es['start'])))) : 'Latest completed day' ?></div>
      </div>
      <div class="sm-rec">
        <div class="rl">Sunniest day on record</div>
        <div class="rv"><?php echo  $rec['bestDay'] ? SunPages::h(number_format($rec['bestDay']['val'], 1)) . ' h' : '—' ?></div>
        <div class="rd"><?php if ($rec['bestDay']): ?><a href="<?php echo SunPages::dayUrl($rec['bestDay']['date']) ?>"><?php echo  SunPages::h(date('j M Y', strtotime($rec['bestDay']['date']))) ?></a><?php endif; ?></div>
      </div>
      <div class="sm-rec">
        <div class="rl"><?php echo  $d['nowY'] ?> year-to-date</div>
        <div class="rv"><?php echo  $d['data']['ytdVal'] !== null ? SunPages::h(number_format($d['data']['ytdVal'], 0)) . ' h' : '—' ?></div>
        <div class="rd"><?php if ($d['data']['ytdRank']): ?>Rank #<?php echo  SunPages::h((string)$d['data']['ytdRank']) ?> of <?php echo  SunPages::h((string)$d['data']['ytdTotal']) ?> (normal <?php echo  SunPages::h((string)$d['data']['ytdAvg']) ?>h)<?php endif; ?></div>
      </div>
      <div class="sm-rec">
        <div class="rl">Sunniest / dullest month</div>
        <div class="rv"><?php echo  $rec['bestMonth'] ? SunPages::h(number_format($rec['bestMonth']['val'], 0)) . 'h' : '—' ?> / <?php echo  $rec['worstMonth'] ? SunPages::h(number_format($rec['worstMonth']['val'], 0)) . 'h' : '—' ?></div>
        <div class="rd">
          <?php if ($rec['bestMonth']): ?><a href="<?php echo SunPages::monthUrl($rec['bestMonth']['ym']) ?>"><?php echo  SunPages::h(date('M Y', strtotime($rec['bestMonth']['ym'] . '-01'))) ?></a><?php endif; ?>
          &middot;
          <?php if ($rec['worstMonth']): ?><a href="<?php echo SunPages::monthUrl($rec['worstMonth']['ym']) ?>"><?php echo  SunPages::h(date('M Y', strtotime($rec['worstMonth']['ym'] . '-01'))) ?></a><?php endif; ?>
        </div>
      </div>
      <div class="sm-rec">
        <div class="rl">Longest sunless streak</div>
        <div class="rv"><?php echo  SunPages::h((string)$rec['longestSunless']['len']) ?> days</div>
        <div class="rd"><?php if ($rec['longestSunless']['start']): ?><?php echo  SunPages::h(date('j M Y', strtotime($rec['longestSunless']['start']))) ?> &ndash; <?php echo  SunPages::h(date('j M Y', strtotime($rec['longestSunless']['end']))) ?><?php endif; ?></div>
      </div>
      <div class="sm-rec">
        <div class="rl">Longest sunny streak (&ge;1h/d)</div>
        <div class="rv"><?php echo  SunPages::h((string)$rec['longestSunny']['len']) ?> days</div>
        <div class="rd"><?php if ($rec['longestSunny']['start']): ?><?php echo  SunPages::h(date('j M Y', strtotime($rec['longestSunny']['start']))) ?> &ndash; <?php echo  SunPages::h(date('j M Y', strtotime($rec['longestSunny']['end']))) ?><?php endif; ?></div>
      </div>
    </div>
    <div class="sm-svg-wrap" id="annual-bars-wrap"></div>
    <p class="sm-muted" style="margin:6px 0 0">
      Full-year average: <b><?php echo  SunPages::h((string)$d['data']['avgAnnualH']) ?> h</b> out of <?php echo  SunPages::h((string)$d['data']['fullYearPossH']) ?> h possible daylight (<?php echo  $d['data']['fullYearPossH'] > 0 ? SunPages::h(number_format(100 * $d['data']['avgAnnualH'] / $d['data']['fullYearPossH'], 1)) : '0' ?>%).
      <?php if ($rec['bestYear'] && $rec['worstYear']): ?>
        Sunniest year: <a href="<?php echo SunPages::yearUrl($rec['bestYear']['y']) ?>"><b><?php echo  SunPages::h((string)$rec['bestYear']['y']) ?></b></a> (<?php echo  SunPages::h(number_format($rec['bestYear']['sum'], 0)) ?> h);
        dullest: <a href="<?php echo SunPages::yearUrl($rec['worstYear']['y']) ?>"><b><?php echo  SunPages::h((string)$rec['worstYear']['y']) ?></b></a> (<?php echo  SunPages::h(number_format($rec['worstYear']['sum'], 0)) ?> h).
      <?php endif; ?>
    </p>
  </div>

  <div id="pane-monthly" style="display:none">
    <div class="sm-tbl-wrap">
      <table class="sm-tbl">
        <thead>
          <tr>
            <th>Month</th><th>Possible</th><th>Normal sun</th><th>% daylight</th><th><?php echo  $d['nowY'] ?></th><th>Brightest</th><th>Dullest</th>
          </tr>
        </thead>
        <tbody>
<?php foreach ($d['data']['monthSummary'] as $ms):
    $isCurM = ($ms['m'] === $d['nowM']);
    $tyStr = $ms['ty_h'] !== null ? number_format($ms['ty_h'], 0) . ' h' . ($ms['ty_partial'] ? ' (so far)' : '') : '—';
    $hiLink = $ms['hi'] ? SunPages::monthUrl(sprintf('%04d-%02d', $ms['hi']['y'], $ms['m'])) : null;
    $loLink = $ms['lo'] ? SunPages::monthUrl(sprintf('%04d-%02d', $ms['lo']['y'], $ms['m'])) : null;
?>
          <tr class="<?php echo  $isCurM ? 'cur-row' : '' ?>">
            <td><?php echo  SunPages::h($ms['name']) ?></td>
            <td><?php echo  SunPages::h(number_format($ms['poss_h'], 0)) ?> h</td>
            <td><?php echo  SunPages::h(number_format($ms['avg_h'], 0)) ?> h</td>
            <td><span class="sm-mbar-bg"><span class="sm-mbar-fg" style="width:<?php echo  SunPages::h((string)min(100, $ms['pct'])) ?>%"></span></span><?php echo  SunPages::h(number_format($ms['pct'], 0)) ?>%</td>
            <td><?php echo  SunPages::h($tyStr) ?></td>
            <td><?php if ($hiLink): ?><a href="<?php echo  SunPages::h($hiLink) ?>"><?php echo  SunPages::h(number_format($ms['hi']['v'], 0)) ?>h</a> <small class="sm-muted">(<?php echo  SunPages::h((string)$ms['hi']['y']) ?>)</small><?php else: ?>&mdash;<?php endif; ?></td>
            <td><?php if ($loLink): ?><a href="<?php echo  SunPages::h($loLink) ?>"><?php echo  SunPages::h(number_format($ms['lo']['v'], 0)) ?>h</a> <small class="sm-muted">(<?php echo  SunPages::h((string)$ms['lo']['y']) ?>)</small><?php else: ?>&mdash;<?php endif; ?></td>
          </tr>
<?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>

<?php
		$payload = [
			'recentLogs' => $d['data']['recentLogs'],
			'annual' => $d['data']['annual'],
			'avgAnnualH' => $d['data']['avgAnnualH'],
			'firstYear' => self::FIRST_YEAR,
			'nowY' => $d['nowY'],
		];
?>
<script>
(() => {
  const D = <?php echo nw3_json_encode($payload); ?>;
  const NS = 'http://www.w3.org/2000/svg';
  const el = (tag, attrs = {}, text = null) => {
    const n = document.createElementNS(NS, tag);
    for (const [k, v] of Object.entries(attrs)) n.setAttribute(k, String(v));
    if (text !== null) n.textContent = text;
    return n;
  };
  const fmtMin = (m) => {
    if (m == null) return '—';
    const mm = ((Math.round(m) % 1440) + 1440) % 1440;
    return String(Math.floor(mm / 60)).padStart(2, '0') + ':' + String(mm % 60).padStart(2, '0');
  };


  // 4. 14-day minute-by-minute skycam ribbons
  function renderRibbons() {
    const box = document.getElementById('ribbon-container');
    if (!D.recentLogs || !D.recentLogs.length) {
      box.innerHTML = '<p class="sm-muted">No recent skycam sunlog files available.</p>';
      return;
    }
    let minM = 1440, maxM = 0;
    D.recentLogs.forEach(r => { if (r.first < minM) minM = r.first; if (r.last > maxM) maxM = r.last; });
    minM = Math.floor(minM / 60) * 60;
    maxM = Math.ceil(maxM / 60) * 60;
    const span = Math.max(60, maxM - minM);

    const ax = document.createElement('div');
    ax.className = 'sm-ribbon-axis';
    const ticks = [];
    let step = span > 600 ? 120 : 60;
    // Narrow screens: fewer axis labels so they do not run together.
    const boxW = box.clientWidth || window.innerWidth;
    if (boxW < 420) step = Math.max(step, 180);
    else if (boxW < 620) step = Math.max(step, 120);
    for (let m = minM; m <= maxM; m += step) ticks.push('<span>' + fmtMin(m) + '</span>');
    ax.innerHTML = '<div></div><div class="ax-inner">' + ticks.join('') + '</div><div style="text-align:right">Sun (%)</div>';
    box.appendChild(ax);

    const list = document.createElement('div');
    list.className = 'sm-ribbon-list';
    const cols = { 1: '#f59e0b', 0: '#cbd5e1', 2: '#e2e8f0' };
    D.recentLogs.forEach(r => {
      const row = document.createElement('div');
      row.className = 'sm-ribbon-row';
      const svg = el('svg', { viewBox: '0 0 ' + span + ' 16', preserveAspectRatio: 'none', style: 'width:100%;height:16px;display:block' });
      r.runs.forEach(([a, b, st]) => {
        const rc = el('rect', { x: a - minM, y: 0, width: Math.max(1, b - a + 1), height: 16, fill: cols[st] || '#cbd5e1' });
        rc.appendChild(el('title', {}, (st === 1 ? 'Sunny' : (st === 2 ? 'Low sun' : 'Cloudy')) + ': ' + fmtMin(a) + '–' + fmtMin(b)));
        svg.appendChild(rc);
      });
      const dateDiv = document.createElement('div');
      dateDiv.className = 'r-date';
      dateDiv.innerHTML = '<a href="/wxhistday.php?year=' + r.date.slice(0, 4) + '&month=' + Number(r.date.slice(5, 7)) + '&day=' + Number(r.date.slice(8, 10)) + '">' + r.label + '</a>';
      const barDiv = document.createElement('div');
      barDiv.className = 'r-bar';
      barDiv.appendChild(svg);
      const valDiv = document.createElement('div');
      valDiv.className = 'r-val';
      valDiv.textContent = r.sun_h.toFixed(1) + 'h (' + r.pct + '%)';
      row.appendChild(dateDiv); row.appendChild(barDiv); row.appendChild(valDiv);
      list.appendChild(row);
    });
    box.appendChild(list);
  }

  // 5. Annual sunshine bars
  function renderAnnualBars() {
    const wrap = document.getElementById('annual-bars-wrap');
    const ann = D.annual || [];
    if (!ann.length) return;
    const W = 760, H = 165, padL = 44, padR = 14, padT = 18, padB = 24;
    const cw = W - padL - padR, ch = H - padT - padB;
    const maxV = Math.max(2000, ...ann.map(a => a.sum)) * 1.06;
    const yV = (v) => padT + ch - (v / maxV) * ch;
    const svg = el('svg', { viewBox: '0 0 ' + W + ' ' + H, role: 'img', 'aria-label': 'Annual sunshine totals at Hampstead since ' + (D.firstYear || 2009) });

    [0, 500, 1000, 1500, 2000].forEach(v => {
      if (v > maxV) return;
      const y = yV(v);
      svg.appendChild(el('line', { x1: padL, y1: y, x2: W - padR, y2: y, stroke: '#e2e8f0', 'stroke-width': 0.8 }));
      svg.appendChild(el('text', { x: padL - 6, y: y + 4, 'text-anchor': 'end', 'font-size': 10, fill: '#64748b' }, v + 'h'));
    });

    const bw = cw / ann.length;
    ann.forEach((a, i) => {
      const x = padL + i * bw + bw * 0.14;
      const w = Math.max(6, bw * 0.72);
      const y = yV(a.sum);
      const fill = !a.full ? '#16a34a' : (a.sum >= D.avgAnnualH ? '#f59e0b' : '#94a3b8');
      const link = el('a', { href: '/wxhistyear.php?year=' + a.y });
      const r = el('rect', { x, y, width: w, height: Math.max(1, padT + ch - y), fill, rx: 2 });
      r.appendChild(el('title', {}, a.y + ': ' + Math.round(a.sum) + 'h (' + a.zero + ' sunless days, ' + a.bright + ' bright ≥6h days)' + (a.full ? '' : ' [YTD]')));
      link.appendChild(r);
      svg.appendChild(link);
      svg.appendChild(el('text', { x: x + w / 2, y: y - 4, 'text-anchor': 'middle', 'font-size': 9, fill: '#334155' }, Math.round(a.sum)));
      svg.appendChild(el('text', { x: x + w / 2, y: H - 7, 'text-anchor': 'middle', 'font-size': 10, fill: !a.full ? '#15803d' : '#475569', 'font-weight': !a.full ? 700 : 400 }, String(a.y).slice(2)));
    });

    if (D.avgAnnualH > 0) {
      const ay = yV(D.avgAnnualH);
      svg.appendChild(el('line', { x1: padL, y1: ay, x2: W - padR, y2: ay, stroke: '#b45309', 'stroke-width': 1.3, 'stroke-dasharray': '4,3' }));
      svg.appendChild(el('text', { x: W - padR - 4, y: ay - 4, 'text-anchor': 'end', 'font-size': 10, fill: '#b45309', 'font-weight': 600 }, 'Avg ' + D.avgAnnualH + 'h'));
    }
    wrap.appendChild(svg);
  }


  document.querySelectorAll('#ctx-tabs button').forEach(btn => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('#ctx-tabs button').forEach(b => b.classList.remove('active'));
      btn.classList.add('active');
      const tab = btn.dataset.tab;
      document.getElementById('pane-annual').style.display = tab === 'annual' ? '' : 'none';
      document.getElementById('pane-monthly').style.display = tab === 'monthly' ? '' : 'none';
    });
  });


  renderRibbons();
  renderAnnualBars();
})();
</script>
<?php
	}
}
