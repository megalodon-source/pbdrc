<?php
declare(strict_types=1);

/**
 * Endpoint SSE Realtime: GET /api/events
 * Mendorong perubahan skor, undian, kehadiran, dan leaderboard pasangan ke semua HP
 * tanpa refresh manual (REQ-023, G5, NFR-02, AC-014).
 *
 * Dirancang ringan untuk PHP-FPM di Termux:
 * - Durasi koneksi terbatas (default 25 detik, client EventSource auto-reconnect)
 * - Polling ringan lewat marker file setiap 300ms (tanpa mengunci SQLite)
 * - Heartbeat setiap 10 detik agar Cloudflare Tunnel tidak memutus stream
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/lib/events.php';

if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

ignore_user_abort(false);
set_time_limit(0);

// Matikan semua output buffering PHP agar chunk segera terkirim ke nginx & browser
while (ob_get_level() > 0) {
    ob_end_flush();
}

header('Content-Type: text/event-stream; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Connection: keep-alive');
header('X-Accel-Buffering: no');

$since = isset($_GET['since']) ? (int) $_GET['since'] : 0;
if ($since === 0 && !empty($_SERVER['HTTP_LAST_EVENT_ID'])) {
    $since = (int) $_SERVER['HTTP_LAST_EVENT_ID'];
}

$timeout = isset($_GET['timeout']) ? (int) $_GET['timeout'] : 25;
if ($timeout < 1) {
    $timeout = 1;
} elseif ($timeout > 25) {
    $timeout = 25;
}

$once = isset($_GET['once']) && $_GET['once'] === '1';

function pbdrc_sse_emit(string $event, array $payload, ?int $id = null): void
{
    if ($id !== null) {
        echo "id: {$id}\n";
    }
    echo "event: {$event}\n";
    echo 'data: ' . json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";
    flush();
}

echo "retry: 1000\n\n";
flush();

$pdo = pbdrc_get_db();
$currentVersion = max(pbdrc_get_event_version($pdo), pbdrc_read_event_version_fast($pdo));

// Kirim status terhubung segera
pbdrc_sse_emit('connected', [
    'version' => $currentVersion,
    'timestamp' => pbdrc_now_iso(),
], $currentVersion);

// Jika klien tertinggal versi saat terhubung, segera kirim event update
if ($since > 0 && $currentVersion > $since) {
    pbdrc_sse_emit('update', [
        'version' => $currentVersion,
        'timestamp' => pbdrc_now_iso(),
    ], $currentVersion);
    if ($once) {
        exit(0);
    }
}

$lastSentVersion = $currentVersion;
$start = microtime(true);
$lastPing = $start;

while ((microtime(true) - $start) < $timeout) {
    if (connection_aborted()) {
        break;
    }

    clearstatcache(true, pbdrc_event_file_path());
    $latest = pbdrc_read_event_version_fast(null);

    if ($latest > $lastSentVersion) {
        $lastSentVersion = $latest;
        pbdrc_sse_emit('update', [
            'version' => $latest,
            'timestamp' => pbdrc_now_iso(),
        ], $latest);

        if ($once) {
            break;
        }
    }

    $now = microtime(true);
    if (($now - $lastPing) >= 10.0) {
        echo ": ping\n\n";
        flush();
        $lastPing = $now;
    }

    usleep(300000); // 300ms — latensi update < 1 detik WiFi / < 2 detik Tunnel
}
