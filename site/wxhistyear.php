<?php
require "Page.php";
require "Report.php";
require_once __DIR__ . '/AnnualReport.php';
Page::init([
	"fileNum" => 87,
	"title" => "Annual Reports",
	"description" => "Historical annual weather charts and summaries for Hampstead, London (NW3).",
	"isSubFile" => true,
	"needValcolStyle" => true,
]);
Page::Start();
Charts::assets();

$yproc = isset($_GET['year']) ? intval($_GET['year']) : (int)Date::$yr_yest;
$toofar = ($yproc < 2009 || $yproc > (int)Date::$dyear);
if ($toofar) { $yproc = (int)Date::$dyear; }
?>

<h1>Annual Report for <?php echo $yproc; ?></h1>
<?php
// Year navigation
$cond1 = $yproc > 2009 && $yproc <= ((int)Date::$dyear + 1);
$cond2 = $yproc > 2007 && $yproc < (int)Date::$dyear;
echo '<table class="report-nav-table"><tr><td align="left">';
if ($cond1) { echo '<a href="/wxhistyear.php?year=' . ($yproc - 1) . '" title="Previous year">&lt;&lt;Previous Year</a>'; } else { echo '&lt;&lt;Previous Year'; }
echo '</td><td align="center"><b>Select Year:</b>&nbsp;<form method="get" action=""><select name="year" onchange="this.form.submit()">';
for ($i = 2009; $i <= (int)Date::$dyear; $i++) {
	echo '<option value="' . $i . '"' . ($yproc == $i ? ' selected="selected"' : '') . '>' . $i . '</option>';
}
echo '</select></form></td><td align="right">';
if ($cond2) { echo '<a href="/wxhistyear.php?year=' . ($yproc + 1) . '" title="Next year">Next Year&gt;&gt;</a>'; } else { echo 'Next Year&gt;&gt;'; }
echo '</td></tr></table>';

// Old repyear.php#report-YYYY links arrive here: open that year's report.
echo '<script>(function(){var m=/^#report-(\d{4})$/.exec(location.hash);'
	. 'if(m&&+m[1]!==' . $yproc . '&&+m[1]>=2009&&+m[1]<=' . (int)Date::$dyear . '){location.replace("/wxhistyear.php?year="+m[1]+location.hash);}})();</script>';

$annual = new AnnualReport($yproc);
$manualParts = AnnualReport::parseManualReport($yproc);

if ($annual->hasData()) {
	// 1 & 2. Main summary cards with percentile gauges + Sun >25% possible
	echo '<h2 id="summary">Summary</h2>';
	if ($annual->partial) {
		echo '<p class="ar-note">1 Jan to ' . date('j M', Date::mkdate($annual->endM, $annual->endD, $yproc)) . ' ' . $yproc . '.</p>';
	}
	echo $annual->cardsHtml();

	// 3. The year at a glance (temp & rain, daily wind & gusts, daily sunshine, cumulative rain race, running mean temp race)
	echo '<h2 id="visuals">The year at a glance</h2>';
	echo $annual->yearAtAGlanceHtml();

	// 4. Monthly breakdown with inline bars for temp anomaly, rain % of avg, and sun % of avg
	echo '<h2 id="monthly-breakdown">Monthly breakdown</h2>';
	echo $annual->breakdownHtml();
	echo '<p class="ar-note">Anomalies and percentages are against the 1991&ndash;2020 normal.</p>';

	// 5. Records & longest spells, followed by Standout days cards
	echo '<h2 id="records">Records &amp; longest spells</h2>';
	echo $annual->recordsAndSpellsHtml();

	echo '<h2 id="standout-days">Standout days</h2>';
	echo $annual->standoutDaysHtml();

	// 6. How this year stacks up against every year
	echo '<h2 id="compare">How ' . $yproc . ' stacks up against every year</h2>';
	echo $annual->compareYearsHtml();
}

// 7. Written summary: manual report if it exists, otherwise automated Recap
if ($manualParts !== null && $manualParts['written'] !== '') {
	echo '<section class="ar-manual" id="annual-report">';
	echo $manualParts['written'];
	echo '</section>';
} else {
	require_once __DIR__ . '/Recap.php';
	echo Recap::yearSection($yproc);
}

// 8. Monthly charts collapsed into one chart with a selector
echo '<h2 id="monthly-charts">Monthly charts</h2>';
echo $annual->monthlyChartSelectorHtml();

// 9. Key averages and extremes omitted

// 10. Website stats as is (when present in the year's report)
if ($manualParts !== null && $manualParts['website_stats'] !== '') {
	echo '<section class="ar-manual ar-webstats" id="website-stats">';
	echo $manualParts['website_stats'];
	echo '</section>';
}

// 11. Webcam timelapse as is (when present in the year's report)
if ($manualParts !== null && $manualParts['timelapse'] !== '') {
	echo '<section class="ar-manual ar-timelapse" id="webcam-timelapse">';
	echo $manualParts['timelapse'];
	echo '</section>';
}

if ($annual->hasData()) {
	echo '<script>window.NW3_ANNUAL_DATA=' . nw3_json_encode($annual->chartPayload()) . ';</script>' . "
";
}
echo '<script src="/ar-charts.js?20261227a"></script>' . "
";

Page::End();
