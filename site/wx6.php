<?php

require("Page.php");
require("SunPages.php");
Page::init([
	"fileNum" => 6,
	"title" => "Sun and Moon",
	"description" => 'Sun, Moon, and other astronomy, for Hampstead, North London; provided by NW3 weather.'
]);
Page::Start();

SunPages::renderSunMoon();

Page::End();
