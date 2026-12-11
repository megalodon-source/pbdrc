<?php
declare(strict_types=1);

/**
 * Logika pengundian tim ganda 2v2 secara random (REQ-003, REQ-010, REQ-018, F2, F5).
 */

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
 * Melakukan undian 2v2 dari daftar pemain hadir yang tidak sedang istirahat.
 *
 * @return array{ok:bool, error?:string, team_a?:array, team_b?:array, waiting?:array}
 */
function pbdrc_draw_teams(PDO $pdo, string $date): array
{
    $activeFlag = defined('PBDRC_MEMBER_ACTIVE') ? PBDRC_MEMBER_ACTIVE : 1;
    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM members WHERE active = :active');
    $countStmt->execute([':active' => $activeFlag]);
    $totalMembers = (int) $countStmt->fetchColumn();
    if ($totalMembers === 0) {
        return ['ok' => false, 'error' => 'Belum ada anggota. Tambah anggota dulu.'];
    }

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

    if (count($presentRows) > 0 && count($ready) === 0) {
        return ['ok' => false, 'error' => 'Semua pemain hadir sedang istirahat.'];
    }

    if (count($ready) < 4) {
        return [
            'ok' => false,
            'error' => 'Butuh minimal 4 pemain siap main (saat ini siap: ' . count($ready) . ' orang).',
        ];
    }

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
