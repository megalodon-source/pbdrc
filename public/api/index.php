<?php
declare(strict_types=1);

/**
 * Front controller API untuk nginx FastCGI (public/api/index.php)
 */

$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

if ($uriPath === '/api/events') {
    require dirname(__DIR__, 2) . '/api/events.php';
    exit;
}

require_once dirname(__DIR__, 2) . '/api/router.php';

pbdrc_handle_api_request(
    $_SERVER['REQUEST_METHOD'] ?? 'GET',
    $uriPath,
    $_GET
);
