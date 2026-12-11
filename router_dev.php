<?php
declare(strict_types=1);

/**
 * Router untuk pengembangan/pengujian lokal memakai built-in PHP server:
 *   php -S 127.0.0.1:8080 -t public router_dev.php
 * (Di Termux produksi, routing ditangani langsung oleh deploy/nginx.conf.tpl + PHP-FPM.)
 */

$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

if ($uriPath === '/api/events') {
    require __DIR__ . '/api/events.php';
    return true;
}

if (str_starts_with($uriPath, '/api/') || $uriPath === '/api') {
    require __DIR__ . '/public/api/index.php';
    return true;
}

$file = __DIR__ . '/public' . $uriPath;
if ($uriPath !== '/' && is_file($file)) {
    return false; // Biarkan built-in server melayani file statis
}

require __DIR__ . '/public/index.html';
return true;
