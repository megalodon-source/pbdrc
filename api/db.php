<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

if (!defined('PBDRC_MEMBER_ACTIVE_COL')) {
    define('PBDRC_MEMBER_ACTIVE_COL', 'active');
}
if (!defined('PBDRC_MEMBER_ACTIVE')) {
    define('PBDRC_MEMBER_ACTIVE', 1);
}
if (!defined('PBDRC_MEMBER_INACTIVE')) {
    define('PBDRC_MEMBER_INACTIVE', 0);
}

/**
 * Membuka koneksi PDO SQLite (WAL mode + FK ON) dan memastikan skema tabel tersedia.
 */
function pbdrc_get_db(?string $customPath = null): PDO
{
    static $connections = [];

    $path = $customPath ?? pbdrc_db_path();
    if (isset($connections[$path])) {
        return $connections[$path];
    }

    $dir = dirname($path);
    if ($path !== ':memory:' && !is_dir($dir)) {
        mkdir($dir, 0775, true);
    }

    $pdo = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    $pdo->exec('PRAGMA foreign_keys = ON;');
    $pdo->exec('PRAGMA busy_timeout = 5000;');
    if ($path !== ':memory:') {
        $pdo->exec('PRAGMA journal_mode = WAL;');
        $pdo->exec('PRAGMA synchronous = NORMAL;');
    }

    $schemaFile = PBDRC_ROOT . DIRECTORY_SEPARATOR . 'sql' . DIRECTORY_SEPARATOR . 'schema.sql';
    $schemaSql = file_get_contents($schemaFile);
    if ($schemaSql === false) {
        throw new RuntimeException('Gagal membaca file skema database: ' . $schemaFile);
    }
    $pdo->exec($schemaSql);

    // Migrasi idempoten untuk database yang sudah ada sebelum kolom `active` ditambahkan
    $memberCols = $pdo->query('PRAGMA table_info(members)')->fetchAll();
    $hasActiveCol = false;
    foreach ($memberCols as $col) {
        if (isset($col['name']) && $col['name'] === PBDRC_MEMBER_ACTIVE_COL) {
            $hasActiveCol = true;
            break;
        }
    }
    if (!$hasActiveCol) {
        $pdo->exec(
            'ALTER TABLE members ADD COLUMN ' . PBDRC_MEMBER_ACTIVE_COL .
            ' INTEGER NOT NULL DEFAULT ' . PBDRC_MEMBER_ACTIVE
        );
    }

    // Pastikan event_version terinisialisasi
    $stmt = $pdo->prepare('INSERT OR IGNORE INTO app_state (key, value, updated_at) VALUES (:k, :v, :u)');
    $stmt->execute([
        ':k' => 'event_version',
        ':v' => '1',
        ':u' => pbdrc_now_iso(),
    ]);

    $connections[$path] = $pdo;
    return $pdo;
}

function pbdrc_uuid(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
}

function pbdrc_json_response(array $data, int $status = 200): void
{
    http_response_code($status);
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
    }
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function pbdrc_read_json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return [];
    }
    return $decoded;
}
