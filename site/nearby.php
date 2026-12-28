<?php
/**
 * Weather nearby: Hampstead compared with nearby London stations.
 * Reads only local files (cache/v5/nearby.json written by cron, EXT_*.json, METAR.txt
 * and the nearby history file); page views never call third-party APIs.
 */
require 'Page.php';
require_once __DIR__ . '/Nearby.php';
Page::init([
	"fileNum" => 97,
	"title" => "Weather Nearby",
	"description" => 'Current weather at Hampstead compared with nearby London stations: temperature differences, map, urban heat island and 48-hour history.'
]);
Page::Start();

// Keep the 48-hour history growing even between cron runs (throttled, non-blocking).
Nearby::recordHistory();

$st = Nearby::pageStations(true);
$metar = Nearby::readMetar();
$hist = Nearby::readHistory();
$histCount = array();
foreach ($hist as $row) {
	foreach ($row as $k => $v) {
		if ($k !== 'ts') {
			$histCount[$k] = isset($histCount[$k]) ? $histCount[$k] + 1 : 1;
		}
	}
}
$nw3T = null;
foreach ($st as $id => $s) {
	if ($id === 'nw3' && !empty($s['available']) && $s['temp_c'] !== null) {
		$nw3T = (float)$s['temp_c'];
	}
}
$h = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES); };
$fmtT = function ($v) { return ($v === null) ? '&ndash;' : Wx::conv($v, Wx::Temperature); };
$fmtN = function ($v) { return ($v === null) ? '&ndash;' : Wx::conv($v, Wx::Temperature, false); };

// JSON payload for the charts (temperatures in deg C; converted client-side for display units)
$jsStations = array();
foreach ($st as $id => $s) {
	$jsStations[] = array(
		'id' => $id,
		'name' => $s['name'],
		'short' => $s['short'],
		'color' => $s['color'],
		'lat' => isset($s['lat']) ? (float)$s['lat'] : null,
		'lon' => isset($s['lon']) ? (float)$s['lon'] : null,
		'elev' => isset($s['elev_m']) && $s['elev_m'] !== null ? (float)$s['elev_m'] : null,
		'ok' => !empty($s['available']),
		'temp' => (!empty($s['available']) && $s['temp_c'] !== null) ? (float)$s['temp_c'] : null,
		'lo' => (!empty($s['available']) && isset($s['temp_min_c']) && $s['temp_min_c'] !== null) ? (float)$s['temp_min_c'] : null,
		'hi' => (!empty($s['available']) && isset($s['temp_max_c']) && $s['temp_max_c'] !== null) ? (float)$s['temp_max_c'] : null,
		'rain' => (!empty($s['available']) && isset($s['rain_today_mm']) && $s['rain_today_mm'] !== null) ? (float)$s['rain_today_mm'] : null,
		'wind' => (!empty($s['available']) && isset($s['wind_mph']) && $s['wind_mph'] !== null) ? (float)$s['wind_mph'] : null,
		'hum' => (!empty($s['available']) && isset($s['hum']) && $s['hum'] !== null) ? (int)$s['hum'] : null,
		'dist' => isset($s['dist_km']) ? (float)$s['dist_km'] : null,
		'bearing' => isset($s['bearing']) ? $s['bearing'] : '',
		'setting' => isset($s['setting']) ? $s['setting'] : '',
		'age' => Nearby::ageLabel(isset($s['observed_at']) ? $s['observed_at'] : null),
	);
}
$usUnits = (Page::$units === UNIT_US);
$payload = array(
	'stations' => $jsStations,
	'hist' => $hist,
	'tMul' => $usUnits ? 1.8 : 1.0,
	'tAdd' => $usUnits ? 32.0 : 0.0,
	'tUnit' => $usUnits ? '&deg;F' : '&deg;C',
	'rMul' => (Page::$units === UNIT_US) ? (1 / 25.4) : 1.0,
	'rUnit' => (Page::$units === UNIT_US) ? ' in' : ' mm',
	'wMul' => (Page::$units === UNIT_EU) ? 1.6093 : 1.0,
	'wUnit' => (Page::$units === UNIT_EU) ? ' km/h' : ' mph',
);
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
?>
<style>
.nb-sec{background:#fff;border:1px solid #cfe6cc;border-radius:6px;padding:12px 14px;margin:0 0 16px;box-sizing:border-box;max-width:100%}
.nb-sec h2{margin-top:0}
.nb-sub{font-size:0.85rem;line-height:1.45;color:#4b5a4f;margin:-4px 0 10px}
.nb-scroll{overflow-x:auto;max-width:100%}
#main{min-width:0}
.nb-intro{margin:0 0 12px}
.nb-page-card{margin:0 0 16px}
.nb-dot{display:inline-block;width:9px;height:9px;border-radius:50%;margin-right:5px;vertical-align:middle}
.nb-tabs{display:flex;flex-wrap:wrap;gap:6px;margin:0 0 10px}
.nb-tab{background:#f2fafd;color:#0B6121;border:1px solid #b5d8bc;border-radius:14px;padding:4px 11px;font:inherit;font-size:0.85rem;cursor:pointer}
.nb-tab.on{background:#168843;color:#fff;border-color:#0B6121;font-weight:600}
.nb-chip{display:inline-flex;align-items:center;gap:5px;background:#fff;border:1px solid #cbd5d0;border-radius:14px;padding:3px 10px;font-size:0.82rem;cursor:pointer;margin:0 5px 5px 0}
.nb-chip.off{opacity:.4}
.nb-map-wrap{display:grid;grid-template-columns:minmax(0,2fr) minmax(0,1fr);gap:12px;align-items:start}
.nb-svg{width:100%;height:auto;display:block;background:#f7fbf8;border:1px solid #dce9df;border-radius:8px;box-sizing:border-box}
.nb-panel{font-size:0.88rem;line-height:1.5;background:#f8fbf9;border:1px solid #dce9df;border-radius:8px;padding:10px 12px;min-height:150px}
.nb-panel h3{margin:0 0 4px;font-size:1rem}
.nb-panel table{width:100%;border-collapse:collapse}.nb-panel td{padding:2px 0}.nb-panel td:last-child{text-align:right;font-weight:600}
.nb-uhi{display:grid;grid-template-columns:minmax(0,1.3fr) minmax(0,1fr);gap:12px;align-items:start}
.nb-bars .row{display:grid;grid-template-columns:7.5rem 1fr 3.6rem;align-items:center;gap:6px;font-size:0.85rem;margin:3px 0}
.nb-bars .trk{position:relative;height:14px;background:#f1f5f3;border-radius:3px}
.nb-bars .trk .mid{position:absolute;left:50%;top:-2px;bottom:-2px;width:1px;background:#94a3b8}
.nb-bars .trk .fill{position:absolute;top:0;bottom:0;border-radius:3px}
.nb-tip{position:absolute;pointer-events:none;background:rgba(17,24,39,.92);color:#fff;font-size:0.78rem;line-height:1.4;padding:6px 8px;border-radius:5px;white-space:nowrap;display:none;z-index:5}
.nb-metar{display:grid;grid-template-columns:repeat(auto-fit,minmax(9.5rem,1fr));gap:8px;margin:8px 0}
.nb-metar div{background:#f8fbf9;border:1px solid #dce9df;border-radius:6px;padding:6px 9px;font-size:0.85rem}
.nb-metar b{display:block;font-size:0.98rem;color:#0B6121}
.nb-raw{font:0.8rem ui-monospace,Menlo,monospace;background:#0f172a;color:#e2e8f0;padding:7px 9px;border-radius:5px;overflow-x:auto;white-space:nowrap}
.nb-prof{width:100%;border-collapse:collapse;font-size:0.85rem}.nb-prof th,.nb-prof td{border-bottom:1px solid #e5eee7;padding:5px 6px;text-align:left;vertical-align:top}
.nb-h3{margin:14px 0 4px;font-size:1rem}
@media (max-width:720px){
 .nb-map-wrap,.nb-uhi{grid-template-columns:1fr}
 .nb-raw{white-space:normal;word-break:break-all}
 .nb-tabs .nb-tab{padding:3px 9px;font-size:0.8rem}
 .nb-bars .row{grid-template-columns:5.6rem 1fr 3.2rem}
 .nb-sec{padding:10px}
 .nb-prof,.nb-prof tbody{display:block}
 .nb-prof tr{display:grid;grid-template-columns:minmax(0,1.1fr) minmax(0,1fr) minmax(0,1.2fr);gap:2px 8px;border-bottom:1px solid #e5eee7;padding:6px 0}
 .nb-prof tr:first-child{display:none}
 .nb-prof td{display:block;border-bottom:0;padding:0;font-size:0.8rem}
 .nb-prof td:nth-child(5){grid-column:1 / -1;color:#4b5a4f}
 .nb-prof td:nth-child(6){grid-column:1 / -1;color:#4b5a4f;font-size:0.76rem}
 .nb-prof td:nth-child(6)::before{content:'Source: '}
 .nb-prof td:nth-child(4)::after{content:' high'}
}
</style>

<h1>Weather nearby: Hampstead vs London</h1>
<p class="nb-intro">Current conditions at this station and nearby London sites, with each site&rsquo;s temperature compared with Hampstead. Below: a map of the stations, how temperature varies with height and the urban heat island, the last 48 hours, and the latest Heathrow aviation report.</p>

<div class="wx-cards home-nearby nb-page-card" id="nearby-wrap">
	<?php Nearby::renderHomeCard(true, false); ?>
</div>

<section class="nb-sec">
  <h2>London transect map</h2>
  <p class="nb-sub">Schematic map (true distances, Thames approximate) of the stations around Hampstead. Recolour it, then click or tap a station for details.</p>
  <div class="nb-tabs" id="nb-map-tabs">
    <button class="nb-tab on" data-m="temp">Temp now</button>
    <button class="nb-tab" data-m="diff">vs NW3</button>
    <button class="nb-tab" data-m="hi">Today&rsquo;s high</button>
    <button class="nb-tab" data-m="lo">Today&rsquo;s low</button>
    <button class="nb-tab" data-m="rain">Rain today</button>
  </div>
  <div class="nb-map-wrap">
    <svg id="nb-map" class="nb-svg" viewBox="0 0 760 470" role="img" aria-label="Map of nearby London weather stations"></svg>
    <div class="nb-panel" id="nb-panel"><h3>Click a station</h3><p>Hampstead sits about 58 m up on the northern heights, 6 km north of St James&rsquo;s Park in the centre of the urban heat island.</p></div>
  </div>
</section>

<section class="nb-sec">
  <h2>Urban heat island vs altitude</h2>
  <p class="nb-sub">Air normally cools about 0.65 &deg;C per 100 m of height. The dashed line shows what each site &ldquo;should&rdquo; read from altitude alone, starting from Hampstead. Readings above it suggest extra urban warmth; readings below suggest open, rural or exposed ground.</p>
  <div class="nb-tabs" id="nb-uhi-tabs">
    <button class="nb-tab on" data-m="temp">Now</button>
    <button class="nb-tab" data-m="lo">Today&rsquo;s low</button>
    <button class="nb-tab" data-m="hi">Today&rsquo;s high</button>
  </div>
  <div class="nb-uhi">
    <svg id="nb-uhi" class="nb-svg" viewBox="0 0 520 300" role="img" aria-label="Temperature against elevation scatter chart"></svg>
    <div>
      <div class="nb-bars" id="nb-uhi-bars"></div>
      <p class="nb-sub" id="nb-uhi-text" style="margin-top:8px"></p>
    </div>
  </div>
</section>

<section class="nb-sec" style="position:relative">
  <h2>48-hour temperature history</h2>
  <p class="nb-sub">Snapshots every few minutes. Toggle stations; hover or tap the chart to read values.</p>
  <div id="nb-chips"></div>
  <svg id="nb-hist" class="nb-svg" viewBox="0 0 880 260" role="img" aria-label="48-hour temperature history chart"></svg>
  <h3 class="nb-h3">Hampstead minus <select id="nb-diff-sel" style="font:inherit;font-size:0.9rem"></select></h3>
  <p class="nb-sub">Above zero: Hampstead is warmer. Below zero: Hampstead is cooler (typical on clear nights against central London).</p>
  <svg id="nb-diff" class="nb-svg" viewBox="0 0 880 170" role="img" aria-label="Temperature difference chart"></svg>
  <div class="nb-tip" id="nb-tip"></div>
</section>

<?php if ($metar):
	$cl = array();
	foreach ($metar['clouds'] as $c) {
		$map = array('FEW' => 'Few', 'SCT' => 'Scattered', 'BKN' => 'Broken', 'OVC' => 'Overcast', 'VV' => 'Sky obscured', 'NCD' => 'No cloud detected', 'NSC' => 'No significant cloud', 'SKC' => 'Clear', 'CLR' => 'Clear', 'SIG' => 'Convective');
		$cl[] = (isset($map[$c['cov']]) ? $map[$c['cov']] : $c['cov']) . ($c['ft'] ? ' at ' . number_format($c['ft']) . ' ft' : '') . ($c['sig'] ? ' (' . $c['sig'] . ')' : '');
	}
	$windTxt = '&ndash;';
	if ($metar['wind_kt'] !== null) {
			$windTxt = ($metar['wind_vrb'] ? 'Variable' : $h($metar['wind_dir']) . '&deg;') . ' ' . (int)$metar['wind_kt'] . ' kt';
	}
?>
<section class="nb-sec">
  <h2>Heathrow (EGLL) aviation report, decoded</h2>
  <div class="nb-raw"><?= $h($metar['raw']) ?></div>
  <div class="nb-metar">
    <div>Observed<b><?= $metar['obs_utc'] ? $h($metar['obs_utc']) : '&ndash;' ?></b><?= !empty($metar['auto']) ? 'automatic' : '' ?></div>
    <div>Wind<b><?= $windTxt ?></b><?= $metar['wind_mph'] !== null ? $h(number_format((float)$metar['wind_mph'], 0) . ' mph' . ($metar['gust_mph'] ? ', gusts ' . number_format((float)$metar['gust_mph'], 0) . ' mph' : '')) : '' ?></div>
    <div>Visibility<b><?= $metar['vis_label'] ? $h($metar['vis_label']) : '&ndash;' ?></b></div>
    <div>Temp / dew point<b><?= $metar['temp'] === null ? '&ndash;' : number_format((float)$metar['temp'], 0) . ' / ' . ($metar['dew'] === null ? '&ndash;' : number_format((float)$metar['dew'], 0)) . ' &deg;C' ?></b><?= $metar['hum'] ? $h($metar['hum'] . '% RH') : '' ?></div>
    <div>Pressure (QNH)<b><?= $metar['press'] === null ? '&ndash;' : $h(number_format((float)$metar['press'], 0) . ' hPa') ?></b></div>
    <div>Cloud<b><?= $cl ? $h(implode(', ', $cl)) : '&ndash;' ?></b></div>
    <div>Weather<b><?= $h(!empty($metar['wx']) ? implode(', ', $metar['wx']) : 'None reported') ?></b><?= !empty($metar['trend']) ? $h('Trend: ' . $metar['trend']) : '' ?></div>
  </div>
</section>
<?php endif; ?>

<section class="nb-sec">
  <h2>Station profiles</h2>
  <div class="nb-scroll">
  <table class="nb-prof">
    <tr><th>Site</th><th>Type</th><th>Distance</th><th>Height</th><th>Setting</th><th>Data source</th></tr>
<?php foreach ($st as $id => $s): ?>
    <tr><td><span class="nb-dot" style="background:<?= $h($s['color']) ?>"></span><b><?= $h($s['short']) ?></b></td><td><?= $h($s['kind']) ?></td>
      <td><?= $id === 'nw3' ? '&ndash;' : $h(number_format((float)$s['dist_km'], 1) . ' km ' . $s['bearing']) ?></td>
      <td><?= (!isset($s['elev_m']) || $s['elev_m'] === null) ? '&ndash;' : $h(number_format((float)$s['elev_m'], 0) . ' m') ?></td><td><?= $h($s['setting']) ?></td><td><?= $h($s['src']) ?></td></tr>
<?php endforeach; ?>
  </table>
  </div>
  <h3 class="nb-h3">nw3weather on the web <small style="font-weight:normal">(see also <a href="wx9.php">External</a>)</small></h3>
  <ul style="margin:4px 0 0">
    <li><a href="https://aprs.fi/weather/a/GW4345">CWOP (Citizen Weather Observer Program) page &ndash; GW4345</a></li>
    <li><a href="https://www.wunderground.com/dashboard/pws/ILONDONL9">Wunderground PWS page</a></li>
    <li><a href="https://wow.metoffice.gov.uk/weather/view?siteID=3329071">UK Met Office WOW page</a></li>
  </ul>
</section>

<script>
(function(){
const D = <?= json_encode($payload, $jsonFlags) ?>;
const S = D.stations, byId = {}; S.forEach(s => byId[s.id] = s);
const NS = 'http://www.w3.org/2000/svg';
const el = (t, a, p) => { const e = document.createElementNS(NS, t); for (const k in a) e.setAttribute(k, a[k]); if (p) p.appendChild(e); return e; };
const txt = (p, x, y, s, a) => { const t = el('text', Object.assign({x, y, 'font-family': 'system-ui,sans-serif', 'font-size': 12, fill: '#1f2937'}, a || {}), p); t.textContent = s; return t; };
const r1 = v => Math.round(v * 10) / 10;
const tc = v => v * D.tMul + D.tAdd;          // absolute temperature in display units
const td = v => v * D.tMul;                  // temperature difference in display units
const f1 = v => v == null ? '\u2013' : r1(tc(v)).toFixed(1);
const fd = v => v == null ? '\u2013' : (td(v) > 0 ? '+' : '') + r1(td(v)).toFixed(1);
const TU = D.tUnit === '&deg;F' ? '\u00b0F' : '\u00b0C';
const fr = v => v == null ? '\u2013' : r1(v * D.rMul).toFixed(D.rMul === 1 ? 1 : 2) + D.rUnit;
const nw3 = byId.nw3;
function val(s, m){
  if (!s.ok) return null;
  if (m === 'diff') return (s.temp != null && nw3 && nw3.ok && nw3.temp != null) ? s.temp - nw3.temp : null;
  return s[m] == null ? null : s[m];
}
function ramp(t){
  const stops = [[37,99,235],[56,189,248],[250,204,21],[249,115,22],[220,38,38]];
  t = Math.max(0, Math.min(1, t)); const i = Math.min(stops.length - 2, Math.floor(t * (stops.length - 1))); const f = t * (stops.length - 1) - i;
  const c = stops[i].map((v, k) => Math.round(v + (stops[i+1][k] - v) * f)); return 'rgb(' + c.join(',') + ')';
}
// ---------- map ----------
const map = document.getElementById('nb-map'), panel = document.getElementById('nb-panel');
const lat0 = 51.5556, lon0 = -0.155, kx = 111.32 * Math.cos(lat0 * Math.PI / 180), ky = 110.57;
const XMIN = -25, XMAX = 17.5, YMIN = -11, YMAX = 17.5, MW = 760, MH = 470;
const sc = Math.min(MW / (XMAX - XMIN), MH / (YMAX - YMIN));
const px = lon => (MW - (XMAX - XMIN) * sc) / 2 + (((lon - lon0) * kx) - XMIN) * sc;
const py = lat => (MH - (YMAX - YMIN) * sc) / 2 + (YMAX - ((lat - lat0) * ky)) * sc;
const thames = [[51.433,-0.51],[51.41,-0.45],[51.403,-0.337],[51.41,-0.305],[51.432,-0.318],[51.46,-0.308],[51.485,-0.288],[51.48,-0.252],[51.488,-0.229],[51.468,-0.213],[51.465,-0.19],[51.482,-0.165],[51.485,-0.142],[51.488,-0.124],[51.501,-0.122],[51.509,-0.112],[51.508,-0.088],[51.505,-0.073],[51.503,-0.05],[51.508,-0.032],[51.487,-0.01],[51.505,0.005],[51.5,0.04],[51.495,0.07],[51.507,0.11]];
let mapMetric = 'temp', selId = null;
function drawMap(){
  map.innerHTML = '';
  [5, 10, 20].forEach(r => {
    el('circle', {cx: px(lon0), cy: py(lat0), r: r * sc, fill: 'none', stroke: '#c7d9cc', 'stroke-dasharray': '4 4'}, map);
    txt(map, px(lon0) + 4, py(lat0) - r * sc - 3, r + ' km', {fill: '#7a9282', 'font-size': 11});
  });
  el('polyline', {points: thames.map(p => px(p[1]).toFixed(1) + ',' + py(p[0]).toFixed(1)).join(' '), fill: 'none', stroke: '#93c5fd', 'stroke-width': 5, 'stroke-linecap': 'round', 'stroke-linejoin': 'round', opacity: .8}, map);
  txt(map, px(-0.29), py(51.452), 'River Thames', {fill: '#3b82f6', 'font-size': 11, 'font-style': 'italic'});
  el('ellipse', {cx: px(-0.163), cy: py(51.563), rx: 1.1 * sc, ry: .75 * sc, fill: '#bbf7d0', opacity: .7}, map);
  txt(map, px(-0.163) - 10, py(51.572), 'Heath', {fill: '#15803d', 'font-size': 10});
  const vals = S.map(s => val(s, mapMetric)).filter(v => v != null);
  let lo = Math.min.apply(null, vals), hi = Math.max.apply(null, vals);
  if (mapMetric === 'diff') { const a = Math.max.apply(null, [0.5].concat(vals.map(Math.abs))); lo = -a; hi = a; }
  if (mapMetric === 'rain') { lo = 0; hi = Math.max(1, hi); }
  if (!isFinite(lo)) { lo = 0; hi = 1; }
  if (hi - lo < 1) { const m = (hi + lo) / 2; lo = m - .5; hi = m + .5; }
  const off = {nw3: [12, -10, 'start'], stjames: [12, 16, 'start'], islington: [12, -6, 'start'], potters: [12, 4, 'start'], heathrow: [0, -16, 'middle'], northolt: [0, -16, 'middle']};
  S.forEach(s => {
    if (s.lat == null || s.lon == null) return;
    const v = val(s, mapMetric), x = px(s.lon), y = py(s.lat);
    const fill = v == null ? '#cbd5e1' : ramp((v - lo) / (hi - lo));
    const g = el('g', {style: 'cursor:pointer', tabindex: 0}, map);
    el('circle', {cx: x, cy: y, r: s.id === selId ? 15 : 12, fill: mapMetric === 'rain' && v != null ? (v > 0 ? '#2563eb' : '#e2e8f0') : fill, stroke: s.color, 'stroke-width': s.id === selId ? 4 : 2.5}, g);
    const o = off[s.id] || [12, 0, 'start'];
    let label = '\u2013';
    if (v != null) label = mapMetric === 'rain' ? fr(v) : (mapMetric === 'diff' ? fd(v) + '\u00b0' : f1(v) + TU);
    if (s.id === 'nw3' && mapMetric === 'diff') label = 'ref';
    txt(g, x + o[0], y + o[1], s.short, {'font-weight': 700, 'text-anchor': o[2], 'font-size': 12.5, 'paint-order': 'stroke', stroke: '#fff', 'stroke-width': 3});
    txt(g, x + o[0], y + o[1] + 14, label, {'text-anchor': o[2], 'font-size': 12, 'paint-order': 'stroke', stroke: '#fff', 'stroke-width': 3, fill: '#334155'});
    const pick = () => { selId = s.id; showPanel(s); drawMap(); };
    g.addEventListener('click', pick); g.addEventListener('keydown', e => { if (e.key === 'Enter') pick(); });
  });
  if (mapMetric !== 'rain' && vals.length) {
    for (let i = 0; i < 60; i++) el('rect', {x: 20 + i * 3, y: MH - 26, width: 3.2, height: 10, fill: ramp(i / 59)}, map);
    const u = mapMetric === 'diff' ? '\u00b0' : TU;
    const fl = mapMetric === 'diff' ? fd(lo) : f1(lo), fh = mapMetric === 'diff' ? fd(hi) : f1(hi);
    txt(map, 20, MH - 30, fl + u, {'font-size': 11});
    txt(map, 200, MH - 30, fh + u, {'font-size': 11, 'text-anchor': 'end'});
  }
}
function showPanel(s){
  const d = (s.id !== 'nw3' && s.ok && s.temp != null && nw3 && nw3.temp != null) ? s.temp - nw3.temp : null;
  const rows = [['Temperature', s.temp == null ? '\u2013' : f1(s.temp) + ' ' + TU], ['Today lo\u2013hi', (s.lo == null && s.hi == null) ? '\u2013' : f1(s.lo) + ' \u2013 ' + f1(s.hi) + ' ' + TU],
    ['Rain today', s.rain == null ? '\u2013' : fr(s.rain)], ['vs Hampstead', d == null ? '\u2013' : fd(d) + '\u00b0']];
  if (s.wind != null) rows.push(['Wind', Math.round(s.wind * D.wMul) + ' ' + D.wUnit]);
  if (s.hum != null) rows.push(['Humidity', s.hum + '%']);
  rows.push(['Height', s.elev == null ? '\u2013' : Math.round(s.elev) + ' m'], ['Distance', s.id === 'nw3' ? '\u2013' : s.dist.toFixed(1) + ' km ' + s.bearing], ['Observed', s.age || '\u2013']);
  const esc = t => String(t).replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
  panel.innerHTML = '<h3><span class="nb-dot" style="background:' + s.color + '"></span>' + esc(s.name) + '</h3><p style="margin:0 0 6px;color:#4b5a4f">' + esc(s.setting) + '</p><table>' +
    rows.map(r => '<tr><td>' + r[0] + '</td><td>' + r[1] + '</td></tr>').join('') + '</table>' + (s.ok ? '' : '<p style="color:#b45309">No recent data.</p>');
}
document.querySelectorAll('#nb-map-tabs .nb-tab').forEach(b => b.addEventListener('click', () => {
  document.querySelectorAll('#nb-map-tabs .nb-tab').forEach(x => x.classList.toggle('on', x === b)); mapMetric = b.dataset.m; drawMap();
}));
drawMap();
// ---------- UHI ----------
const uhi = document.getElementById('nb-uhi'), bars = document.getElementById('nb-uhi-bars'), uhiText = document.getElementById('nb-uhi-text');
const LAPSE = 0.0065;
function drawUhi(m){
  uhi.innerHTML = ''; const W2 = 520, H2 = 300, L = 46, R = 14, T = 14, B = 40;
  const pts = S.filter(s => s.ok && s[m] != null && s.elev != null).map(s => ({s, e: s.elev, t: s[m]}));
  const ref = pts.find(p => p.s.id === 'nw3');
  if (!ref || pts.length < 2) { txt(uhi, 20, 40, 'Not enough data for this view yet.'); bars.innerHTML = ''; uhiText.textContent = ''; return; }
  const exp = e => ref.t + LAPSE * (ref.e - e);
  const ts = pts.map(p => p.t).concat([exp(0), exp(120)]);
  let tlo = Math.floor(Math.min.apply(null, ts) - .5), thi = Math.ceil(Math.max.apply(null, ts) + .5);
  const X = e => L + (e / 120) * (W2 - L - R), Y = t => T + (thi - t) / (thi - tlo) * (H2 - T - B);
  for (let t = tlo; t <= thi; t++) { el('line', {x1: L, x2: W2 - R, y1: Y(t), y2: Y(t), stroke: '#e5eee7'}, uhi); txt(uhi, L - 6, Y(t) + 4, Math.round(tc(t)) + '\u00b0', {'text-anchor': 'end', 'font-size': 11, fill: '#64748b'}); }
  [0, 20, 40, 60, 80, 100, 120].forEach(e => txt(uhi, X(e), H2 - B + 16, e + ' m', {'text-anchor': 'middle', 'font-size': 11, fill: '#64748b'}));
  txt(uhi, (L + W2 - R) / 2, H2 - 6, 'Station height above sea level', {'text-anchor': 'middle', 'font-size': 11, fill: '#475569'});
  el('line', {x1: X(0), y1: Y(exp(0)), x2: X(120), y2: Y(exp(120)), stroke: '#0B6121', 'stroke-dasharray': '6 4', 'stroke-width': 1.5}, uhi);
  pts.forEach(p => {
    el('line', {x1: X(p.e), x2: X(p.e), y1: Y(exp(p.e)), y2: Y(p.t), stroke: p.s.color, opacity: .5}, uhi);
    el('circle', {cx: X(p.e), cy: Y(p.t), r: 6.5, fill: p.s.color, stroke: '#fff', 'stroke-width': 1.5}, uhi);
    txt(uhi, X(p.e) + 8, Y(p.t) - 6, p.s.short, {'font-size': 11, 'paint-order': 'stroke', stroke: '#fff', 'stroke-width': 3});
  });
  const ex = pts.filter(p => p.s.id !== 'nw3').map(p => ({s: p.s, x: p.t - exp(p.e)})).sort((a, b) => b.x - a.x);
  const mx = Math.max.apply(null, [1].concat(ex.map(e => Math.abs(e.x))));
  bars.innerHTML = '<div style="font-weight:600;font-size:0.85rem;margin-bottom:4px">Warmer (+) or cooler (\u2212) than altitude alone predicts</div>' + ex.map(e => {
    const w = Math.abs(e.x) / mx * 50, left = e.x >= 0 ? 50 : 50 - w;
    return '<div class="row"><span><span class="nb-dot" style="background:' + e.s.color + '"></span>' + e.s.short + '</span><span class="trk"><span class="mid"></span><span class="fill" style="left:' + left + '%;width:' + w + '%;background:' + (e.x >= 0 ? '#f87171' : '#60a5fa') + '"></span></span><b style="text-align:right">' + fd(e.x) + '\u00b0</b></div>';
  }).join('');
  const sj = ex.find(e => e.s.id === 'stjames');
  const label = m === 'lo' ? 'today\u2019s lows' : (m === 'hi' ? 'today\u2019s highs' : 'current readings');
  uhiText.textContent = sj ? ('Using ' + label + ', St James\u2019s Park is ' + Math.abs(r1(td(sj.x))).toFixed(1) + ' ' + TU + ' ' + (sj.x >= 0 ? 'warmer' : 'cooler') + ' than its 5 m height alone would explain. ' +
    (m === 'lo' ? 'Night-time lows usually show the urban heat island most clearly.' : 'Try \u201cToday\u2019s low\u201d: the heat island usually shows most clearly at night.')) : '';
}
document.querySelectorAll('#nb-uhi-tabs .nb-tab').forEach(b => b.addEventListener('click', () => {
  document.querySelectorAll('#nb-uhi-tabs .nb-tab').forEach(x => x.classList.toggle('on', x === b)); drawUhi(b.dataset.m);
}));
drawUhi('temp');
// ---------- history ----------
const H = D.hist, hsvg = document.getElementById('nb-hist'), dsvg = document.getElementById('nb-diff'), tip = document.getElementById('nb-tip'), chips = document.getElementById('nb-chips'), sel = document.getElementById('nb-diff-sel');
const ids = S.map(s => s.id).filter(id => H.some(r => r[id] != null));
const on = {}; ids.forEach(id => on[id] = true);
chips.innerHTML = ids.map(id => '<span class="nb-chip" data-id="' + id + '"><span class="nb-dot" style="background:' + byId[id].color + '"></span>' + byId[id].short + '</span>').join('');
chips.querySelectorAll('.nb-chip').forEach(c => c.addEventListener('click', () => { on[c.dataset.id] = !on[c.dataset.id]; c.classList.toggle('off', !on[c.dataset.id]); drawHist(); }));
const others = ids.filter(id => id !== 'nw3');
sel.innerHTML = others.map(id => '<option value="' + id + '">' + byId[id].short + '</option>').join('');
const defDiff = others.includes('stjames') && H.filter(r => r.stjames != null).length >= 3 ? 'stjames' : (others.includes('islington') ? 'islington' : others[0]);
if (defDiff) sel.value = defDiff;
sel.addEventListener('change', drawDiff);
const t0 = H.length ? H[0].ts : 0, t1 = H.length ? H[H.length - 1].ts : 1;
const hm = ts => { const d = new Date(ts * 1000); return d.toLocaleString('en-GB', {timeZone: 'Europe/London', weekday: 'short', hour: '2-digit', minute: '2-digit'}); };
function axes(svg, W3, H3, L, R, T, B, lo, hi, step, diff){
  const X = ts => L + (ts - t0) / Math.max(1, t1 - t0) * (W3 - L - R), Y = v => T + (hi - v) / (hi - lo) * (H3 - T - B);
  for (let v = Math.ceil(lo / step) * step; v <= hi + 1e-9; v += step) {
    el('line', {x1: L, x2: W3 - R, y1: Y(v), y2: Y(v), stroke: Math.abs(v) < 1e-9 && diff ? '#94a3b8' : '#e5eee7'}, svg);
    const lab = diff ? ((td(v) > 0 ? '+' : '') + r1(td(v)) + '\u00b0') : (r1(tc(v)) + '\u00b0');
    txt(svg, L - 6, Y(v) + 4, lab, {'text-anchor': 'end', 'font-size': 11, fill: '#64748b'});
  }
  for (let ts = Math.ceil(t0 / 21600) * 21600; ts <= t1; ts += 21600) {
    el('line', {x1: X(ts), x2: X(ts), y1: T, y2: H3 - B, stroke: '#f1f5f3'}, svg);
    const lbl = new Date(ts * 1000).toLocaleString('en-GB', {timeZone: 'Europe/London', hour: '2-digit', minute: '2-digit'});
    txt(svg, X(ts), H3 - B + 15, lbl === '00:00' ? new Date(ts * 1000).toLocaleDateString('en-GB', {timeZone: 'Europe/London', weekday: 'short', day: 'numeric'}) : lbl, {'text-anchor': 'middle', 'font-size': 10.5, fill: lbl === '00:00' ? '#0B6121' : '#64748b', 'font-weight': lbl === '00:00' ? 700 : 400});
  }
  return {X, Y};
}
function path(svg, X, Y, pts, color, wdt){
  let d = '', prev = null;
  pts.forEach(p => { d += (prev && p.ts - prev.ts < 1800 ? 'L' : 'M') + X(p.ts).toFixed(1) + ',' + Y(p.v).toFixed(1); prev = p; });
  if (d) el('path', {d, fill: 'none', stroke: color, 'stroke-width': wdt || 1.8, 'stroke-linejoin': 'round'}, svg);
}
function hover(svg, X, W3, L, R, fmt){
  const r = el('rect', {x: L, y: 0, width: W3 - L - R, height: 1000, fill: 'transparent'}, svg);
  const line = el('line', {x1: 0, x2: 0, y1: 0, y2: 1000, stroke: '#334155', 'stroke-dasharray': '3 3', visibility: 'hidden'}, svg);
  const move = ev => {
    const bb = svg.getBoundingClientRect(), cx = (ev.touches ? ev.touches[0].clientX : ev.clientX);
    const vx = (cx - bb.left) / bb.width * W3, ts = t0 + (vx - L) / (W3 - L - R) * (t1 - t0);
    let best = H[0], bd = Infinity; H.forEach(rw => { const d = Math.abs(rw.ts - ts); if (d < bd) { bd = d; best = rw; } });
    if (!best) return;
    line.setAttribute('x1', X(best.ts)); line.setAttribute('x2', X(best.ts)); line.setAttribute('visibility', 'visible');
    tip.innerHTML = fmt(best); tip.style.display = 'block';
    const sec = svg.parentNode.getBoundingClientRect();
    let left = cx - sec.left + 12; if (left > sec.width - 190) left = cx - sec.left - 190;
    tip.style.left = Math.max(4, left) + 'px'; tip.style.top = (bb.top - sec.top + 10) + 'px';
  };
  r.addEventListener('mousemove', move); r.addEventListener('touchstart', move, {passive: true}); r.addEventListener('touchmove', move, {passive: true});
  r.addEventListener('mouseleave', () => { tip.style.display = 'none'; line.setAttribute('visibility', 'hidden'); });
}
function drawHist(){
  hsvg.innerHTML = ''; if (H.length < 2) { txt(hsvg, 20, 40, 'History is still building; lines appear as snapshots are recorded.'); return; }
  const vs = []; H.forEach(r => ids.forEach(id => { if (on[id] && r[id] != null) vs.push(r[id]); }));
  if (!vs.length) return;
  const lo = Math.floor(Math.min.apply(null, vs)) - 1, hi = Math.ceil(Math.max.apply(null, vs)) + 1;
  const {X, Y} = axes(hsvg, 880, 260, 40, 12, 10, 28, lo, hi, (hi - lo) > 12 ? 2 : 1, false);
  ids.forEach(id => { if (on[id]) path(hsvg, X, Y, H.filter(r => r[id] != null).map(r => ({ts: r.ts, v: r[id]})), byId[id].color, id === 'nw3' ? 2.6 : 1.7); });
  hover(hsvg, X, 880, 40, 12, r => '<b>' + hm(r.ts) + '</b><br>' + ids.filter(id => on[id] && r[id] != null).map(id => '<span class="nb-dot" style="background:' + byId[id].color + '"></span>' + byId[id].short + ': ' + f1(r[id]) + ' ' + TU).join('<br>'));
}
function drawDiff(){
  dsvg.innerHTML = ''; const id = sel.value; if (!id) { txt(dsvg, 20, 40, 'History is still building.'); return; }
  const pts = H.filter(r => r.nw3 != null && r[id] != null).map(r => ({ts: r.ts, v: r.nw3 - r[id]}));
  if (pts.length < 3) { txt(dsvg, 20, 40, 'Not enough overlapping data yet for ' + byId[id].short + '.'); return; }
  const a = Math.max(1, Math.ceil(Math.max.apply(null, pts.map(p => Math.abs(p.v)))));
  const {X, Y} = axes(dsvg, 880, 170, 40, 12, 8, 26, -a, a, a > 3 ? 1 : 0.5, true);
  let dp = '', dn = '';
  pts.forEach((p, i) => { const s = (i ? 'L' : 'M') + X(p.ts).toFixed(1) + ','; dp += s + Y(Math.max(0, p.v)).toFixed(1); dn += s + Y(Math.min(0, p.v)).toFixed(1); });
  const base = 'L' + X(pts[pts.length - 1].ts).toFixed(1) + ',' + Y(0).toFixed(1) + 'L' + X(pts[0].ts).toFixed(1) + ',' + Y(0).toFixed(1) + 'Z';
  el('path', {d: dp + base, fill: '#fca5a5', opacity: .55}, dsvg); el('path', {d: dn + base, fill: '#93c5fd', opacity: .6}, dsvg);
  path(dsvg, X, Y, pts, '#334155', 1.4);
  const mean = pts.reduce((s, p) => s + p.v, 0) / pts.length;
  txt(dsvg, 878, 20, 'mean ' + fd(mean) + '\u00b0', {'text-anchor': 'end', 'font-size': 12, 'font-weight': 700, fill: '#334155'});
  hover(dsvg, X, 880, 40, 12, r => '<b>' + hm(r.ts) + '</b><br>Hampstead ' + f1(r.nw3) + ' ' + TU + '<br>' + byId[id].short + ' ' + f1(r[id]) + ' ' + TU + (r.nw3 != null && r[id] != null ? '<br>Difference ' + fd(r.nw3 - r[id]) + '\u00b0' : ''));
}
drawHist(); drawDiff();
})();
</script>
<?php Page::End(); ?>
