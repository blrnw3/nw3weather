/* Interactive charts & selectors for wxhistyear.php (Annual Report) */
(function () {
	'use strict';

	var DATA = window.NW3_ANNUAL_DATA;
	var MONTH_STARTS = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
	var MONTH_LBLS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

	function esc(s) {
		return String(s).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}
	function fmtD(d) {
		return d.d + ' ' + MONTH_LBLS[d.m - 1] + ' ' + DATA.reqY;
	}
	function dayUrl(d) {
		return '/wxhistday.php?year=' + DATA.reqY + '&month=' + d.m + '&day=' + d.d;
	}

	if (DATA) {
		var DAYS = DATA.days || [];
		var CLIM = DATA.clim || [];
		var TRACKS = DATA.tracks || [];
		var COMPARE = DATA.compare || [];
		var REQ_Y = DATA.reqY;
		var U = DATA.units || { T: '°C', R: 'mm', W: 'mph', gale: 30 };

		var wrap = document.getElementById('ar-chart-wrap');
		var leg = document.getElementById('ar-chart-legend');
		var cap = document.getElementById('ar-chart-cap');
		var tip = document.getElementById('ar-tip');

		function showTip(ev, html) {
			if (!tip) return;
			tip.innerHTML = html;
			tip.style.display = 'block';
			var tw = tip.offsetWidth || 200;
			var th = tip.offsetHeight || 80;
			var x = ev.clientX + 14;
			var y = ev.clientY - th - 10;
			if (x + tw > window.innerWidth - 10) x = ev.clientX - tw - 14;
			if (y < 10) y = ev.clientY + 14;
			tip.style.left = Math.max(8, x) + 'px';
			tip.style.top = Math.max(8, y) + 'px';
		}
		function hideTip() {
			if (tip) tip.style.display = 'none';
		}

		function bindDailyHover(svgEl, ml, pw, onHit) {
			if (!svgEl || !DAYS.length) return;
			var xline = svgEl.querySelector('#ar-xline');
			function nearest(ev) {
				var rect = svgEl.getBoundingClientRect();
				var sx = ((ev.clientX - rect.left) / rect.width) * 900;
				var doy = Math.round(((sx - ml) / pw) * 365);
				var best = null, bd = 999;
				for (var i = 0; i < DAYS.length; i++) {
					var dist = Math.abs(DAYS[i].doy - doy);
					if (dist < bd) { bd = dist; best = DAYS[i]; }
				}
				return (bd <= 5) ? best : null;
			}
			svgEl.addEventListener('mousemove', function (ev) {
				var r = nearest(ev);
				if (!r) {
					hideTip();
					if (xline) xline.setAttribute('visibility', 'hidden');
					return;
				}
				var x = ml + ((r.doy + 0.5) / 365) * pw;
				if (xline) {
					xline.setAttribute('x1', x.toFixed(1));
					xline.setAttribute('x2', x.toFixed(1));
					xline.setAttribute('visibility', 'visible');
				}
				showTip(ev, onHit(r));
			});
			svgEl.addEventListener('mouseleave', function () {
				hideTip();
				if (xline) xline.setAttribute('visibility', 'hidden');
			});
			svgEl.addEventListener('click', function (ev) {
				var r = nearest(ev);
				if (r) window.location.href = dayUrl(r);
			});
		}

		// 1) 365-day temp & rain
		function renderDaily() {
			var W = 900, H = 310, ml = 42, mr = 14, mt = 14, th = 192, gap = 18, rh = 56;
			var pw = W - ml - mr;
			var tMin = 99, tMax = -99, rMax = 0;
			DAYS.forEach(function (r) {
				if (r.tn !== null && r.tn < tMin) tMin = r.tn;
				if (r.tx !== null && r.tx > tMax) tMax = r.tx;
				if (r.rn !== null && r.rn > rMax) rMax = r.rn;
			});
			CLIM.forEach(function (c) {
				if (c[0] !== null && c[0] < tMin) tMin = c[0];
				if (c[2] !== null && c[2] > tMax) tMax = c[2];
			});
			if (tMin > tMax) { tMin = 0; tMax = 30; }
			tMin = Math.floor((tMin - 2) / 5) * 5;
			tMax = Math.ceil((tMax + 2) / 5) * 5;
			if (rMax <= 0) rMax = 10;
			var xOf = function (doy) { return ml + (doy / 365) * pw; };
			var yT = function (v) { return mt + th - ((v - tMin) / (tMax - tMin)) * th; };
			var rTop = mt + th + gap;
			var yR = function (v) { return rTop + rh - (Math.min(v, rMax) / rMax) * rh; };

			var svg = '<svg viewBox="0 0 ' + W + ' ' + H + '">';
			var stepT = (tMax - tMin > 45) ? 10 : 5;
			for (var v = tMin; v <= tMax; v += stepT) {
				var y = yT(v).toFixed(1);
				svg += '<line x1="' + ml + '" y1="' + y + '" x2="' + (W - mr) + '" y2="' + y + '" stroke="' + (v === 0 ? '#9ab6c8' : '#e8f0e7') + '" stroke-dasharray="' + (v === 0 ? '4,3' : '') + '"/>';
				svg += '<text x="' + (ml - 6) + '" y="' + (+y + 3.5) + '" text-anchor="end" font-size="10.5" fill="#666">' + v + '°</text>';
			}
			for (var i = 0; i < 12; i++) {
				var xm = xOf(MONTH_STARTS[i]).toFixed(1);
				svg += '<line x1="' + xm + '" y1="' + mt + '" x2="' + xm + '" y2="' + (rTop + rh) + '" stroke="#edf4ec"/>';
				svg += '<text x="' + xOf(MONTH_STARTS[i] + 15).toFixed(1) + '" y="' + (H - 4) + '" text-anchor="middle" font-size="11" fill="#555">' + MONTH_LBLS[i] + '</text>';
			}
			// Normal band p10-p90
			var pUp = [], pDn = [], pMed = [];
			for (var j = 0; j < CLIM.length; j++) {
				if (CLIM[j][0] === null || CLIM[j][2] === null) continue;
				var xc = xOf(j).toFixed(1);
				pUp.push(xc + ',' + yT(CLIM[j][2]).toFixed(1));
				pDn.unshift(xc + ',' + yT(CLIM[j][0]).toFixed(1));
				if (CLIM[j][1] !== null) pMed.push(xc + ',' + yT(CLIM[j][1]).toFixed(1));
			}
			if (pUp.length) {
				svg += '<polygon points="' + pUp.concat(pDn).join(' ') + '" fill="#dce8de" opacity="0.8"/>';
				svg += '<polyline points="' + pMed.join(' ') + '" fill="none" stroke="#8aa58e" stroke-width="1.2" stroke-dasharray="3,2"/>';
			}
			// Daily bars
			var bw = Math.max(1.5, pw / 365 - 0.35);
			for (var k = 0; k < DAYS.length; k++) {
				var d = DAYS[k];
				var xd = xOf(d.doy).toFixed(1);
				if (d.tn !== null && d.tx !== null) {
					var col = '#4f9c64';
					if (d.anC !== null) {
						if (d.anC >= 3) col = '#c0392b';
						else if (d.anC >= 1) col = '#e67e22';
						else if (d.anC <= -3) col = '#1b6ca8';
						else if (d.anC <= -1) col = '#5fa8d3';
					}
					var y1 = yT(d.tx), y2 = yT(d.tn);
					svg += '<rect x="' + xd + '" y="' + y1.toFixed(1) + '" width="' + bw.toFixed(2) + '" height="' + Math.max(1.5, y2 - y1).toFixed(1) + '" fill="' + col + '" opacity="0.9"/>';
				}
				if (d.rn !== null && d.rn > 0) {
					var yr = yR(d.rn);
					svg += '<rect x="' + xd + '" y="' + yr.toFixed(1) + '" width="' + bw.toFixed(2) + '" height="' + Math.max(1.2, rTop + rh - yr).toFixed(1) + '" fill="#0077b6" opacity="0.85"/>';
				}
			}
			svg += '<line x1="' + ml + '" y1="' + (rTop + rh) + '" x2="' + (W - mr) + '" y2="' + (rTop + rh) + '" stroke="#c8d6ca"/>';
			svg += '<text x="' + (ml - 6) + '" y="' + (rTop + 8) + '" text-anchor="end" font-size="10" fill="#0077b6">' + rMax.toFixed(U.R === 'in' ? 1 : 0) + esc(U.R) + '</text>';
			svg += '<text x="' + (ml - 6) + '" y="' + (rTop + rh) + '" text-anchor="end" font-size="9.5" fill="#777">0</text>';
			svg += '<line id="ar-xline" x1="0" y1="' + mt + '" x2="0" y2="' + (rTop + rh) + '" stroke="#05664A" stroke-width="1" stroke-dasharray="2,2" visibility="hidden"/>';
			svg += '</svg>';

			wrap.innerHTML = svg;
			leg.innerHTML = '<span><i style="background:#dce8de;border:1px solid #8aa58e"></i>Normal band (10th&ndash;90th %ile)</span>'
				+ '<span><i style="background:#c0392b"></i>Much warmer (+3&deg;C)</span>'
				+ '<span><i style="background:#e67e22"></i>Warmer</span>'
				+ '<span><i style="background:#4f9c64"></i>Near normal</span>'
				+ '<span><i style="background:#5fa8d3"></i>Cooler</span>'
				+ '<span><i style="background:#1b6ca8"></i>Much cooler (&minus;3&deg;C)</span>'
				+ '<span><i style="background:#0077b6"></i>Daily rain</span>';
			cap.textContent = 'Each vertical bar spans that day’s low to high temperature, coloured by its anomaly vs the 2009–present daily mean. Hover any day for details, or click to open that day’s report.';

			bindDailyHover(wrap.querySelector('svg'), ml, pw, function (r) {
				var anTxt = (r.an !== null) ? ' (' + (r.an >= 0 ? '+' : '') + r.an.toFixed(1) + esc(U.T) + ')' : '';
				return '<b>' + esc(fmtD(r)) + '</b><br>'
					+ 'High / Low: <b>' + (r.tx !== null ? r.tx.toFixed(1) : '–') + '</b> / <b>' + (r.tn !== null ? r.tn.toFixed(1) : '–') + esc(U.T) + '</b><br>'
					+ 'Mean: ' + (r.tm !== null ? r.tm.toFixed(1) + esc(U.T) : '–') + anTxt + '<br>'
					+ 'Rain: <b>' + (r.rn !== null ? r.rn.toFixed(U.R === 'in' ? 2 : 1) + ' ' + esc(U.R) : '–') + '</b>'
					+ (r.sn !== null ? ' &middot; Sun: <b>' + r.sn.toFixed(1) + ' h</b>' : '');
			});
		}

		// 2) Daily wind & gusts (NEW)
		function renderWind() {
			var W = 900, H = 296, ml = 44, mr = 14, mt = 24, ph = 242;
			var pw = W - ml - mr;
			var wMax = 0, anyWind = false;
			DAYS.forEach(function (r) {
				if (r.wm !== null) { anyWind = true; if (r.wm > wMax) wMax = r.wm; }
				if (r.wg !== null) { anyWind = true; if (r.wg > wMax) wMax = r.wg; }
			});
			if (!anyWind) {
				wrap.innerHTML = '<p class="ar-note">No daily wind data available for ' + REQ_Y + '.</p>';
				leg.innerHTML = ''; cap.textContent = ''; return;
			}
			var step = (wMax > 60) ? 20 : 10;
			wMax = Math.max(U.gale + step, Math.ceil((wMax + 3) / step) * step);
			var xOf = function (doy) { return ml + (doy / 365) * pw; };
			var yOf = function (v) { return mt + ph - (v / wMax) * ph; };

			var svg = '<svg viewBox="0 0 ' + W + ' ' + H + '">';
			for (var v = 0; v <= wMax; v += step) {
				var y = yOf(v).toFixed(1);
				svg += '<line x1="' + ml + '" y1="' + y + '" x2="' + (W - mr) + '" y2="' + y + '" stroke="#e8f0e7"/>';
				svg += '<text x="' + (ml - 6) + '" y="' + (+y + 3.5) + '" text-anchor="end" font-size="10.5" fill="#666">' + v + '</text>';
			}
			for (var i = 0; i < 12; i++) {
				var xm = xOf(MONTH_STARTS[i]).toFixed(1);
				svg += '<line x1="' + xm + '" y1="' + mt + '" x2="' + xm + '" y2="' + (mt + ph) + '" stroke="#edf4ec"/>';
				svg += '<text x="' + xOf(MONTH_STARTS[i] + 15).toFixed(1) + '" y="' + (H - 6) + '" text-anchor="middle" font-size="11" fill="#555">' + MONTH_LBLS[i] + '</text>';
			}
			// Gale gust threshold reference line
			if (U.gale < wMax) {
				var yg = yOf(U.gale).toFixed(1);
				svg += '<line x1="' + ml + '" y1="' + yg + '" x2="' + (W - mr) + '" y2="' + yg + '" stroke="#d97706" stroke-width="1.1" stroke-dasharray="4,3" opacity="0.8"/>';
				svg += '<text x="' + (W - mr - 4) + '" y="' + (+yg - 4) + '" text-anchor="end" font-size="10" fill="#b45309">Gusts &gt; ' + U.gale + ' ' + esc(U.W) + '</text>';
			}
			// Mean wind area + polyline
			var meanPts = [], areaPts = [];
			var baseY = yOf(0).toFixed(1);
			for (var j = 0; j < DAYS.length; j++) {
				var r = DAYS[j];
				if (r.wm === null) continue;
				var xr = xOf(r.doy + 0.5).toFixed(1);
				var yr = yOf(r.wm).toFixed(1);
				if (!areaPts.length) areaPts.push(xr + ',' + baseY);
				meanPts.push(xr + ',' + yr);
				areaPts.push(xr + ',' + yr);
			}
			if (meanPts.length > 1) {
				var lastX = meanPts[meanPts.length - 1].split(',')[0];
				areaPts.push(lastX + ',' + baseY);
				svg += '<polygon points="' + areaPts.join(' ') + '" fill="#168843" opacity="0.16"/>';
			}
			// Daily max gust stems (from mean wind up to gust max) + caps
			var bw = Math.max(1.4, pw / 365 - 0.55);
			for (var k = 0; k < DAYS.length; k++) {
				var d = DAYS[k];
				if (d.wg === null) continue;
				var xd = xOf(d.doy + 0.5);
				var yTop = yOf(d.wg);
				var yBot = (d.wm !== null) ? yOf(d.wm) : yOf(0);
				var isStrong = d.wg > U.gale;
				var isVeryStrong = d.wg >= U.gale * 1.4;
				var col = isVeryStrong ? '#c0392b' : (isStrong ? '#d97706' : '#5e9c88');
				svg += '<line x1="' + xd.toFixed(1) + '" y1="' + yBot.toFixed(1) + '" x2="' + xd.toFixed(1) + '" y2="' + yTop.toFixed(1) + '" stroke="' + col + '" stroke-width="' + (isStrong ? '1.6' : '1.1') + '" opacity="' + (isStrong ? '0.9' : '0.6') + '"/>';
				if (isStrong) {
					svg += '<circle cx="' + xd.toFixed(1) + '" cy="' + yTop.toFixed(1) + '" r="' + (isVeryStrong ? '2.6' : '2.0') + '" fill="' + col + '"/>';
				} else {
					svg += '<rect x="' + (xd - bw / 2).toFixed(1) + '" y="' + (yTop - 0.7).toFixed(1) + '" width="' + bw.toFixed(2) + '" height="1.4" fill="' + col + '" opacity="0.8"/>';
				}
			}
			if (meanPts.length > 1) {
				svg += '<polyline points="' + meanPts.join(' ') + '" fill="none" stroke="#168843" stroke-width="1.8" stroke-linejoin="round"/>';
			}
			svg += '<text x="' + (ml - 6) + '" y="11" text-anchor="end" font-size="9.5" fill="#555">' + esc(U.W) + '</text>';
			svg += '<line id="ar-xline" x1="0" y1="' + mt + '" x2="0" y2="' + (mt + ph) + '" stroke="#05664A" stroke-width="1" stroke-dasharray="2,2" visibility="hidden"/>';
			svg += '</svg>';

			wrap.innerHTML = svg;
			leg.innerHTML = '<span><i style="background:#168843"></i>Daily mean wind</span>'
				+ '<span><i style="background:#5e9c88"></i>Max gust</span>'
				+ '<span><i style="background:#d97706"></i>Gust &gt; ' + U.gale + ' ' + esc(U.W) + '</span>'
				+ '<span><i style="background:#c0392b"></i>Strong gust (&ge; ' + Math.round(U.gale * 1.4) + ' ' + esc(U.W) + ')</span>';
			cap.textContent = 'Daily mean wind speed (green curve) with vertical stems rising to each day’s maximum gust. Hover any day for values, or click to open that day’s report.';

			bindDailyHover(wrap.querySelector('svg'), ml, pw, function (r) {
				return '<b>' + esc(fmtD(r)) + '</b><br>'
					+ 'Mean wind: <b>' + (r.wm !== null ? r.wm.toFixed(1) + ' ' + esc(U.W) : '–') + '</b><br>'
					+ 'Max gust: <b>' + (r.wg !== null ? r.wg.toFixed(1) + ' ' + esc(U.W) : '–') + '</b>';
			});
		}

		// 3) Daily sunshine (NEW)
		function renderSun() {
			var W = 900, H = 290, ml = 42, mr = 14, mt = 16, ph = 244;
			var pw = W - ml - mr;
			var anySun = DAYS.some(function (r) { return r.sn !== null; });
			if (!anySun) {
				wrap.innerHTML = '<p class="ar-note">No daily sunshine data available for ' + REQ_Y + '.</p>';
				leg.innerHTML = ''; cap.textContent = ''; return;
			}
			var sMax = 16;
			DAYS.forEach(function (r) {
				if (r.ms !== null && r.ms > sMax) sMax = Math.ceil(r.ms);
				if (r.sn !== null && r.sn > sMax) sMax = Math.ceil(r.sn);
			});
			sMax = Math.ceil(sMax / 2) * 2;
			var xOf = function (doy) { return ml + (doy / 365) * pw; };
			var yOf = function (v) { return mt + ph - (v / sMax) * ph; };

			var svg = '<svg viewBox="0 0 ' + W + ' ' + H + '">';
			for (var v = 0; v <= sMax; v += 2) {
				var y = yOf(v).toFixed(1);
				svg += '<line x1="' + ml + '" y1="' + y + '" x2="' + (W - mr) + '" y2="' + y + '" stroke="#e8f0e7"/>';
				svg += '<text x="' + (ml - 6) + '" y="' + (+y + 3.5) + '" text-anchor="end" font-size="10.5" fill="#666">' + v + 'h</text>';
			}
			for (var i = 0; i < 12; i++) {
				var xm = xOf(MONTH_STARTS[i]).toFixed(1);
				svg += '<line x1="' + xm + '" y1="' + mt + '" x2="' + xm + '" y2="' + (mt + ph) + '" stroke="#edf4ec"/>';
				svg += '<text x="' + xOf(MONTH_STARTS[i] + 15).toFixed(1) + '" y="' + (H - 6) + '" text-anchor="middle" font-size="11" fill="#555">' + MONTH_LBLS[i] + '</text>';
			}
			// Max possible daylight envelope + 25% possible curve
			var envPts = [], envPoly = [], q25Pts = [];
			var baseY = yOf(0).toFixed(1);
			for (var j = 0; j < DAYS.length; j++) {
				var r = DAYS[j];
				if (r.ms === null) continue;
				var xr = xOf(r.doy + 0.5).toFixed(1);
				var yr = yOf(r.ms).toFixed(1);
				if (!envPoly.length) envPoly.push(xr + ',' + baseY);
				envPts.push(xr + ',' + yr);
				envPoly.push(xr + ',' + yr);
				q25Pts.push(xr + ',' + yOf(r.ms * 0.25).toFixed(1));
			}
			if (envPts.length > 1) {
				envPoly.push(envPts[envPts.length - 1].split(',')[0] + ',' + baseY);
				svg += '<polygon points="' + envPoly.join(' ') + '" fill="#fef6dc" opacity="0.85"/>';
				svg += '<polyline points="' + envPts.join(' ') + '" fill="none" stroke="#d8b962" stroke-width="1.2"/>';
				svg += '<polyline points="' + q25Pts.join(' ') + '" fill="none" stroke="#b99c4a" stroke-width="1" stroke-dasharray="3,3" opacity="0.75"/>';
			}
			// Daily sunshine bars coloured by % of possible
			var bw = Math.max(1.5, pw / 365 - 0.35);
			for (var k = 0; k < DAYS.length; k++) {
				var d = DAYS[k];
				if (d.sn === null) continue;
				var xd = xOf(d.doy).toFixed(1);
				if (d.sn <= 0) {
					svg += '<rect x="' + xd + '" y="' + (yOf(0) - 2).toFixed(1) + '" width="' + bw.toFixed(2) + '" height="2" fill="#b8c4bc" opacity="0.75"/>';
					continue;
				}
				var pct = (d.ms && d.ms > 0) ? (d.sn / d.ms) : 0.5;
				var col = pct >= 0.70 ? '#d98200' : (pct >= 0.25 ? '#eab308' : '#b7c4a0');
				var yt = yOf(d.sn);
				svg += '<rect x="' + xd + '" y="' + yt.toFixed(1) + '" width="' + bw.toFixed(2) + '" height="' + Math.max(1.5, yOf(0) - yt).toFixed(1) + '" fill="' + col + '" opacity="0.92"/>';
			}
			svg += '<line id="ar-xline" x1="0" y1="' + mt + '" x2="0" y2="' + (mt + ph) + '" stroke="#05664A" stroke-width="1" stroke-dasharray="2,2" visibility="hidden"/>';
			svg += '</svg>';

			wrap.innerHTML = svg;
			leg.innerHTML = '<span><i style="background:#fef6dc;border:1px solid #d8b962"></i>Max possible daylight</span>'
				+ '<span><i style="background:#d98200"></i>&ge;70% of possible</span>'
				+ '<span><i style="background:#eab308"></i>25&ndash;70% of possible</span>'
				+ '<span><i style="background:#b7c4a0"></i>&lt;25% of possible</span>'
				+ '<span><i style="background:#b8c4bc"></i>Sunless</span>';
			cap.textContent = 'Daily bright sunshine hours against Hampstead’s astronomical maximum possible daylight (shaded) and the 25% threshold (dashed). Hover any day for details, or click to open that day’s report.';

			bindDailyHover(wrap.querySelector('svg'), ml, pw, function (r) {
				var pctTxt = (r.sn !== null && r.ms && r.ms > 0) ? ' (' + Math.round(100 * r.sn / r.ms) + '% of ' + r.ms.toFixed(1) + 'h max)' : '';
				return '<b>' + esc(fmtD(r)) + '</b><br>'
					+ 'Sunshine: <b>' + (r.sn !== null ? r.sn.toFixed(1) + ' h' : '–') + '</b>' + pctTxt;
			});
		}

		// 4 & 5) Cumulative rainfall race & Running mean temp race
		function renderRace(kind) {
			var W = 900, H = 290, ml = 46, mr = 48, mt = 14, ph = 246;
			var pw = W - ml - mr;
			var vMin = 1e9, vMax = -1e9;
			var hiY = null, loY = null;
			for (var i = 0; i < TRACKS.length; i++) {
				var tr = TRACKS[i];
				var pts = tr[kind];
				if (!pts || !pts.length) continue;
				for (var j = 0; j < pts.length; j++) {
					if (pts[j][1] < vMin) vMin = pts[j][1];
					if (pts[j][1] > vMax) vMax = pts[j][1];
				}
				var last = pts[pts.length - 1];
				if (last[0] > 300) {
					if (!hiY || last[1] > hiY.v) hiY = { y: tr.y, v: last[1], doy: last[0] };
					if (!loY || last[1] < loY.v) loY = { y: tr.y, v: last[1], doy: last[0] };
				}
			}
			if (kind === 'rain') {
				var rStep = (U.R === 'in') ? 5 : (vMax > 800 ? 200 : 100);
				vMax = Math.ceil(vMax / rStep) * rStep;
				vMin = 0;
			} else {
				vMin = Math.floor(vMin - 0.5);
				vMax = Math.ceil(vMax + 0.5);
			}
			var xOf = function (doy) { return ml + (doy / 365) * pw; };
			var yOf = function (v) { return mt + ph - ((v - vMin) / Math.max(0.01, vMax - vMin)) * ph; };

			var svg = '<svg viewBox="0 0 ' + W + ' ' + H + '">';
			var step = kind === 'rain' ? ((U.R === 'in') ? 5 : (vMax > 800 ? 200 : 100)) : ((vMax - vMin > 16) ? 4 : 2);
			for (var v = Math.ceil(vMin / step) * step; v <= vMax; v += step) {
				var y = yOf(v).toFixed(1);
				svg += '<line x1="' + ml + '" y1="' + y + '" x2="' + (W - mr) + '" y2="' + y + '" stroke="#e8f0e7"/>';
				svg += '<text x="' + (ml - 6) + '" y="' + (+y + 3.5) + '" text-anchor="end" font-size="10.5" fill="#666">' + v + (kind === 'rain' ? '' : '°') + '</text>';
			}
			for (var m = 0; m < 12; m++) {
				var xm = xOf(MONTH_STARTS[m]).toFixed(1);
				svg += '<line x1="' + xm + '" y1="' + mt + '" x2="' + xm + '" y2="' + (mt + ph) + '" stroke="#edf4ec"/>';
				svg += '<text x="' + xOf(MONTH_STARTS[m] + 15).toFixed(1) + '" y="' + (H - 6) + '" text-anchor="middle" font-size="11" fill="#555">' + MONTH_LBLS[m] + '</text>';
			}
			var selTrack = null;
			for (var k = 0; k < TRACKS.length; k++) {
				var trk = TRACKS[k];
				if (trk.y === REQ_Y) { selTrack = trk; continue; }
				var p = trk[kind];
				if (!p || p.length < 2) continue;
				var isExt = (hiY && trk.y === hiY.y) || (loY && trk.y === loY.y);
				var dStr = p.map(function (pt) { return xOf(pt[0]).toFixed(1) + ',' + yOf(pt[1]).toFixed(1); }).join(' ');
				svg += '<polyline class="race-ln" data-y="' + trk.y + '" points="' + dStr + '" fill="none" stroke="' + (isExt ? '#7f998a' : '#c5d6c9') + '" stroke-width="' + (isExt ? '1.6' : '1.1') + '" opacity="' + (isExt ? '0.9' : '0.7') + '"/>';
			}
			if (hiY && hiY.y !== REQ_Y) svg += '<text x="' + (W - mr + 4) + '" y="' + (yOf(hiY.v) + 3).toFixed(1) + '" font-size="10.5" fill="#556">' + hiY.y + '</text>';
			if (loY && loY.y !== REQ_Y) svg += '<text x="' + (W - mr + 4) + '" y="' + (yOf(loY.v) + 3).toFixed(1) + '" font-size="10.5" fill="#556">' + loY.y + '</text>';
			if (selTrack && selTrack[kind] && selTrack[kind].length > 1) {
				var sp = selTrack[kind];
				var sCol = (kind === 'rain') ? '#0077b6' : '#d94e28';
				var sd = sp.map(function (pt) { return xOf(pt[0]).toFixed(1) + ',' + yOf(pt[1]).toFixed(1); }).join(' ');
				var sLast = sp[sp.length - 1];
				svg += '<polyline points="' + sd + '" fill="none" stroke="' + sCol + '" stroke-width="2.8"/>';
				svg += '<circle cx="' + xOf(sLast[0]).toFixed(1) + '" cy="' + yOf(sLast[1]).toFixed(1) + '" r="4" fill="' + sCol + '" stroke="#fff" stroke-width="1.5"/>';
				svg += '<text x="' + (xOf(sLast[0]) + 6).toFixed(1) + '" y="' + (yOf(sLast[1]) + 4).toFixed(1) + '" font-size="11.5" font-weight="700" fill="' + sCol + '">' + REQ_Y + '</text>';
			}
			svg += '</svg>';
			wrap.innerHTML = svg;

			if (kind === 'rain') {
				leg.innerHTML = '<span><i style="background:#0077b6"></i>' + REQ_Y + '</span>'
					+ '<span><i style="background:#7f998a"></i>Wettest (' + (hiY ? hiY.y : '–') + ') &amp; driest (' + (loY ? loY.y : '–') + ')</span>'
					+ '<span><i style="background:#c5d6c9"></i>Other years since 2009</span>';
				cap.textContent = 'Cumulative rainfall (' + U.R + ') from 1 Jan through the year, showing how ' + REQ_Y + ' tracks against every other year on record.';
			} else {
				leg.innerHTML = '<span><i style="background:#d94e28"></i>' + REQ_Y + '</span>'
					+ '<span><i style="background:#7f998a"></i>Warmest (' + (hiY ? hiY.y : '–') + ') &amp; coolest (' + (loY ? loY.y : '–') + ')</span>'
					+ '<span><i style="background:#c5d6c9"></i>Other years since 2009</span>';
				cap.textContent = 'Running year-to-date mean temperature (' + U.T + ') from 1 Jan through the year across every year since 2009.';
			}

			var svgEl = wrap.querySelector('svg');
			if (svgEl) {
				svgEl.querySelectorAll('.race-ln').forEach(function (el) {
					el.style.cursor = 'pointer';
					el.addEventListener('mousemove', function (ev) {
						var y = +el.dataset.y;
						var trk = null;
						for (var t = 0; t < TRACKS.length; t++) { if (TRACKS[t].y === y) { trk = TRACKS[t]; break; } }
						if (!trk || !trk[kind].length) return;
						var end = trk[kind][trk[kind].length - 1];
						var valStr = (kind === 'rain')
							? end[1].toFixed(U.R === 'in' ? 1 : 0) + ' ' + esc(U.R)
							: end[1].toFixed(2) + esc(U.T);
						showTip(ev, '<b>' + y + '</b><br>' + (kind === 'rain' ? 'Total: ' : 'Year mean: ') + '<b>' + valStr + '</b>');
					});
					el.addEventListener('mouseleave', hideTip);
					el.addEventListener('click', function () { window.location.href = '/wxhistyear.php?year=' + el.dataset.y; });
				});
			}
		}

		// Tab wiring for "The year at a glance"
		var glanceTabs = document.querySelectorAll('#ar-glance-tabs .ar-tab-btn');
		glanceTabs.forEach(function (btn) {
			btn.addEventListener('click', function () {
				glanceTabs.forEach(function (b) { b.classList.remove('active'); b.setAttribute('aria-selected', 'false'); });
				btn.classList.add('active');
				btn.setAttribute('aria-selected', 'true');
				var c = btn.dataset.chart;
				if (c === 'daily') renderDaily();
				else if (c === 'wind') renderWind();
				else if (c === 'sun') renderSun();
				else renderRace(c);
			});
		});
		if (wrap) renderDaily();

		// Multi-year comparison bar chart
		var cmpWrap = document.getElementById('ar-cmp-bars');
		var CMP_CFG = {
			tmean:  { unit: U.T, dec: 1, col: '#d94e28', baseZero: false },
			rain:   { unit: ' ' + U.R, dec: U.R === 'in' ? 1 : 0, col: '#0077b6', baseZero: true },
			sun:    { unit: ' h', dec: 0, col: '#d68910', baseZero: true },
			frosts: { unit: '', dec: 0, col: '#2b7bb9', baseZero: true },
			hot25:  { unit: '', dec: 0, col: '#6b5b95', baseZero: true }
		};
		function renderCompare(key) {
			if (!cmpWrap) return;
			var cfg = CMP_CFG[key];
			var rows = COMPARE.filter(function (r) { return r[key] !== null && r[key] !== undefined; })
				.sort(function (a, b) { return b[key] - a[key]; });
			if (!rows.length) {
				cmpWrap.innerHTML = '<p class="ar-note">Not enough data for this metric.</p>';
				return;
			}
			var vals = rows.map(function (r) { return r[key]; });
			var vmax = Math.max.apply(null, vals);
			var vmin = cfg.baseZero ? 0 : Math.floor(Math.min.apply(null, vals) - 0.5);
			var span = Math.max(0.01, vmax - vmin);
			var html = '';
			rows.forEach(function (r, i) {
				var pct = Math.max(2, ((r[key] - vmin) / span) * 100);
				var isCur = (r.y === REQ_Y);
				html += '<a class="ar-cmp-row' + (isCur ? ' is-cur' : '') + '" href="/wxhistyear.php?year=' + r.y + '">'
					+ '<span class="ar-cmp-rk">#' + (i + 1) + '</span>'
					+ '<span class="ar-cmp-yr">' + r.y + '</span>'
					+ '<span class="ar-cmp-track"><span class="ar-cmp-fill" style="width:' + pct.toFixed(1) + '%;background:' + (isCur ? '#168843' : cfg.col) + ';opacity:' + (isCur ? '1' : '0.68') + '"></span></span>'
					+ '<span class="ar-cmp-val">' + r[key].toFixed(cfg.dec) + esc(cfg.unit) + '</span>'
					+ '</a>';
			});
			cmpWrap.innerHTML = html;
		}
		var cmpTabs = document.querySelectorAll('#ar-cmp-tabs .ar-tab-btn');
		cmpTabs.forEach(function (btn) {
			btn.addEventListener('click', function () {
				cmpTabs.forEach(function (b) { b.classList.remove('active'); });
				btn.classList.add('active');
				renderCompare(btn.dataset.m);
			});
		});
		if (cmpWrap) renderCompare('tmean');
	}

	// Collapsed monthly chart selector
	var mSel = document.getElementById('ar-mchart-sel');
	var mBox = document.getElementById('ar-mchart-box');
	var mQuick = document.querySelectorAll('.ar-mchart-quick .ar-tab-btn');
	function loadMonthlyChart(varKey, url) {
		if (!mBox || !url || typeof NW3 === 'undefined' || !NW3.histChart) return;
		mBox.style.minHeight = '320px';
		mBox.classList.add('wxchart-loading');
		if (typeof Highcharts !== 'undefined' && Highcharts.charts) {
			for (var i = 0; i < Highcharts.charts.length; i++) {
				var ch = Highcharts.charts[i];
				if (ch && ch.renderTo && ch.renderTo.id === 'ar-mchart-box') {
					ch.destroy();
					break;
				}
			}
		}
		mBox.innerHTML = '';
		NW3.histChart('ar-mchart-box', url, { height: 320, zeroMessage: true });
		mQuick.forEach(function (b) {
			b.classList.toggle('active', b.dataset.var === varKey);
		});
	}
	if (mSel && mBox) {
		mSel.addEventListener('change', function () {
			var opt = mSel.options[mSel.selectedIndex];
			if (opt) loadMonthlyChart(opt.value, opt.getAttribute('data-url'));
		});
		mQuick.forEach(function (btn) {
			btn.addEventListener('click', function () {
				var v = btn.dataset.var;
				mSel.value = v;
				var opt = mSel.options[mSel.selectedIndex];
				if (opt) loadMonthlyChart(opt.value, opt.getAttribute('data-url'));
			});
		});
		var initUrl = mBox.getAttribute('data-init-url');
		if (initUrl) {
			var runInit = function () { loadMonthlyChart(mSel.value, initUrl); };
			if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', runInit);
			else runInit();
		}
	}
})();
