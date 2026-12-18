<?php
declare(strict_types=1);

/**
 * Logika pembentukan tim ganda 2v2: undian random (REQ-003, REQ-010, REQ-018, F2, F5)
 * dan setup manual dari pool pemain yang sama.
 */

if (!defined('PBDRC_MIN_READY_PLAYERS')) {
    define('PBDRC_MIN_READY_PLAYERS', 4);
}

function pbdrc_canonical_pair_key(string $id1, string $id2): string
{
    return strcmp($id1, $id2) <= 0 ? ($id1 . ':' . $id2) : ($id2 . ':' . $id1);
}

/**
 * Mengacak array dengan Fisher-Yates menggunakan random_int (kriptografis).
 *
 * @param array<int, mixed> $items
 * @return array<int, mixed>
 */
function pbdrc_shuffle_secure(array $items): array
{
    $arr = array_values($items);
    $n = count($arr);
    for ($i = $n - 1; $i > 0; $i--) {
        $j = random_int(0, $i);
        $tmp = $arr[$i];
        $arr[$i] = $arr[$j];
        $arr[$j] = $tmp;
    }
    return $arr;
}

/**
 * Pool pemain hari itu: anggota aktif yang hadir, dipisah antara yang siap
 * main (resting = 0) dan total yang hadir. Dipakai undian dan setup manual
 * agar aturan pool-nya selalu sama persis.
 *
 * @return array{total_members:int, present_count:int, ready:array<int, array{id:string, name:string}>}
 */
function pbdrc_ready_pool(PDO $pdo, string $date): array
{
    $activeFlag = defined('PBDRC_MEMBER_ACTIVE') ? PBDRC_MEMBER_ACTIVE : 1;
    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM members WHERE active = :active');
    $countStmt->execute([':active' => $activeFlag]);
    $totalMembers = (int) $countStmt->fetchColumn();

    $stmt = $pdo->prepare(
        'SELECT m.id, m.name, a.resting
         FROM attendance_days a
         INNER JOIN members m ON m.id = a.member_id
         WHERE a.date = :date AND a.present = 1 AND m.active = :active
         ORDER BY m.name COLLATE NOCASE ASC'
    );
    $stmt->execute([':date' => $date, ':active' => $activeFlag]);
    $presentRows = $stmt->fetchAll();

    $ready = [];
    foreach ($presentRows as $row) {
        if ((int) $row['resting'] === 0) {
            $ready[] = ['id' => $row['id'], 'name' => $row['name']];
        }
    }

    return [
        'total_members' => $totalMembers,
        'present_count' => count($presentRows),
        'ready' => $ready,
    ];
}

/**
 * Pesan error pool yang sama untuk undian dan setup manual, atau null bila
 * pool cukup untuk membentuk match 2v2.
 *
 * @param array{total_members:int, present_count:int, ready:array<int, mixed>} $pool
 */
function pbdrc_ready_pool_error(array $pool): ?string
{
    if ($pool['total_members'] === 0) {
        return 'Belum ada anggota. Tambah anggota dulu.';
    }

    if ($pool['present_count'] > 0 && count($pool['ready']) === 0) {
        return 'Semua pemain hadir sedang istirahat.';
    }

    if (count($pool['ready']) < PBDRC_MIN_READY_PLAYERS) {
        return 'Butuh minimal ' . PBDRC_MIN_READY_PLAYERS
            . ' pemain siap main (saat ini siap: ' . count($pool['ready']) . ' orang).';
    }

    return null;
}

/**
 * Melakukan undian 2v2 dari daftar pemain hadir yang tidak sedang istirahat.
 *
 * @return array{ok:bool, error?:string, team_a?:array, team_b?:array, waiting?:array}
 */
function pbdrc_draw_teams(PDO $pdo, string $date): array
{
    $pool = pbdrc_ready_pool($pdo, $date);
    $poolError = pbdrc_ready_pool_error($pool);
    if ($poolError !== null) {
        return ['ok' => false, 'error' => $poolError];
    }
    $ready = $pool['ready'];

    $shuffled = pbdrc_shuffle_secure($ready);
    $selected = array_slice($shuffled, 0, 4);
    $waiting = array_slice($shuffled, 4);

    // Ambil pasangan match terakhir (REQ-018: hindari pasangan persis sama berturut-turut bila ada alternatif)
    $prevPairs = [];
    $lastMatch = $pdo->query(
        'SELECT team_a_1, team_a_2, team_b_1, team_b_2 FROM matches ORDER BY created_at DESC LIMIT 1'
    )->fetch();

    if ($lastMatch) {
        $prevPairs[] = pbdrc_canonical_pair_key($lastMatch['team_a_1'], $lastMatch['team_a_2']);
        $prevPairs[] = pbdrc_canonical_pair_key($lastMatch['team_b_1'], $lastMatch['team_b_2']);
    }

    // 3 kemungkinan pembagian 2v2 dari 4 pemain yang terpilih
    $splits = [
        [[$selected[0], $selected[1]], [$selected[2], $selected[3]]],
        [[$selected[0], $selected[2]], [$selected[1], $selected[3]]],
        [[$selected[0], $selected[3]], [$selected[1], $selected[2]]],
    ];
    $splits = pbdrc_shuffle_secure($splits);

    $chosen = $splits[0];
    if (!empty($prevPairs)) {
        foreach ($splits as $candidate) {
            $kA = pbdrc_canonical_pair_key($candidate[0][0]['id'], $candidate[0][1]['id']);
            $kB = pbdrc_canonical_pair_key($candidate[1][0]['id'], $candidate[1][1]['id']);
            if (!in_array($kA, $prevPairs, true) && !in_array($kB, $prevPairs, true)) {
                $chosen = $candidate;
                break;
            }
        }
    }

    return [
        'ok' => true,
        'team_a' => $chosen[0],
        'team_b' => $chosen[1],
        'waiting' => $waiting,
    ];
}

/**
 * Membentuk tim 2v2 secara manual dari empat pemain pilihan.
 *
 * Pemain wajib berasal dari pool yang sama dengan undian (anggota aktif,
 * hadir hari itu, tidak istirahat). Pemain siap lain yang tidak terpilih
 * otomatis menjadi daftar menunggu. Hasilnya berbentuk sama persis dengan
 * hasil undian dan tidak ditandai sebagai manual.
 *
 * @param mixed $teamAIds Daftar id pemain Tim A (tepat 2)
 * @param mixed $teamBIds Daftar id pemain Tim B (tepat 2)
 * @return array{ok:bool, error?:string, team_a?:array, team_b?:array, waiting?:array}
 */
function pbdrc_manual_teams(PDO $pdo, string $date, mixed $teamAIds, mixed $teamBIds): array
{
    $normalizeTeam = static function (mixed $ids): ?array {
        if (!is_array($ids) || count($ids) !== 2) {
            return null;
        }
        $normalized = [];
        foreach (array_values($ids) as $id) {
            if (!is_string($id) || trim($id) === '') {
                return null;
            }
            $normalized[] = trim($id);
        }
        return $normalized;
    };

    $teamA = $normalizeTeam($teamAIds);
    $teamB = $normalizeTeam($teamBIds);
    if ($teamA === null || $teamB === null) {
        return ['ok' => false, 'error' => 'Pilih tepat 2 pemain untuk Tim A dan 2 pemain untuk Tim B.'];
    }

    $selectedIds = array_merge($teamA, $teamB);
    if (count(array_unique($selectedIds)) !== PBDRC_MIN_READY_PLAYERS) {
        return ['ok' => false, 'error' => 'Empat pemain yang dipilih harus berbeda.'];
    }

    $pool = pbdrc_ready_pool($pdo, $date);
    $poolError = pbdrc_ready_pool_error($pool);
    if ($poolError !== null) {
        return ['ok' => false, 'error' => $poolError];
    }

    $readyById = [];
    foreach ($pool['ready'] as $player) {
        $readyById[$player['id']] = $player;
    }

    foreach ($selectedIds as $playerId) {
        if (!isset($readyById[$playerId])) {
            return [
                'ok' => false,
                'error' => 'Pemain terpilih harus hadir dan siap main (tidak istirahat).',
            ];
        }
    }

    $waiting = [];
    foreach ($pool['ready'] as $player) {
        if (!in_array($player['id'], $selectedIds, true)) {
            $waiting[] = $player;
        }
    }

    return [
        'ok' => true,
        'team_a' => [$readyById[$teamA[0]], $readyById[$teamA[1]]],
        'team_b' => [$readyById[$teamB[0]], $readyById[$teamB[1]]],
        'waiting' => $waiting,
    ];
}
