<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config.php';

/**
 * Manajemen versi event untuk SSE realtime + penyimpanan draft live_match.
 * Menggunakan marker file ringan agar loop SSE tidak membebani kunci SQLite.
 */

function pbdrc_get_event_version(PDO $pdo): int
{
    $stmt = $pdo->prepare('SELECT value FROM app_state WHERE key = :k');
    $stmt->execute([':k' => 'event_version']);
    $val = $stmt->fetchColumn();
    return $val !== false ? (int) $val : 1;
}

function pbdrc_read_event_version_fast(?PDO $pdo = null): int
{
    $file = pbdrc_event_file_path();
    if (is_file($file)) {
        $raw = @file_get_contents($file);
        if ($raw !== false && ctype_digit(trim($raw))) {
            return (int) trim($raw);
        }
    }
    if ($pdo !== null) {
        return pbdrc_get_event_version($pdo);
    }
    return 1;
}

function pbdrc_bump_event_version(PDO $pdo, string $reason = 'update'): int
{
    $current = pbdrc_get_event_version($pdo);
    $next = $current + 1;
    $now = pbdrc_now_iso();

    $stmt = $pdo->prepare(
        'INSERT INTO app_state (key, value, updated_at)
         VALUES (:k, :v, :u)
         ON CONFLICT(key) DO UPDATE SET value = excluded.value, updated_at = excluded.updated_at'
    );
    $stmt->execute([':k' => 'event_version', ':v' => (string) $next, ':u' => $now]);
    $stmt->execute([':k' => 'last_event_reason', ':v' => $reason, ':u' => $now]);

    // Tulis marker file atomik untuk polling cepat di SSE tanpa membuka DB berulang kali
    $file = pbdrc_event_file_path();
    $dir = dirname($file);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    @file_put_contents($file, (string) $next, LOCK_EX);

    return $next;
}

function pbdrc_get_live_match(PDO $pdo): ?array
{
    $stmt = $pdo->prepare('SELECT value FROM app_state WHERE key = :k');
    $stmt->execute([':k' => 'live_match']);
    $raw = $stmt->fetchColumn();
    if ($raw === false || $raw === '' || $raw === 'null') {
        return null;
    }
    $decoded = json_decode((string) $raw, true);
    return is_array($decoded) ? $decoded : null;
}

function pbdrc_set_live_match(PDO $pdo, ?array $liveMatch): void
{
    $now = pbdrc_now_iso();
    $val = $liveMatch === null
        ? 'null'
        : json_encode($liveMatch, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $stmt = $pdo->prepare(
        'INSERT INTO app_state (key, value, updated_at)
         VALUES (:k, :v, :u)
         ON CONFLICT(key) DO UPDATE SET value = excluded.value, updated_at = excluded.updated_at'
    );
    $stmt->execute([':k' => 'live_match', ':v' => $val, ':u' => $now]);
}
