<?php

if (!defined('APP_ROOT')) {
    define('APP_ROOT', dirname(__DIR__));
}

date_default_timezone_set('Asia/Manila');

/*
 * Base URL. Detected automatically from the folder the project sits in under htdocs, so it works
 * from any path, including ones with spaces such as /WebDev/SAD SYSTEM FOR MKI.
 * Set APP_BASE_URL (Apache SetEnv or config/local.php) only if detection is wrong.
 */
if (!defined('APP_BASE_URL')) {
    $localConfig = __DIR__ . '/local.php';
    if (is_file($localConfig)) {
        require $localConfig;
    }
}

if (!defined('APP_BASE_URL')) {
    $baseUrl = getenv('APP_BASE_URL');
    if ($baseUrl === false || $baseUrl === '') {
        $baseUrl = detect_base_url();
    }
    define('APP_BASE_URL', rtrim($baseUrl, '/'));
}

function detect_base_url(): string
{
    $script = $_SERVER['SCRIPT_NAME'] ?? '';
    $file = $_SERVER['SCRIPT_FILENAME'] ?? '';
    if ($script === '' || $file === '') {
        return '';
    }
    $root = str_replace('\\', '/', realpath(APP_ROOT) ?: APP_ROOT);
    $file = str_replace('\\', '/', realpath($file) ?: $file);
    if (stripos($file, $root) !== 0) {
        return '';
    }
    $relative = substr($file, strlen($root)); // e.g. /modules/b2c/index.php
    if ($relative !== '' && strcasecmp(substr($script, -strlen($relative)), $relative) === 0) {
        return substr($script, 0, strlen($script) - strlen($relative));
    }
    return '';
}

require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/database.php';
