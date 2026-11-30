<?php

require_once dirname(__DIR__) . '/app.php';

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$routes = [
    '/' => 'index.php',
    '/index.php' => 'index.php',
    '/galerie.php' => 'galerie.php',
    '/sitemap.php' => 'sitemap.php',
    '/availability.php' => 'availability.php',
    '/process_reservation.php' => 'process_reservation.php',
    '/verify.php' => 'verify.php',
    '/admin/' => 'admin/index.php',
    '/admin/index.php' => 'admin/index.php',
    '/admin/login.php' => 'admin/login.php',
    '/admin/logout.php' => 'admin/logout.php',
    '/admin/manage_reservation.php' => 'admin/manage_reservation.php',
];

if ($path === '/admin') {
    header('Location: /admin/', true, 308);
    return;
}

if (PHP_SAPI === 'cli-server' && is_string($path) &&
    ($path === '/robots.txt' || preg_match('~\A/img/[a-zA-Z0-9_. /-]+\z~', rawurldecode($path)))) {
    $file = realpath(dirname(__DIR__) . rawurldecode($path));
    if ($file && is_file($file) && ($path === '/robots.txt' || str_starts_with($file, realpath(dirname(__DIR__) . '/img') . DIRECTORY_SEPARATOR))) {
        return false;
    }
}

if (!isset($routes[$path])) {
    http_response_code(404);
    echo 'Stránka nebyla nalezena.';
    return;
}

require dirname(__DIR__) . '/' . $routes[$path];
