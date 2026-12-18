<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/lib/scoring.php';
require_once __DIR__ . '/lib/draw.php';
require_once __DIR__ . '/lib/stats.php';
require_once __DIR__ . '/lib/events.php';

if (!defined('PBDRC_MEMBER_NAME_MAX_LEN')) {
    define('PBDRC_MEMBER_NAME_MAX_LEN', 60);
}
if (!defined('PBDRC_MEMBER_ROUTE_PATTERN')) {
    define('PBDRC_MEMBER_ROUTE_PATTERN', '#^/api/members/([^/]+)$#');
}
if (!defined('PBDRC_EVENT_MEMBER_ADDED')) {
    define('PBDRC_EVENT_MEMBER_ADDED', 'member_added');
}
if (!defined('PBDRC_EVENT_MEMBER_UPDATED')) {
    define('PBDRC_EVENT_MEMBER_UPDATED', 'member_updated');
}
if (!defined('PBDRC_EVENT_MEMBER_DELETED')) {
    define('PBDRC_EVENT_MEMBER_DELETED', 'member_deleted');
}
if (!defined('PBDRC_HTTP_OK')) {
    define('PBDRC_HTTP_OK', 200);
}
if (!defined('PBDRC_HTTP_CREATED')) {
    define('PBDRC_HTTP_CREATED', 201);
}
if (!defined('PBDRC_HTTP_NOT_FOUND')) {
    define('PBDRC_HTTP_NOT_FOUND', 404);
}
if (!defined('PBDRC_HTTP_CONFLICT')) {
    define('PBDRC_HTTP_CONFLICT', 409);
}
if (!defined('PBDRC_HTTP_UNPROCESSABLE')) {
    define('PBDRC_HTTP_UNPROCESSABLE', 422);
}
if (!defined('PBDRC_ERR_MEMBER_NOT_FOUND')) {
    define('PBDRC_ERR_MEMBER_NOT_FOUND', 'Anggota tidak ditemukan.');
}
if (!defined('PBDRC_ERR_MEMBER_NAME_REQUIRED')) {
    define('PBDRC_ERR_MEMBER_NAME_REQUIRED', 'Nama anggota wajib diisi.');
}
if (!defined('PBDRC_ERR_MEMBER_NAME_TOO_LONG')) {
    define('PBDRC_ERR_MEMBER_NAME_TOO_LONG', 'Nama anggota maksimal ' . PBDRC_MEMBER_NAME_MAX_LEN . ' karakter.');
}
if (!defined('PBDRC_ERR_MEMBER_NAME_TAKEN_FMT')) {
    define('PBDRC_ERR_MEMBER_NAME_TAKEN_FMT', 'Nama %s sudah dipakai anggota lain.');
}

/**
 * Validasi ringan draft live_match sebelum disimpan (T-03):
 * - Setiap skor (set1_a, set1_b, set2_a, set2_b) wajib bilangan bulat 0..999.
 * - Set yang sudah selesai pada draft tersimpan tidak boleh diubah lagi.
 *
 * @param array<string, mixed> $draft
 * @param array<string, mixed>|null $existing
 * @return array{valid:bool, error?:string, normalized?:array<string, mixed>}
 */
function pbdrc_validate_live_match_draft(array $draft, ?array $existing): array
{
    $normalized = $draft;
    $scoreFields = ['set1_a', 'set1_b', 'set2_a', 'set2_b'];
    $parsedScores = [];

    foreach ($scoreFields as $field) {
        if (!array_key_exists($field, $draft)) {
            $parsedScores[$field] = 0;
            continue;
        }
        $raw = $draft[$field];
        if (is_bool($raw) || (!is_int($raw) && !(is_string($raw) && preg_match('/^\d+$/', $raw)))) {
            return [
                'valid' => false,
                'error' => 'Skor live tidak valid: setiap skor harus berupa angka bulat antara 0 sampai 999.',
            ];
        }
        $val = (int) $raw;
        if ($val < 0 || $val > 999) {
            return [
                'valid' => false,
                'error' => 'Skor live tidak valid: setiap skor harus berupa angka bulat antara 0 sampai 999.',
            ];
        }
        $parsedScores[$field] = $val;
        $normalized[$field] = $val;
    }

    if (array_key_exists('current_set', $draft)) {
        $rawSet = $draft['current_set'];
        if (is_bool($rawSet) || (!is_int($rawSet) && !(is_string($rawSet) && preg_match('/^[12]$/', $rawSet)))) {
            return [
                'valid' => false,
                'error' => 'Nomor set live tidak valid: harus 1 atau 2.',
            ];
        }
        $curSet = (int) $rawSet;
        if ($curSet !== 1 && $curSet !== 2) {
            return [
                'valid' => false,
                'error' => 'Nomor set live tidak valid: harus 1 atau 2.',
            ];
        }
        $normalized['current_set'] = $curSet;
    }

    // Tolak perubahan pada set yang sudah selesai di draft tersimpan
    $isSameDraft = $existing !== null
        && (!isset($draft['id'], $existing['id']) || $draft['id'] === $existing['id']);

    if ($isSameDraft) {
        $prevS1A = (int) ($existing['set1_a'] ?? 0);
        $prevS1B = (int) ($existing['set1_b'] ?? 0);
        $set1Finished = !empty($existing['set1_locked']) || pbdrc_validate_set_score($prevS1A, $prevS1B)['valid'];
        if ($set1Finished && ($parsedScores['set1_a'] !== $prevS1A || $parsedScores['set1_b'] !== $prevS1B)) {
            return [
                'valid' => false,
                'error' => 'Skor Set 1 yang sudah selesai tidak boleh diubah.',
            ];
        }

        $prevS2A = (int) ($existing['set2_a'] ?? 0);
        $prevS2B = (int) ($existing['set2_b'] ?? 0);
        $set2Finished = !empty($existing['set2_locked']) || pbdrc_validate_set_score($prevS2A, $prevS2B)['valid'];
        if ($set2Finished && ($parsedScores['set2_a'] !== $prevS2A || $parsedScores['set2_b'] !== $prevS2B)) {
            return [
                'valid' => false,
                'error' => 'Skor Set 2 yang sudah selesai tidak boleh diubah.',
            ];
        }
    }

    return [
        'valid' => true,
        'normalized' => $normalized,
    ];
}

/**
 * Bentuk draft live_match awal yang sama untuk undian dan setup manual.
 *
 * @param array<int, array{id:string, name:string}> $teamA
 * @param array<int, array{id:string, name:string}> $teamB
 * @param array<int, array{id:string, name:string}> $waiting
 * @return array<string, mixed>
 */
function pbdrc_build_live_match(string $date, array $teamA, array $teamB, array $waiting): array
{
    return [
        'id' => pbdrc_uuid(),
        'date' => $date,
        'team_a' => $teamA,
        'team_b' => $teamB,
        'waiting' => $waiting,
        'current_set' => 1,
        'set1_a' => 0,
        'set1_b' => 0,
        'set1_locked' => false,
        'set2_a' => 0,
        'set2_b' => 0,
        'set2_locked' => false,
        'created_at' => pbdrc_now_iso(),
    ];
}

/**
 * Dispatcher REST API PBDRC.
 */
function pbdrc_handle_api_request(string $method, string $path, array $query = [], ?array $body = null): void
{
    $method = strtoupper($method);
    $path = '/' . trim($path, '/');

    if ($method === 'OPTIONS') {
        http_response_code(204);
        return;
    }

    try {
        $pdo = pbdrc_get_db();

        // GET /api/health
        if ($method === 'GET' && $path === '/api/health') {
            pbdrc_json_response([
                'ok' => true,
                'app' => 'pbdrc',
                'today' => pbdrc_today(),
                'event_version' => pbdrc_get_event_version($pdo),
                'timestamp' => pbdrc_now_iso(),
            ]);
            return;
        }

        // GET /api/bootstrap
        if ($method === 'GET' && $path === '/api/bootstrap') {
            $today = pbdrc_today();
            $date = isset($query['date']) && is_string($query['date']) && $query['date'] !== ''
                ? trim($query['date'])
                : $today;

            if (!pbdrc_valid_date($date)) {
                pbdrc_json_response(['error' => 'Format tanggal tidak valid (YYYY-MM-DD).'], 400);
                return;
            }

            $membersStmt = $pdo->prepare(
                'SELECT id, name, created_at FROM members WHERE active = :active ORDER BY name COLLATE NOCASE ASC'
            );
            $membersStmt->execute([':active' => PBDRC_MEMBER_ACTIVE]);
            $members = $membersStmt->fetchAll();

            $attStmt = $pdo->prepare(
                'SELECT a.id, a.member_id, a.date, a.present, a.resting
                 FROM attendance_days a
                 INNER JOIN members m ON m.id = a.member_id
                 WHERE a.date = :date AND m.active = :active'
            );
            $attStmt->execute([':date' => $date, ':active' => PBDRC_MEMBER_ACTIVE]);
            $attendance = $attStmt->fetchAll();

            pbdrc_json_response([
                'today' => $today,
                'date' => $date,
                'event_version' => pbdrc_get_event_version($pdo),
                'members' => $members,
                'attendance' => $attendance,
                'leaderboard' => pbdrc_compute_leaderboard($pdo),
                'history' => pbdrc_get_history($pdo, null),
                'live_match' => pbdrc_get_live_match($pdo),
            ]);
            return;
        }

        // GET /api/members
        if ($method === 'GET' && $path === '/api/members') {
            $membersStmt = $pdo->prepare(
                'SELECT id, name, created_at FROM members WHERE active = :active ORDER BY name COLLATE NOCASE ASC'
            );
            $membersStmt->execute([':active' => PBDRC_MEMBER_ACTIVE]);
            $members = $membersStmt->fetchAll();
            pbdrc_json_response([
                'members' => $members,
                'event_version' => pbdrc_get_event_version($pdo),
            ]);
            return;
        }

        // POST /api/members
        if ($method === 'POST' && $path === '/api/members') {
            $input = $body ?? pbdrc_read_json_body();
            $name = isset($input['name']) && is_string($input['name']) ? trim($input['name']) : '';
            // Rapikan spasi berlebih di tengah nama
            $name = preg_replace('/\s+/', ' ', $name) ?? $name;

            if ($name === '') {
                pbdrc_json_response(['error' => PBDRC_ERR_MEMBER_NAME_REQUIRED], PBDRC_HTTP_UNPROCESSABLE);
                return;
            }
            $nameLen = function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name);
            if ($nameLen > PBDRC_MEMBER_NAME_MAX_LEN) {
                pbdrc_json_response(['error' => PBDRC_ERR_MEMBER_NAME_TOO_LONG], PBDRC_HTTP_UNPROCESSABLE);
                return;
            }

            $dupStmt = $pdo->prepare('SELECT id, name, created_at, active FROM members WHERE LOWER(name) = LOWER(:name) LIMIT 1');
            $dupStmt->execute([':name' => $name]);
            $existingMember = $dupStmt->fetch();
            if ($existingMember) {
                if ((int) $existingMember['active'] === PBDRC_MEMBER_ACTIVE) {
                    pbdrc_json_response(['error' => 'Nama sudah ada'], PBDRC_HTTP_CONFLICT);
                    return;
                }

                // Reaktivasi anggota nonaktif (soft-deleted) agar riwayat tetap tersambung
                $reactivate = $pdo->prepare('UPDATE members SET active = :active, name = :name WHERE id = :id');
                $reactivate->execute([
                    ':active' => PBDRC_MEMBER_ACTIVE,
                    ':name' => $name,
                    ':id' => $existingMember['id'],
                ]);
                $version = pbdrc_bump_event_version($pdo, PBDRC_EVENT_MEMBER_ADDED);
                pbdrc_json_response([
                    'member' => [
                        'id' => $existingMember['id'],
                        'name' => $name,
                        'created_at' => $existingMember['created_at'],
                    ],
                    'event_version' => $version,
                ], PBDRC_HTTP_CREATED);
                return;
            }

            $id = pbdrc_uuid();
            $now = pbdrc_now_iso();
            $ins = $pdo->prepare('INSERT INTO members (id, name, created_at, active) VALUES (:id, :name, :created_at, :active)');
            $ins->execute([
                ':id' => $id,
                ':name' => $name,
                ':created_at' => $now,
                ':active' => PBDRC_MEMBER_ACTIVE,
            ]);

            $version = pbdrc_bump_event_version($pdo, PBDRC_EVENT_MEMBER_ADDED);
            pbdrc_json_response([
                'member' => [
                    'id' => $id,
                    'name' => $name,
                    'created_at' => $now,
                ],
                'event_version' => $version,
            ], PBDRC_HTTP_CREATED);
            return;
        }

        // PUT /api/members/{id} — ubah nama anggota
        if ($method === 'PUT' && preg_match(PBDRC_MEMBER_ROUTE_PATTERN, $path, $matches)) {
            $memberId = urldecode($matches[1]);
            $findStmt = $pdo->prepare('SELECT id, name, created_at, active FROM members WHERE id = :id AND active = :active LIMIT 1');
            $findStmt->execute([':id' => $memberId, ':active' => PBDRC_MEMBER_ACTIVE]);
            $existing = $findStmt->fetch();
            if (!$existing) {
                pbdrc_json_response(['error' => PBDRC_ERR_MEMBER_NOT_FOUND], PBDRC_HTTP_NOT_FOUND);
                return;
            }

            $input = $body ?? pbdrc_read_json_body();
            $name = isset($input['name']) && is_string($input['name']) ? trim($input['name']) : '';
            $name = preg_replace('/\s+/', ' ', $name) ?? $name;

            if ($name === '') {
                pbdrc_json_response(['error' => PBDRC_ERR_MEMBER_NAME_REQUIRED], PBDRC_HTTP_UNPROCESSABLE);
                return;
            }
            $nameLen = function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name);
            if ($nameLen > PBDRC_MEMBER_NAME_MAX_LEN) {
                pbdrc_json_response(['error' => PBDRC_ERR_MEMBER_NAME_TOO_LONG], PBDRC_HTTP_UNPROCESSABLE);
                return;
            }

            $dupStmt = $pdo->prepare('SELECT id FROM members WHERE LOWER(name) = LOWER(:name) AND id != :id LIMIT 1');
            $dupStmt->execute([':name' => $name, ':id' => $memberId]);
            if ($dupStmt->fetch()) {
                pbdrc_json_response(
                    ['error' => sprintf(PBDRC_ERR_MEMBER_NAME_TAKEN_FMT, $name)],
                    PBDRC_HTTP_CONFLICT
                );
                return;
            }

            $upd = $pdo->prepare('UPDATE members SET name = :name WHERE id = :id');
            $upd->execute([':name' => $name, ':id' => $memberId]);

            $version = pbdrc_bump_event_version($pdo, PBDRC_EVENT_MEMBER_UPDATED);
            pbdrc_json_response([
                'member' => [
                    'id' => $existing['id'],
                    'name' => $name,
                    'created_at' => $existing['created_at'],
                ],
                'event_version' => $version,
            ], PBDRC_HTTP_OK);
            return;
        }

        // DELETE /api/members/{id} — soft delete (active = 0) agar riwayat & poin tetap utuh
        if ($method === 'DELETE' && preg_match(PBDRC_MEMBER_ROUTE_PATTERN, $path, $matches)) {
            $memberId = urldecode($matches[1]);
            $findStmt = $pdo->prepare('SELECT id, name FROM members WHERE id = :id AND active = :active LIMIT 1');
            $findStmt->execute([':id' => $memberId, ':active' => PBDRC_MEMBER_ACTIVE]);
            if (!$findStmt->fetch()) {
                pbdrc_json_response(['error' => PBDRC_ERR_MEMBER_NOT_FOUND], PBDRC_HTTP_NOT_FOUND);
                return;
            }

            $softDel = $pdo->prepare('UPDATE members SET active = :inactive WHERE id = :id');
            $softDel->execute([':inactive' => PBDRC_MEMBER_INACTIVE, ':id' => $memberId]);

            $version = pbdrc_bump_event_version($pdo, PBDRC_EVENT_MEMBER_DELETED);
            pbdrc_json_response([
                'ok' => true,
                'id' => $memberId,
                'event_version' => $version,
            ], PBDRC_HTTP_OK);
            return;
        }

        // GET /api/attendance
        if ($method === 'GET' && $path === '/api/attendance') {
            $date = isset($query['date']) && is_string($query['date']) && $query['date'] !== ''
                ? trim($query['date'])
                : pbdrc_today();
            if (!pbdrc_valid_date($date)) {
                pbdrc_json_response(['error' => 'Format tanggal tidak valid (YYYY-MM-DD).'], 400);
                return;
            }

            $stmt = $pdo->prepare(
                'SELECT a.id, a.member_id, m.name, a.date, a.present, a.resting
                 FROM attendance_days a
                 INNER JOIN members m ON m.id = a.member_id
                 WHERE a.date = :date AND m.active = :active
                 ORDER BY m.name COLLATE NOCASE ASC'
            );
            $stmt->execute([':date' => $date, ':active' => PBDRC_MEMBER_ACTIVE]);

            pbdrc_json_response([
                'date' => $date,
                'attendance' => $stmt->fetchAll(),
                'event_version' => pbdrc_get_event_version($pdo),
            ]);
            return;
        }

        // POST /api/attendance
        if ($method === 'POST' && $path === '/api/attendance') {
            $input = $body ?? pbdrc_read_json_body();
            $memberId = isset($input['member_id']) && is_string($input['member_id']) ? trim($input['member_id']) : '';
            $date = isset($input['date']) && is_string($input['date']) && trim($input['date']) !== ''
                ? trim($input['date'])
                : pbdrc_today();

            if ($memberId === '') {
                pbdrc_json_response(['error' => 'member_id wajib diisi.'], 422);
                return;
            }
            if (!pbdrc_valid_date($date)) {
                pbdrc_json_response(['error' => 'Format tanggal tidak valid (YYYY-MM-DD).'], 400);
                return;
            }

            $chk = $pdo->prepare('SELECT id, name FROM members WHERE id = :id AND active = :active');
            $chk->execute([':id' => $memberId, ':active' => PBDRC_MEMBER_ACTIVE]);
            if (!$chk->fetch()) {
                pbdrc_json_response(['error' => 'Anggota tidak ditemukan.'], 404);
                return;
            }

            $present = !empty($input['present']) ? 1 : 0;
            // Jika tidak hadir, status istirahat otomatis 0; jika hadir, boleh 0 atau 1
            $resting = ($present === 1 && !empty($input['resting'])) ? 1 : 0;

            $upsert = $pdo->prepare(
                'INSERT INTO attendance_days (id, member_id, date, present, resting)
                 VALUES (:id, :member_id, :date, :present, :resting)
                 ON CONFLICT(member_id, date) DO UPDATE SET
                    present = excluded.present,
                    resting = excluded.resting'
            );
            $upsert->execute([
                ':id' => pbdrc_uuid(),
                ':member_id' => $memberId,
                ':date' => $date,
                ':present' => $present,
                ':resting' => $resting,
            ]);

            $version = pbdrc_bump_event_version($pdo, 'attendance_updated');
            pbdrc_json_response([
                'attendance' => [
                    'member_id' => $memberId,
                    'date' => $date,
                    'present' => $present,
                    'resting' => $resting,
                ],
                'event_version' => $version,
            ]);
            return;
        }

        // POST /api/draw
        if ($method === 'POST' && $path === '/api/draw') {
            $input = $body ?? pbdrc_read_json_body();
            $date = isset($input['date']) && is_string($input['date']) && trim($input['date']) !== ''
                ? trim($input['date'])
                : pbdrc_today();
            if (!pbdrc_valid_date($date)) {
                pbdrc_json_response(['error' => 'Format tanggal tidak valid (YYYY-MM-DD).'], 400);
                return;
            }

            $draw = pbdrc_draw_teams($pdo, $date);
            if (!$draw['ok']) {
                pbdrc_json_response(['error' => $draw['error']], 422);
                return;
            }

            $liveMatch = pbdrc_build_live_match($date, $draw['team_a'], $draw['team_b'], $draw['waiting']);

            pbdrc_set_live_match($pdo, $liveMatch);
            $version = pbdrc_bump_event_version($pdo, 'team_drawn');

            pbdrc_json_response([
                'live_match' => $liveMatch,
                'event_version' => $version,
            ]);
            return;
        }

        // POST /api/manual-match — setup tim manual dari pool hadir & siap yang sama dengan undian
        if ($method === 'POST' && $path === '/api/manual-match') {
            $input = $body ?? pbdrc_read_json_body();
            $date = isset($input['date']) && is_string($input['date']) && trim($input['date']) !== ''
                ? trim($input['date'])
                : pbdrc_today();
            if (!pbdrc_valid_date($date)) {
                pbdrc_json_response(['error' => 'Format tanggal tidak valid (YYYY-MM-DD).'], 400);
                return;
            }

            if (!empty(pbdrc_get_live_match($pdo))) {
                pbdrc_json_response(
                    ['error' => 'Masih ada match yang berjalan. Selesaikan atau batalkan match itu dulu.'],
                    PBDRC_HTTP_CONFLICT
                );
                return;
            }

            $manual = pbdrc_manual_teams($pdo, $date, $input['team_a'] ?? null, $input['team_b'] ?? null);
            if (!$manual['ok']) {
                pbdrc_json_response(['error' => $manual['error']], PBDRC_HTTP_UNPROCESSABLE);
                return;
            }

            $liveMatch = pbdrc_build_live_match($date, $manual['team_a'], $manual['team_b'], $manual['waiting']);

            pbdrc_set_live_match($pdo, $liveMatch);
            $version = pbdrc_bump_event_version($pdo, 'team_drawn');

            pbdrc_json_response([
                'live_match' => $liveMatch,
                'event_version' => $version,
            ]);
            return;
        }

        // GET /api/live
        if ($method === 'GET' && $path === '/api/live') {
            pbdrc_json_response([
                'live_match' => pbdrc_get_live_match($pdo),
                'event_version' => pbdrc_get_event_version($pdo),
            ]);
            return;
        }

        // POST /api/live
        if ($method === 'POST' && $path === '/api/live') {
            $input = $body ?? pbdrc_read_json_body();
            $liveMatch = $input['live_match'] ?? null;
            if ($liveMatch !== null && !is_array($liveMatch)) {
                pbdrc_json_response(['error' => 'Format live_match tidak valid.'], 422);
                return;
            }

            if (is_array($liveMatch)) {
                $existingLive = pbdrc_get_live_match($pdo);
                $liveValidation = pbdrc_validate_live_match_draft($liveMatch, $existingLive);
                if (!$liveValidation['valid']) {
                    pbdrc_json_response(['error' => $liveValidation['error']], 422);
                    return;
                }
                $liveMatch = $liveValidation['normalized'];
            }

            pbdrc_set_live_match($pdo, $liveMatch);
            $version = pbdrc_bump_event_version($pdo, 'live_score_updated');

            pbdrc_json_response([
                'live_match' => $liveMatch,
                'event_version' => $version,
            ]);
            return;
        }

        // GET /api/leaderboard
        if ($method === 'GET' && $path === '/api/leaderboard') {
            $lb = pbdrc_compute_leaderboard($pdo);
            pbdrc_json_response([
                'pairs' => $lb['pairs'],
                'individuals' => $lb['individuals'],
                'event_version' => pbdrc_get_event_version($pdo),
            ]);
            return;
        }

        // GET /api/matches
        if ($method === 'GET' && $path === '/api/matches') {
            $dateFilter = isset($query['date']) && is_string($query['date']) && trim($query['date']) !== ''
                ? trim($query['date'])
                : null;
            if ($dateFilter !== null && !pbdrc_valid_date($dateFilter)) {
                pbdrc_json_response(['error' => 'Format tanggal filter tidak valid (YYYY-MM-DD).'], 400);
                return;
            }

            $history = pbdrc_get_history($pdo, $dateFilter);
            pbdrc_json_response([
                'date' => $dateFilter,
                'matches' => $history['matches'],
                'dates' => $history['dates'],
                'event_version' => pbdrc_get_event_version($pdo),
            ]);
            return;
        }

        // POST /api/matches
        if ($method === 'POST' && $path === '/api/matches') {
            $input = $body ?? pbdrc_read_json_body();
            $validation = pbdrc_validate_match_payload($input);
            if (!$validation['valid']) {
                pbdrc_json_response(['error' => $validation['error']], 422);
                return;
            }

            $data = $validation['normalized'];

            // Pastikan keempat pemain terdaftar di tabel members
            $playerIds = [$data['team_a_1'], $data['team_a_2'], $data['team_b_1'], $data['team_b_2']];
            $placeholders = implode(',', array_fill(0, 4, '?'));
            $chk = $pdo->prepare("SELECT id, name FROM members WHERE id IN ($placeholders)");
            $chk->execute($playerIds);
            $foundMembers = [];
            foreach ($chk->fetchAll() as $row) {
                $foundMembers[$row['id']] = $row['name'];
            }
            if (count($foundMembers) !== 4) {
                pbdrc_json_response(['error' => 'Salah satu atau lebih pemain tidak terdaftar di daftar anggota.'], 422);
                return;
            }

            $matchId = pbdrc_uuid();
            $now = pbdrc_now_iso();

            $pdo->beginTransaction();
            try {
                $ins = $pdo->prepare(
                    'INSERT INTO matches (
                        id, date, team_a_1, team_a_2, team_b_1, team_b_2,
                        set_count, set1_a, set1_b, set2_a, set2_b, created_at
                     ) VALUES (
                        :id, :date, :a1, :a2, :b1, :b2,
                        :set_count, :s1a, :s1b, :s2a, :s2b, :created_at
                     )'
                );
                $ins->execute([
                    ':id' => $matchId,
                    ':date' => $data['date'],
                    ':a1' => $data['team_a_1'],
                    ':a2' => $data['team_a_2'],
                    ':b1' => $data['team_b_1'],
                    ':b2' => $data['team_b_2'],
                    ':set_count' => $data['set_count'],
                    ':s1a' => $data['set1_a'],
                    ':s1b' => $data['set1_b'],
                    ':s2a' => $data['set2_a'],
                    ':s2b' => $data['set2_b'],
                    ':created_at' => $now,
                ]);

                // Bersihkan draft live_match setelah match tersimpan
                pbdrc_set_live_match($pdo, null);
                $version = pbdrc_bump_event_version($pdo, 'match_saved');
                $pdo->commit();
            } catch (Throwable $txErr) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $txErr;
            }

            $outcome = pbdrc_match_outcome($data);
            $savedMatch = array_merge($data, [
                'id' => $matchId,
                'created_at' => $now,
                'team_a_1_name' => $foundMembers[$data['team_a_1']],
                'team_a_2_name' => $foundMembers[$data['team_a_2']],
                'team_b_1_name' => $foundMembers[$data['team_b_1']],
                'team_b_2_name' => $foundMembers[$data['team_b_2']],
                'wins_a' => $outcome['wins_a'],
                'wins_b' => $outcome['wins_b'],
                'is_draw' => $outcome['is_draw'],
                'result_label' => $outcome['result_label'],
            ]);

            pbdrc_json_response([
                'match' => $savedMatch,
                'leaderboard' => pbdrc_compute_leaderboard($pdo),
                'event_version' => $version,
            ], 201);
            return;
        }

        pbdrc_json_response(['error' => 'Endpoint tidak ditemukan: ' . $method . ' ' . $path], 404);
    } catch (PDOException $e) {
        if (str_contains(strtolower($e->getMessage()), 'unique')) {
            pbdrc_json_response(['error' => 'Nama sudah ada'], 409);
            return;
        }
        error_log('[PBDRC][PDOException] ' . $e->getMessage());
        pbdrc_json_response(['error' => 'Terjadi kesalahan server. Silakan coba lagi.'], 500);
    } catch (Throwable $e) {
        error_log('[PBDRC][Throwable] ' . $e->getMessage());
        pbdrc_json_response(['error' => 'Terjadi kesalahan server. Silakan coba lagi.'], 500);
    }
}
