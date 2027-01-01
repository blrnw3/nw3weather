<?php
//Main daily data variables
$types_original = array('tmin','tmax','tmean','hmin','hmax','hmean','pmin','pmax','pmean','wmean','wmax','gust','wdir','rain','hrmax','10max','ratemax', //16
						'dmin','dmax','dmean','nightmin','daymax','tc10max','tchrmax','hchrmax','tc10min','tchrmin','hchrmin','w10max','fmin', 'fmax', 'fmean', 'afhrs', //32
						'aqmin','aqmax','aqmean'); //35 (PM2.5 daily min/max/mean)
$types = array_flip($types_original);
$data_colours = array('#FFD750','orange','tan3','chartreuse','darkolivegreen','chartreuse3','darkorchid4','orchid1','purple','red','firebrick1','firebrick2','firebrick3',
					'royalblue','royalblue1','royalblue2','royalblue3','darkseagreen','darkslategray','darkseagreen4','peachpuff','darkgoldenrod1',
					'tan1','tan2','darkolivegreen4','darkgoldenrod2','darkgoldenrod3','darkolivegreen1','lightpink2', 'azure3', 'bisque2', 'beige', 'cadetblue4', 'darkseagreen3','sienna','rosybrown');
$data_description = array('Minimum Temperature','Maximum Temperature','Mean Temperature', //2
					'Minimum Humidity','Maximum Humidity','Mean Humidity', //5
					'Minimum Pressure','Maximum Pressure','Mean Pressure', //8
					'Mean Wind Speed','Maximum Wind Speed','Maximum Gust','Mean Wind Direction', //12
					'Rainfall','Maximum Hourly Rain','Maximum 10-min Rain','Maximum Rain Rate', //16
					'Minimum Dew Point','Maximum Dew Point','Mean Dew Point', //19
					'Night Minimum (21-09)','Day Maximum (09-21)', //21
					'Max 10m Temp Rise','Max 1hr Temp Rise','Max 1hr Hum Rise', //24
					'Max 10m Temp Fall','Max 1hr Temp Fall','Max 1hr Hum Fall', //27
					'Max 10m Wind Speed', //28
					'Minimum Feels-like', 'Maximum Feels-like', 'Mean Feels-like', //31
					'Air-frost Hrs', //32
					'Minimum PM2.5','Maximum PM2.5','Mean PM2.5'); //35
$data_unit = array(0,0,0, 4,4,4, 3,3,3, 2,2,2,5, 1,1,1,6, 0,0,0, 0,0, 0,0,4,0,0,4, 2, 0,0,0, 7, 12,12,12); //Display correct unit (C,mm,mph...) [see $std_units in unit-select]
$data_num = array(4,4,4, 0,0,0, 6,6,6, 3,3,3,3, 2,2,2,2, 0,0,0, 4,4, 4,4,0,4,4,0, 3, 4,4,4, 4, 2,2,2); //Apply correct CSS
$typeconv = array(1,1,1, 5,5,5, 3,3,3, 4,4,4,4.5, 2,2,2,2.1, 1,1,1, 1,1, 1.1,1.1,5,1.1,1.1,5, 4, 1,1,1, 9, 0,0,0); //For use in conv function
$wxtable_colr = array(0,0,0, 1,1,1, 2,2,2, 3,3,3,4, 5,5,5,6, 0,0,0, 0,0, 7,7,8,7,7,8, 3, 0,0,0, 10, 0,0,0); //For use in data-type tables to get correct ValueColour
$round_size = array(5,5,5, 10,10,10, 10,10,10, 2,5,10,20, 10,1,0.5,10, 5,5,5, 5,5, 0.5,1,5,0.5,1,5, 2, 5,5,5, 5, 5,5,5); //For intelligent auto-scale of charts
$round_sizei = array(10,10,10, 10,10,10, 0.5,0.5,0.5, 2,5,10,20, 0.5,0.1,0.05,0.5, 10,10,10, 10,10, 1,2,5,1,2,5, 2, 10,10,10, 5, 5,5,5); //Imperial version of above
$sumq = array(false,false,false, false,false,false, false,false,false, false,false,false,false, true,false,false,false, //Is quantity summable (e.g. rain total)
			false,false,false, false,false, false,false,false,false,false,false, false, false,false,false, true, false,false,false);
$anomq = array(true,true,true, false,false,false, false,false,false, true,false,false,false, true,false,false,false, //Does anomaly exist (e.g. rain)
		 	false,false,false, false,false, false,false,false,false,false,false, false, false,false,false, false, false,false,false);
$start_years = [1881,1881,1881, 2009,2009,2009, 2009,2009,2009, 1949,2009,1959,2009, 1871,2009,2009,2009,
				2009,2009,2009, 1881,1881, 2009,2009,2009,2009,2009,2009, 2009, 2009,2009,2009, 2009, 2026,2026,2026];

//Derived daily quantities
$types_derived = array('trange','hrange','prange','ratemean');
$typesx = array_flip($types_derived);
$data_coloursx = array('green','darkred','black','cyan');
$data_descriptionx = array('Temperature Range', 'Humidity Range', 'Pressure Range', 'Mean Rain Rate');
$data_unitx = array(0,4,3,6);
$data_numx = array(4,0,6,2);
$typeconvx = array(1.1,5,3,2.1);
$wxtable_colrx = array(0,8,9,5);
$round_sizex = array(5,10,5,2);
$round_sizeix = array(10,10,1,0.2);
$sumqx = array(false,false,false,false);
$anomqx = array(true,false,false,false);
$start_yearsx = [1881,2009,2009,2009];

//Anomaly daily quantities
$types_anom = array('tmina','tmaxa','tmeana', 'raina', 'wmeana', 'sunhra','sunhrp', 'wethra', 'wethrp'); //8
$typesa = array_flip($types_anom);
$data_coloursa = array('#FFD750','#e59329','#e37349', '#5562ed', '#ff4769', '#f9ff5e','#ceca4a', '#0fe3ff','#1cbfbf');
$data_descriptiona = array('Min Temp Anomaly','Max Temp Anomaly','Mean Temp Anom', 'Rain Anomaly', 'Wind Anomaly',
	'Sun Anomaly','Sun % of max possible', 'Wet Anomaly', 'Wet % of day');
$data_unita = array(0,0,0, 4, 2, 4,4, 4,4);
$data_numa = array(4,4,4, 2, 3, 8,8, 8,8);
$typeconva = array(1.1,1.1,1.1, 5, 4, 5,5, 5,5);
$wxtable_colra = array(12,12,12, 13, 3, 13,11, 13,11);
$round_sizea = array(5,5,5, 10, 2, 10,10, 10,10);
$round_sizeia = array(10,10,10, 10, 2, 10,10, 10,10);
$sumqa = array(false,false,false, false, false, false,false, false,false);
$anomqa = array(false,false,false, false, false, false,false, false,false);
$start_yearsa = [1881,1881,1881, 1871, 1949, 1910,1910, 2009,2009];

//Manual-input daily variables
$types_m_original = array('sunhr','wethr', 'cloud','snow','lysnw', 'hail','thunder','fog', 'comms','extra','issues','away','pond','spare');
$types_m = array_flip($types_m_original);
$data_coloursm = array('yellow','aqua', 'black','black','black', 'black','black','black', 'black','black','black','black','orange','black');
$data_descriptionm = array('Sun Hours','Wet Hours', 'Cloud Cover','Falling Snow','Lying Snow', 'Hail','Thunder','Dense Fog',
	'Comms','Comms+','Issues','Away','Pond Temperature', 'null');
$data_unitm = array(7,7, 10,11,11, 10,10,10, 10,10,10,10,0,10);
$data_m_num = array(8,9, 10,-6,-6, -6,-6,-6, -6,-6,-6,-6,4,-6);
$typeconvm = array(9,9, false,6,6, 0.1,0.2,false, false,false,false,false,1,false);
$wxtable_colrm = array(10,10, 10,10,10, 10,10,10, 10,10,10,10,0,10);
$round_sizem = $round_sizeim = array(5,5, 1,1,1, 1,1,1, 1,1,1,1,5,1);
$sumqm = array(true,true, true,true,true, true,true,true, false,false,false,true,false,false);
$anomqm = array(true,true, false,false,false, false,false,false, false,false,false,false,false,false);
$start_yearsm = [1910,2009, 2009,1959,1949, 2009,1949,2009, 2009,2009,2009,2009,2009,2009];

// Separate usage
$data_m_description = array('Sun Hours', 'Wet Hours', 'Cloud Cover', acronym('Possible events: Air frost, Dense fog, Snowfall, Lying Snow, Hail, Thunder(storm), Max sun.','Events',true),
						'Comments', 'Extra Comments', 'Issues',	acronym('This tells whether I was absent from North London on the day. When absent I am unable to make detailed weather observations of any events such as fog, rain, snow and thunder,	instead using reports from fellow observers at nearby sites, webcam footage, or the observations of friends/family.',
						'Observer Absent?', true), 'Pond Temperature @ Hampstead Heath');

//All daily
$types_alltogether = array_merge($types_original,$types_derived,$types_m_original,$types_anom); // int -> str
$types_all = array_flip($types_alltogether); // str -> int
$colours_all = array_merge($data_colours, $data_coloursx, $data_coloursm, $data_coloursa);
$descriptions_all = array_merge($data_description, $data_descriptionx, $data_descriptionm, $data_descriptiona);
$units_all = array_merge($data_unit, $data_unitx, $data_unitm, $data_unita);
$nums_all = array_merge($data_num, $data_numx, $data_m_num, $data_numa);
$typeconvs_all = array_merge($typeconv, $typeconvx, $typeconvm, $typeconva);
$wxtablecols_all = array_merge($wxtable_colr, $wxtable_colrx, $wxtable_colrm, $wxtable_colra);
$roundsizes_all = array_merge($round_size, $round_sizex, $round_sizem, $round_sizea);
$roundsizeis_all = array_merge($round_sizei, $round_sizeix, $round_sizeim, $round_sizeia);
$sumq_all = array_merge($sumq, $sumqx, $sumqm, $sumqa);
$anomq_all = array_merge($anomq, $anomqx, $anomqm, $anomqa);
$start_year_all = array_merge($start_years, $start_yearsx, $start_yearsm, $start_yearsa);

// Validation
$allTheThings = array($types_alltogether, $colours_all, $descriptions_all, $units_all, $nums_all, $typeconvs_all,
	$wxtablecols_all, $roundsizeis_all, $roundsizes_all, $sumq_all, $anomq_all, $start_year_all);
for($i = 0; $i < count($allTheThings)-1; $i++) {
	if(count($allTheThings[$i]) !== count($allTheThings[$i+1])) {
		var_dump($allTheThings[$i]);
		var_dump("   --------------------------   ");
		var_dump($allTheThings[$i+1]);
		die("Counts are wrong for thing $i");
	}
}

$mappingsToDailyDataKey = array('t' => 'temp', 'h' => 'humi', 'p' => 'pres', 'd' => 'dewp', 'w'=> 'wind', 'r' => 'rain', 'f' => 'feel');

//groupings for use in colgroup drop-down
$categories = array(
	'Temperature' => array('tmin','tmax','tmean'),
	'Rainfall' => array('rain','hrmax','10max','ratemax'),
	'Wind' => array('wmean','wmax','gust','wdir'),
	'Humidity' => array('hmin','hmax','hmean'),
	'Pressure' => array('pmin','pmax','pmean'),
	'Dew Point' => array('dmin','dmax','dmean'),
	'Observations' => array('sunhr','wethr','ratemean','snow','lysnw','hail','thunder','fog','pond'),
	'Range' => array('trange','hrange','prange'),
	'Change' => array('tc10max','tchrmax','hchrmax','tc10min','tchrmin','hchrmin'),
	'Anomalies' => array('tmina','tmaxa','tmeana', 'raina', 'sunhra','sunhrp', 'wethra', 'wethrp'),
	'Misc.' => array('nightmin','daymax','w10max','afhrs'),
	'Feels-like' => array('fmin','fmax','fmean'),
);
$flatCats = array();
foreach($categories as $k => $v) {
	$flatCats = array_merge($flatCats, $v);
}

//Monthly quantities
$types_monthly_original = array( 'af', 'windy', 'rainy', 'rainy+', 'rainmean');
$types_monthly = array_flip($types_monthly_original);
$colours_monthly = array('blue', 'red', 'blue', 'blue', 'blue');
$descrip_monthly = array( 'Air Frosts', acronym('10-min max > 15mph', 'Windy Days', true), 'Rain Days', 'Rain Days > 1mm', 'Rain-day mean');
$units_monthly = array(9,9,9,9,1);
$nums_monthly = array(4,3,2,2,2);
$typeconvs_monthly = array(8,8,8,8,2);
$wxtablecols_monthly = array(10,10,10,10,5);

$ccd = array('c' => 'Sunny', 'f' => 'Mostly Sunny', 'p' => 'Partly Cloudy', 'b' => 'Mostly Cloudy', 'o' => 'Overcast', '-' => 'transitioned to', ';' => 'with periods of',
			'/' => 'or', 'h' => 'Hazy', 'u' => 'unknown');

/**
 * Converts an array indexed as [month][day] to one indexed by [dayOfYear]
 * @param mixed array[][]
 * @return mixed array[]
 */
function MDtoZ($arr) {
	$z = array();
	$cnt = count($arr);
	for($mon = 1; $mon <= $cnt; $mon++) {
		if(is_array($arr[$mon])) {
			$z = array_merge($z, $arr[$mon]);
		}
	}
	return $z;
}

/**
 * Converts an array indexed as [month][day] to one indexed by [month], containing means/sums over the number of days
 * @param mixed $arr 2D array
 * @param boolean $sum [=false] true if sum rather than mean
 * @param int $type [=2] 0: min, 1:max, 2:mean, 3:count
 * @return mixed 1D array of means/sums
 */
function MDtoMsummary($arr, $sum = false, $type = 2) {
	//WARNING: DO NOT MODIFY!!!!! Direct casting to int results in very weird bug (3 -> 2)
	$type = nw3_round($type);
	$type = (int)$type;
	$summary = array();
	for($mon = 1; $mon <= count($arr); $mon++) {
		$div = (!$sum) ? count($arr[$mon]) : 1;

		$summary[$mon] = ($type === 2) ? mean($arr[$mon], $div) :
			( ($type === 1) ? mymax($arr[$mon]) :
				( ($type === 0) ? mymin($arr[$mon]) : sum_cond($arr[$mon], true, 0) ) );
	}
	return $summary;
}

function datAnom($varName, $sourceData, $originalVarNum) {
	global $lta, $vars, $sumq_all;

	$ltaRefDaily = ['tmina' => 0, 'tmaxa' => 1, 'tmeana' => 2, 'sunhrp' => 4];
	$ltaRefMonthly = ['raina' => 4, 'wmeana' => 6, 'wethra' => 11, 'sunhra' => 12];

	$originalSummable = $sumq_all[$originalVarNum];
	$anomType = substr($varName, strlen($varName)-1, 1);  // a or p

	$res = [];
	foreach ($sourceData as $year => $arr1) {
		foreach ($arr1 as $month => $arr2) {
			$daysInMonth = get_days_in_month($month, $year);
			foreach ($arr2 as $day => $v) {
				if(array_key_exists($varName, $ltaRefDaily)) {
					$climVal = $lta[$ltaRefDaily[$varName]][date('z', mkdate($month, $day, $year))];
				} elseif(array_key_exists($varName, $ltaRefMonthly)) {
					$divisor = $originalSummable ? $daysInMonth : 1;
					$climVal = $vars[$ltaRefMonthly[$varName]][$month-1] / $divisor;
				} else {
					$climVal = 24;
				}
				if($originalSummable) {
					$val = nw3_to_number($v) / $climVal * 100; // non-numeric entries count as 0, as on PHP 5
				} else {
					$val = $v - $climVal;
				}
				if($val > 100 && $anomType === 'p') {
					$val = 100;
				}
				$res[$year][$month][$day] = $val;
			}
		}
	}
	return $res;
}

function datDerived($varName, $include_historic) {
	global $types_all;

	$srcMap = ["ratemean" => ["rain", "wethr"], "trange" => ["tmin", "tmax"], "hrange" => ["hmin", "hmax"], "prange" => ["pmin", "pmax"]];
	$src = $srcMap[$varName];
	$var1 = varNumToDatArray($types_all[$src[0]], $include_historic);
	$var2 = varNumToDatArray($types_all[$src[1]], $include_historic);

	$res = [];
	foreach ($var1 as $year => $arr1) {
		foreach ($arr1 as $month => $arr2) {
			foreach ($arr2 as $day => $val) {
				if($varName === "ratemean") {
					$res[$year][$month][$day] = (($var2[$year][$month][$day] ?? null) > 0.4 && $val > 0.3) ?
						$val / $var2[$year][$month][$day] : null;
				}
				else {
					$res[$year][$month][$day] = ($var2[$year][$month][$day] ?? null) - $val;
				}
			}
		}
	}
	return $res;
}

$CACHE_DAT = [];
$CACHE_DAT_HIST = [];

/**
 * Gets data from the right global ALL array (DATA, DATAM), or derives it (anoms, ranges, rates).
 * @param int $varNum
 * @param mixed $include_historic false to exclude, int to set start year for historic data, true to include all
 * @return mixed
 */
function varNumToDatArray($varNum, $include_historic = false) {
	global $types, $types_alltogether, $types_derived, $types_all, $types_anom, $start_year_all, $CACHE_DAT, $CACHE_DAT_HIST;

	$varName = $types_alltogether[$varNum];
	$isAnom = in_array($varName, $types_anom);
	if($isAnom) {
		$anomVarName = $varName;
		$varNum = $types_all[substr($varName, 0, strlen($varName)-1)];  // e.g. tmina -> 0
		$varName = $types_alltogether[$varNum];
	}
	if(in_array($varName, $types_derived)) {
		return datDerived($varName, $include_historic);
	}
	if($varNum < count($types)) {
		if (!array_key_exists($varName, $CACHE_DAT)) {
			$CACHE_DAT[$varName] = unserialize(file_get_contents(LEGACY_CACHE_ROOT . "serialised_dat_$varNum.txt"));
		}
	} else {
		if (!array_key_exists($varName, $CACHE_DAT)) {
			$idx = $varNum - $types_all['sunhr'];
			$CACHE_DAT[$varName] = unserialize(file_get_contents(LEGACY_CACHE_ROOT . "serialised_datm_$idx.txt"));
		}
	}
	$arr = $CACHE_DAT[$varName];
	if($include_historic !== false && $start_year_all[$varNum] < 2009) {
		if($include_historic < 2009) {
			// Populate cache
			if (!array_key_exists($varName, $CACHE_DAT_HIST)) {
				$CACHE_DAT_HIST[$varName] = unserialize(file_get_contents(LEGACY_CACHE_ROOT . "serialised_historical_$varName.txt"));
			}
			$arr = $CACHE_DAT_HIST[$varName] + $arr;
		}
	}
	if($isAnom) {
		// NB: passing the original varname
		return datAnom($anomVarName, $arr, $varNum);
	}
	return $arr;
}

const SUMMARY_MEAN = 0;
const SUMMARY_SUM = 1;
const SUMMARY_COUNT = 2;
const SUMMARY_MIN = 3;
const SUMMARY_MAX = 4;

$SUMMARY_NAMES = ["mean", "total", "count", "lowest", "highest"];
$SUMMARY_EXPLAIN = ["monthly average", "monthly total", "number of non-zero days",  "lowest <b>daily</b> value in each month",  "highest <b>daily</b> value in each month"];

function summarize($arr, $summary_type) {
	if($summary_type === SUMMARY_MEAN) {
		return mean($arr);
	}
	if($summary_type === SUMMARY_SUM) {
		return mean($arr, 1);
	}
	if($summary_type === SUMMARY_COUNT) {
		return sum_cond($arr, true, 0);
	}
	if($summary_type === SUMMARY_MIN) {
		return mymin($arr);
	}
	if($summary_type === SUMMARY_MAX) {
		return mymax($arr);
	}
}
function summarize2D($arr2D, $summary_type) {
	$summary = [];
	foreach($arr2D as $k => $arr) {
		$summary[$k] = summarize($arr, $summary_type);
	}
	return $summary;
}


// GLOBAL DATA ACCESS FUNCTIONS
/**
 * Returns array[year][month][day] = val
 * @param type $var
 * @param type $start_year
 * @return type
 */
function getDailyData($var, $start_year) {
	$data = [];
	foreach( varNumToDatArray($GLOBALS["types_all"][$var], $start_year) as $y => $dat ) {
		if($y >= $start_year) {
			$data[$y] = $dat;
		}
	}
	return $data;
}
/**
 * Returns array[month][day] = val
 * @param type $var
 * @param type $year
 * @return type
 */
function getDailyDataForYear($var, $year) {
	$data = varNumToDatArray($GLOBALS["types_all"][$var], $year);
	return $data[$year] ?? null;
}
/**
 * Returns array[year][month] = summary_val
 * @param type $var
 * @param type $summary_type
 * @param type $start_year
 * @param type $end_year
 * @return type
 */
function getMonthlyData($var, $summary_type, $start_year, $end_year) {
	$data = [];
	foreach (varNumToDatArray($GLOBALS["types_all"][$var], $start_year) as $year => $months) {
		if($year >= $start_year && $year <= $end_year) {
			$data[$year] = summarize2D($months, $summary_type);
		}
	}
	return $data;
}
/**
 * Returns array[year] = summary_val
 * @param type $var
 * @param type $summary_type
 * @param type $start_year
 * @param type $end_year
 * @return type
 */
function getAnnualData($var, $summary_type, $start_year, $end_year) {
	$data = [];
	foreach (varNumToDatArray($GLOBALS["types_all"][$var], $start_year) as $year => $months) {
		if($year >= $start_year && $year <= $end_year) {
			$dat = [];
			foreach($months as $daily) {
				$dat = array_merge($dat, $daily);
			}
			$data[$year] = summarize($dat, $summary_type);
		}
	}
	return $data;
}

function typeToConvType($type) {
	return $GLOBALS['typeconvs_all'][$GLOBALS['types_all'][$type]];
}

$daytypes = array('temp' => 6, 'hum' => 7, 'dew' => 9, 'rain' => 10, 'baro' => 8, 'wdir' => 11, 'gust' => 4, 'wind' => 3);
$daycols = array('temp' => 'orange', 'hum' => 'darkgreen', 'dew' => 'chartreuse', 'rain' => 'blue', 'baro' => 'darkred', 'wdir' => 'red', 'gust' => 'palevioletred1', 'wind' => 'darkblue');
$daynames = array('temp' => 'Temperature / '. ($unitT ?? ''), 'hum' => 'Humidity / %', 'dew' => 'Dew Point / '. ($unitT ?? ''), 'rain' => 'Rainfall / '.($unitR ?? ''), 'baro' => 'Pressure / '.($unitP ?? ''),
	'wdir' => 'Wind Direction / deg', 'gust' => 'Gust / '.($unitW ?? ''), 'wind' => 'Wind Speed /'.($unitW ?? ''));
$nums = array(1, 2, 3, 4, 5, 6, 8, 10, 12, 15, 20, 24, 30, 32, 45, 60, 72, 90); //excl: 9, 16, 18, 36, 40, 48, 82, 96, 120, 144, 180, 240, 360, 160, 288, 720, 1440
$nums_poss = array(1,2,3,4,5,6,8,9,10,12,15,16,18,20,24,30,32);

/**
 * Good implementation of calculating the mean wind direction from an array of wdirs and speeds
 * @param array $wdir raw array
 * @param array $speed so calm times can be ignored
 * @return int
 */
function wdirMean($wdir, $speed) {
	$bitifier = 36; //constant - the quantisation level to convert 360 degrees into a bitier signal
	$calmThreshold = 1; //constant - values when the wind speed was below this are ignored

	$end = count($wdir);

	$freqs = array();
	for($i = 0; $i <= 360/$bitifier; $i++) {
		$freqs[$i] = 0;
	}

	//get frequencies for each bitified angle
	for($i = 0; $i < $end; $i++) {
		if(($speed[$i] ?? null) > $calmThreshold) { // pivot not to be affected by calm times
			$freqs[nw3_round($wdir[$i] / $bitifier)]++;
		}
	}

	//choose a pivot
	$minfreq = min($freqs);
	$pivot = nw3_array_search($minfreq, $freqs);
	$pivot *= $bitifier;

	//calculate the mean
	$sum = 0;
	$count = 0;
	for($i = 0; $i < $end; $i++) {
		//values from calm times or near pivot are anomalous => ignore
		if(abs(($wdir[$i] ?? 0) - $pivot) >= $bitifier && ($speed[$i] ?? null) > $calmThreshold) {
			$sum += $wdir[$i];
			$count++;
			if($wdir[$i] > $pivot) {
				$sum -= 360;
			}
		}
	}
	//clean-up
	$mean = ($count === 0) ? 0 : roundToDp($sum / $count, 0);
	if($mean < 0) {
		$mean += 360;
	}

	return $mean;
}

/**
 * Processes a daily logfile into useful data - max, mins, means etc.
 * @param string $procfil [=today] Ymd format for the day to process
 * @return array of data for the chosen daily logfile
 */
function dailyData($procfil = 'today') {
	global $yr_yest;
	$datt = $dat = array();
	for($t = 6; $t < 10; $t++) {
		$datt[$t]['max'] = -99999999;
		$datt[$t]['min'] = 99999999;
	}
	$round_pt = array(0,0,0,1,0,0, 2,1,1,2);
	$trendKeys = array('wind', 'gust', 'wdir', 'temp', 'humi', 'pres', 'dewp');
	$daytypes = array_flip(array('temp' => 6, 'humi' => 7, 'dewp' => 9, 'rain' => 10, 'pres' => 8, 'wdir' => 5, 'gust' => 4, 'wind' => 3));
	$rntipmm = 0.24; //constant
	$RATE_THRESH = 0.4; //Two tips' worth

	$daymax1 = $daymax2 = -99;
	$nightmin1 = $nightmin2 = $nightmin1T = $nightmin2T = 99;
	$frostMins = 0;
	$lineLength = 11;
	$trends = $rnCums = $rncumArr = array();
	$rncum = $w10 = 0;
	$mins = $maxs = $means = $timesMin = $timesMax = array();

	// PM2.5 is an optional trailing column (11); tracked separately and guarded,
	// since older/partial logs may not contain it.
	$pm25Sum = 0; $pm25Count = 0; $pm25Min = null; $pm25Max = null;
	$pm25MinTimes = array(); $pm25MaxTimes = array();

	$windDirs = [];

	$filcust = file(ROOT. "logfiles/daily/" . $procfil . 'log.txt');
	$end = count($filcust); //should be 1440

	for($i = 0; $i < $end; $i++) {
		$custl = explode(',', $filcust[$i]);
		$custmin[$i] = intval($custl[1]);
		$custhr[$i] = intval($custl[0]);

		for($t = 0; $t < $lineLength; $t++) {
			$dat[$t][$i] = floatval($custl[$t]);
			if($t > 5 && $t < 10) {
				$custl[$t] = floatval($custl[$t]);
				// Set max/min, and find _every_ time of max/min
				if($custl[$t] > $datt[$t]['max']) {
					$datt[$t]['max'] = $custl[$t];
					$datt[$t]['timesMax'] = array(mktime($custhr[$i],$custmin[$i]));
				}
				if($custl[$t] === $datt[$t]['max']) {
					$datt[$t]['timesMax'][] = mktime($custhr[$i],$custmin[$i]);
				}
				if($custl[$t] < $datt[$t]['min']) {
					$datt[$t]['min'] = $custl[$t];
					$datt[$t]['timesMin'] = array(mktime($custhr[$i],$custmin[$i]));
				}
				if($custl[$t] === $datt[$t]['min']) {
					$datt[$t]['timesMin'][] = mktime($custhr[$i],$custmin[$i]);
				}
			}
		}

		// PM2.5 - trailing column 11, only present from 2026 launch onward
		if(isset($custl[11]) && trim($custl[11]) !== '') {
			$pm25V = floatval($custl[11]);
			$dat[11][$i] = $pm25V;
			$pm25Sum += $pm25V; $pm25Count++;
			$tPm25 = mktime($custhr[$i], $custmin[$i]);
			if($pm25Max === null || $pm25V > $pm25Max) { $pm25Max = $pm25V; $pm25MaxTimes = array($tPm25); }
			elseif($pm25V === $pm25Max) { $pm25MaxTimes[] = $tPm25; }
			if($pm25Min === null || $pm25V < $pm25Min) { $pm25Min = $pm25V; $pm25MinTimes = array($tPm25); }
			elseif($pm25V === $pm25Min) { $pm25MinTimes[] = $tPm25; }
		}

		$feels[$i] = feelsLike($custl[6], $custl[4], $custl[9]);

		//cumulative rain
		if($i > 0) {
			$rnChange = $dat[10][$i] - $dat[10][$i-1];
			// account for potential glitches where rain decreases
			$rncum += ($rnChange > 0) ? $rnChange : 0;
		}
		$rncumArr[$i] = $rncum;

		//Frost hours
		if($custl[6] < 0) {
			$frostMins++;
		}
		//Day max
		if($custhr[$i] >= 9 && $custhr[$i] < 21) {
			if($custl[6] >= $daymax1) { $daymax1 = $custl[6]; $daymaxt1 = mktime($custhr[$i],$custmin[$i]); }
			if($custl[6] > $daymax2) { $daymax2 = $custl[6]; $daymaxt2 = mktime($custhr[$i],$custmin[$i]); }
		}
		//Night Min
		if($custhr[$i] < 9) {
			if($custl[6] <= $nightmin1) { $nightmin1 = $custl[6]; $nightmint1 = mktime($custhr[$i],$custmin[$i]); }
			if($custl[6] < $nightmin2) { $nightmin2 = $custl[6]; $nightmint2 = mktime($custhr[$i],$custmin[$i]); }
		}
		//Night Min Tomorrow
		if($custhr[$i] >= 21) {
			if($custl[6] <= $nightmin1T) { $nightmin1T = $custl[6]; $nightmint1T = mktime($custhr[$i],$custmin[$i]); }
			if($custl[6] < $nightmin2T) { $nightmin2T = $custl[6]; $nightmint2T = mktime($custhr[$i],$custmin[$i]); }
		}
		//Max rain rate
		for($r=1; $r<60; $r++) {
			if($i > $r) {
				$rnr[$i] = $dat[10][$i] - $dat[10][$i-$r];
				if($rnr[$i] > $RATE_THRESH) {
					if($r === 1) { $rr[$i] = 60*$rnr[$i]; }
					else { $rr[$i] = nw3_round(60/($r-1)*$rntipmm, 1); }
					break;
				}
			}
		}
		$w10 += $dat[3][$i];
		//10-min trend extremes
		if($i >= 10) {
			$w10 -= $dat[3][$i-10];
			$wind10[$i] = $w10 / 10;
			$rn10[$i] = $dat[10][$i] - $dat[10][$i-10];
			$t10[$i] = $dat[6][$i] - $dat[6][$i-10];
		}
//		$w60 += $dat[3][$i]/60;
//		$wind60[$i] = $w60;
		//hour trend extremes
		if($i > 60) {
			$tchangehr[$i] = $dat[6][$i] - $dat[6][$i-60];
			$hchangehr[$i] = $dat[7][$i] - $dat[7][$i-60];
//			$w60 -= $dat[3][$i-60]/60;
			$rn60[$i] = $dat[10][$i] - $dat[10][$i-60];
		}

		// Wdir
		$dir_quantised = floor(($dat[5][$i] + 11.25) / 22.5) % 16;
		$speed_bucket = floor($dat[3][$i]);
		$windDirs[$dir_quantised][$speed_bucket] = ($windDirs[$dir_quantised][$speed_bucket] ?? 0) + 1;
	}

	//Trends
	if($end > 400) {
		$rnCums['10m'] = $rncumArr[$end-11];
		for($i = 1; $i <= 361; $i += 60) { //last 1-6hrs rain
			$rnCums[] = $rncumArr[$end-$i];
		}

		$trendLen = count($trendKeys);
		for($i = 1; $i <= 121; $i += 5) {
			for($j = 0; $j < $trendLen; $j++) {
				$trends[$i-1][$trendKeys[$j]] = $dat[$j+3][$end-$i];
			}
			$trends[$i-1]['rain'] = $rncumArr[$end-$i];
		}
	}

	if($daymax1 == -99) {
		$daymax1 = $timesMax['day'] = '-';
	} else {
		$timesMax['day'] = date( 'H:i', ($daymaxt1 + $daymaxt2) / 2 );
	}
	$mins['night'] = $nightmin1;
	$mins['nightTomoz'] = $nightmin1T;
	$maxs['day'] = $daymax1;
	$timesMin['night'] = date( 'H:i', ($nightmint1 + $nightmint2) / 2 );
	$timesMin['nightTomoz'] = date( 'H:i', ($nightmint1T + $nightmint2T) / 2 );

	$maxs['wind'] = max($dat[3]); $timesMax['wind'] = timeFromMM($maxs['wind'], $dat[3], $custhr, $custmin);
	$maxs['gust'] = max($dat[4]); $timesMax['gust'] = timeFromMM($maxs['gust'], $dat[4], $custhr, $custmin);

	$minFeel = min($feels); $timesMin['feel'] = timeFromMM($minFeel, $feels, $custhr, $custmin);
	$maxFeel = max($feels); $timesMax['feel'] = timeFromMM($maxFeel, $feels, $custhr, $custmin);
	$mins['feel'] = nw3_round($minFeel, 1);
	$maxs['feel'] = nw3_round($maxFeel, 1);

	if(is_array($rn60)) {
		$maxs['rnhr'] = max($rn60); if($maxs['rnhr'] > 0.2) { $timesMax['rnhr'] = timeFromMM($maxs['rnhr'], $rn60, $custhr, $custmin); }
		$maxs['tchangehr'] = max($tchangehr); $timesMax['tchangehr'] = timeFromMM($maxs['tchangehr'], $tchangehr, $custhr, $custmin);
		$maxs['hchangehr'] = max($hchangehr); $timesMax['hchangehr'] = timeFromMM($maxs['hchangehr'], $hchangehr, $custhr, $custmin);
		$tchhr = min($tchangehr); $timesMin['tchangehr'] = timeFromMM($tchhr, $tchangehr, $custhr, $custmin);
		$hchhr = min($hchangehr); $timesMin['hchangehr'] = timeFromMM($hchhr, $hchangehr, $custhr, $custmin);
		$mins['tchangehr'] = -1 * $tchhr;
		$mins['hchangehr'] = -1 * $hchhr;

	}
	if(is_array($t10)) {
		$w10max = max($wind10); $timesMax['w10m'] = timeFromMM($w10max, $wind10, $custhr, $custmin);
		$maxs['w10m'] = nw3_round($w10max, 1);
		$maxs['rn10'] = max($rn10); if($maxs['rn10'] > 0.2) { $timesMax['rn10'] = timeFromMM($maxs['rn10'], $rn10, $custhr, $custmin); }
		$t10min = min($t10); $timesMin['tchange10'] = timeFromMM($t10min, $t10, $custhr, $custmin);
		$mins['tchange10'] = -1 * $t10min;
		$maxs['tchange10'] = max($t10); $timesMax['tchange10'] = timeFromMM($maxs['tchange10'], $t10, $custhr, $custmin);
	}
	if(is_array($rr)) {
		$maxs['rate'] = max($rr);
		$timesMax['rate'] = timeFromMM($maxs['rate'], $rr, $custhr, $custmin);
		$maxs['rate'] = $maxs['rate'];
	}
	for($t = 6; $t < 10; $t++) {
		// Time of max/min is the mean time of the longest continuous period at that value
		$timesMin[$daytypes[$t]] = date('H:i', midpoint_of_longest($datt[$t]['timesMin'], 120));
		$timesMax[$daytypes[$t]] = date('H:i', midpoint_of_longest($datt[$t]['timesMax'], 120));
		$mins[$daytypes[$t]] = $datt[$t]['min'];
		$maxs[$daytypes[$t]] = $datt[$t]['max'];
		$means[$daytypes[$t]] = nw3_round( mean($dat[$t]), $round_pt[$t] );

		if($end > 61) {
			$hrChanges[$daytypes[$t]] = $dat[$t][$end-1] - $dat[$t][$end-61];
			$hr24Changes[$daytypes[$t]] = $dat[$t][$end-1] - $dat[$t][1];
		}
	}

	$hrChanges['wind'] = $dat[3][$end-1] - $dat[3][$end-61];
	$hr24Changes['wind'] = $dat[3][$end-1] - $dat[3][1];

	// PM2.5 summary - only when data was present this period
	if($pm25Count > 0) {
		$mins['pm25'] = $pm25Min;
		$maxs['pm25'] = $pm25Max;
		$means['pm25'] = nw3_round($pm25Sum / $pm25Count, 1);
		$timesMin['pm25'] = date('H:i', midpoint_of_longest($pm25MinTimes, 120));
		$timesMax['pm25'] = date('H:i', midpoint_of_longest($pm25MaxTimes, 120));
		if($end > 61 && isset($dat[11][$end-1]) && isset($dat[11][$end-61])) {
			$hrChanges['pm25'] = $dat[11][$end-1] - $dat[11][$end-61];
		}
		if($end > 1 && isset($dat[11][$end-1]) && isset($dat[11][1])) {
			$hr24Changes['pm25'] = $dat[11][$end-1] - $dat[11][1];
		}
	}

	$means['wind'] = nw3_round(mean($dat[3]), 1);
	$means['w10m'] = nw3_round(mean($wind10), 1);
	$means['wdir'] = wdirMean($dat[5], $dat[3]);
	$means['feel'] = nw3_round(mean($feels), 1);
	$means['rain'] = $rncum;
	if($means['rain'] < 0.2) {
		$maxs['rnhr'] = $maxs['rn10'] = null;
	}
	$rnCums[0] = $rncum;

	//rain duration
	if($rncum > 0 && $rnCums[0] - $rnCums[1] != 0) {
		$duration = 0;
		$lastTip = 1;
		for($i = 0; $i < $end; $i++) {
			if($rncumArr[$end-$i-1] == $rncumArr[$end-$i-2]) {
				$lastTip++;
			} else {
				$duration += $lastTip;
				$lastTip = 1;
			}
			if($lastTip >= 60) {
				break;
			}
		}
	}

	//wet hours rough estimate
	$wetmins = 0;
	if($rncum > 0) {
		$notRained = 0;
		$raining = false;
		for($i = 1; $i < $end-1; $i++) {
			$notRained++;
			if($rncumArr[$i] != $rncumArr[$i+1]) {
				$notRained = 0;
				$raining = true;
			}
			if($raining) {
				$wetmins++;
			}
			if($notRained > 30) {
				$raining = false;
			}
		}
	}
	$wethrs = ceil($wetmins / 60);

	//current rain rate guess (based on last rain tip - so inaccurate when tipped after long break -> revert to max rate
	if($rnCums[0] - $rnCums[1] != 0) {
		$last = 60;
		for($i = 1; $i < 61; $i++) {
			if($rncumArr[$end-$i-1] != $rncum) {
				$last = $i;
				break;
			}
		}
		$tipQuantity = ($last === 1) ? nw3_round(($rncum - $rncumArr[$end-2])/$rntipmm) : 1;
		$currRateGuess = nw3_round(60/$last*$rntipmm*$tipQuantity, 1);
		$currRate = ($currRateGuess > $maxs['rate']) ? $maxs['rate'] : $currRateGuess;
	} else {
		$currRate = 0;
	}

	if($procfil == date('Ymd')) {
		//last rain
		$prevRnOld = file_exists(ROOT . "lastrn") ? file_get_contents(ROOT . "lastrn") : 0;
		if($rncum > 0) {
			//Only look at recent values, since this script is meant to be run every minute anyway,
			// so in ideal conditions only really need to check most recent two rnCumArr values.
			//Also, this fixes an awkward bug that presents itself 24hrs after rain, ie. in rnCumArr[0] territory,
			// so it is best to avoid this
			$limitRnLook = 300;
			for($i = 1; $i < $limitRnLook; $i++) {
				if($rncumArr[$end-$i-1] != $rncum) {
					$prevRn = mktime($custhr[$end-1], $custmin[$end-1] - $i, 0);
					if($prevRn != $prevRnOld) {
						file_put_contents(ROOT . "lastrn", $prevRn);
					}
					break;
				}
			}
			if($i === $limitRnLook) {
				$prevRn = $prevRnOld;
			}
		} else {
			$prevRn = $prevRnOld;
		}

		$diff = time() - $prevRn;
		$ago = secsToReadable($diff);
		$dateAgo = date('jS M', $prevRn);
		if(date('Ymd') == date('Ymd', $prevRn)) {
			$dateAgo = 'Today';
		} elseif(date('Ymd', mkdate(date('n'), date('j')-1)) == date('Ymd', $prevRn)) {
			$dateAgo = 'Yesterday';
		}
		$lastRnFull = acronym(date('H:i ', $prevRn) .' '. $dateAgo, $ago . ' ago', true);
	}

	//maxhr gust
	$maxhrgst = 0;
	for($i = 1; $i <= 60; $i++) {
		if($dat[4][$end-$i] > $maxhrgst) {
			$maxhrgst = $dat[4][$end-$i];
		}
	}

	// Pond temp
	if($procfil === "today" || $procfil == date('Ymd')) {
		$fildatm = file(ROOT."datm$yr_yest.csv");
		$last_line_raw = $fildatm[count($fildatm) - 1];
		$last_line = explode(',', $last_line_raw); // split() was removed in PHP 7
		$pond_temp = $last_line[12];
	} else {
		$pond_temp = null;
	}

	$frosthrs = nw3_round($frostMins / 60, (int)($frostMins < 10) + 1);
	$rnDuration = roundToDp(($duration ?? 0) / 60, 1);

	return array("min" => $mins, "max" => $maxs, "mean" => $means, "timeMin" => $timesMin, "timeMax" => $timesMax,
				"trend" => $trends, "trendRn" => $rnCums, "changeHr" => $hrChanges, "changeDay" => $hr24Changes,
				"misc" => array("frosthrs" => $frosthrs, "rnrate" => $currRate, "rnduration" => $rnDuration,
								"rnlast" => $lastRnFull ?? null, "wethrs" => $wethrs, "maxhrgst" => $maxhrgst, "cnt" => $end,
								"prevRn" => date('r', isset($prevRn) ? (int)$prevRn : 0), "prevRnOld" => date('r', isset($prevRnOld) ? (int)$prevRnOld : 0),
								"pondTemp" => $pond_temp
							),
				"windDirs" => $windDirs
			);
}

function timeFromMM($mm, $arr, $hrs, $mins) {
	$line = nw3_array_search($mm, $arr);
	return zerolead($hrs[$line]).':'.zerolead($mins[$line]);
}

function midpoint_of_longest($arr, $max_gap) {
	$curr_period = 0;
	$longest_period = 0;
	$longest_p_end = 0;
	$arrlen = count($arr);
	$arr[-1] = $arr[0];

	for($i = 0; $i < $arrlen; $i++) {
		if(abs($arr[$i] - $arr[$i - 1]) > $max_gap) {
			$curr_period = 0;
		}
		$curr_period++;
		if($curr_period > $longest_period) {
			$longest_period = $curr_period;
			$longest_p_end = $i;
		}
	}
	return $arr[$longest_p_end - floor($longest_period / 2)];
}

function write_datm($sunhrs) {
	// Check it needs to be written
	$datm = file(ROOT . 'datm' . $GLOBALS['yr_yest'] . '.csv');
	$len = count($datm);
	$expected = intval(date('z')) + 1; // num-days in year + header
	if($len === $expected) {
		return false;
	}
	$pond_temp = null;
	// 2026-05-31: pond data flakey in summer
	if (false && file_exists(ROOT."pond_temp.txt")) {
		$mod_time = filemtime(ROOT."pond_temp.txt");
		if (time() - $mod_time < 48 * 3600) {
			$pond_temp = file_get_contents(ROOT."pond_temp.txt");
		}
	}
	if($pond_temp === null) {
		$NOW = unserialize(file_get_contents(LEGACY_CACHE_ROOT . 'serialised_datNow.txt'));
		$pond_temp = $NOW["misc"]["pondTemp"];
	}
	$wethrs = file_get_contents(ROOT."wethrs.txt");
	$listm = array($sunhrs,$wethrs,'u','','','','','','blr','','','1',$pond_temp,'\n');
	$fildatm = fopen(ROOT."datm" . $GLOBALS['yr_yest'] . ".csv", "a");
	nw3_fputcsv($fildatm, $listm);
	return true;
}

?>
