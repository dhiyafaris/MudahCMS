<?php

// Serves a site under PHP's built-in web server for the update test, and sends its requests
// to GitHub through the stand-in that run.py starts. Never part of a release.
$_SERVER['HTTPS_PROXY'] = getenv('UPDATE_TEST_PROXY');

$path = urldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if ($path !== '/' && is_file(getcwd().$path)) {
    return false;
}

require getcwd().'/index.php';
