<?php

require("Page.php");
require_once __DIR__ . '/Forecast.php';
require_once __DIR__ . '/ForecastPage.php';
Page::init([
	"fileNum" => 5,
	"title" => "Forecast | Latest Maps",
	"description" => 'London forecast discussion, Hampstead meteogram and latest UK weather maps from NW3 weather.'
]);
Page::Start();

require Site::$rareTags;
ForecastPage::render();

Page::End();
