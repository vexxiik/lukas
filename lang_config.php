<?php
require_once __DIR__ . '/app.php';

$allowed_langs = ['cs', 'en', 'bg'];

// Check if language is provided via GET parameter and is allowed
$requested = $_GET['lang'] ?? '';
$saved = $_COOKIE['terra_lang'] ?? '';
if (in_array($requested, $allowed_langs, true)) {
    $current_lang = $requested;
    setcookie('terra_lang', $current_lang, cookieOptions('/', time() + 30 * 86400));
} else {
    $current_lang = in_array($saved, $allowed_langs, true) ? $saved : 'cs';
}

require_once __DIR__ . "/lang/{$current_lang}.php";
