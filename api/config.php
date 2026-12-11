<?php
declare(strict_types=1);

/**
 * Konfigurasi dasar PBDRC (PHP 8 + SQLite PDO + SSE)
 * Tanpa kredensial atau rahasia apa pun (NFR-06).
 */

$tz = getenv('PBDRC_TZ');
date_default_timezone_set($tz !== false && $tz !== '' ? $tz : 'Asia/Makassar');

if (!defined('PBDRC_ROOT')) {
    define('PBDRC_ROOT', dirname(__DIR__));
}

function pbdrc_db_path(): string
{
    $envPath = getenv('PBDRC_DB_PATH');
    if ($envPath !== false && $envPath !== '') {
        return $envPath;
    }
    return PBDRC_ROOT . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'badminton.db';
}

function pbdrc_event_file_path(): string
{
    return pbdrc_db_path() . '.event_version';
}

function pbdrc_today(): string
{
    return date('Y-m-d');
}

function pbdrc_now_iso(): string
{
    return date('c');
}

function pbdrc_valid_date(string $date): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }
    [$y, $m, $d] = array_map('intval', explode('-', $date));
    return checkdate($m, $d, $y);
}
