<?php
declare(strict_types=1);

require_once __DIR__ . '/scoring.php';
require_once __DIR__ . '/draw.php';

/**
 * Perhitungan derived Leaderboard Pasangan (ranking utama) + Statistik per Orang (info pendukung)
 * + Riwayat Match.
 *
 * Semua angka dihitung langsung dari tabel `matches` dan `attendance_days` (bukan disimpan terpisah),
 * sehingga 0% risiko selisih antara leaderboard dan riwayat (PRD Seksi 7, F6, F7, AC-008, AC-009, AC-011).
 */

/**
 * @return array{pairs:array<int, array<string, mixed>>, individuals:array<int, array<string, mixed>>}
 */
function pbdrc_compute_leaderboard(PDO $pdo): array
{
    $membersRows = $pdo->query(
        'SELECT id, name, created_at, active FROM members ORDER BY name COLLATE NOCASE ASC'
    )->fetchAll();

    $memberNames = [];
    $memberActive = [];
    $individualsMap = [];
    foreach ($membersRows as $m) {
        $memberNames[$m['id']] = $m['name'];
        $memberActive[$m['id']] = (int) $m['active'];
        $individualsMap[$m['id']] = [
            'id' => $m['id'],
            'name' => $m['name'],
            'sets_won' => 0,
            'matches_played' => 0,
            'attendance_days' => 0,
        ];
    }

    // Hitung jumlah hari hadir berbeda (present = 1) per anggota (terpisah dari poin kemenangan)
    $attRows = $pdo->query(
        'SELECT member_id, COUNT(DISTINCT date) AS days_count
         FROM attendance_days
         WHERE present = 1
         GROUP BY member_id'
    )->fetchAll();

    foreach ($attRows as $row) {
        $mid = $row['member_id'];
        if (isset($individualsMap[$mid])) {
            $individualsMap[$mid]['attendance_days'] = (int) $row['days_count'];
        }
    }

    // Akumulasi semua match lintas hari (TANPA reset harian!)
    $matches = $pdo->query(
        'SELECT id, date, team_a_1, team_a_2, team_b_1, team_b_2, set_count, set1_a, set1_b, set2_a, set2_b
         FROM matches'
    )->fetchAll();

    $pairsMap = [];

    $ensurePair = function (string $id1, string $id2) use (&$pairsMap, $memberNames): string {
        $key = pbdrc_canonical_pair_key($id1, $id2);
        if (!isset($pairsMap[$key])) {
            $n1 = $memberNames[$id1] ?? $id1;
            $n2 = $memberNames[$id2] ?? $id2;
            // Urutkan nama pasangan alfabetis agar selalu konsisten (Andi & Budi)
            if (strcasecmp($n1, $n2) > 0) {
                [$id1, $id2] = [$id2, $id1];
                [$n1, $n2] = [$n2, $n1];
            }
            $pairsMap[$key] = [
                'pair_key' => $key,
                'player_1_id' => $id1,
                'player_2_id' => $id2,
                'player_1_name' => $n1,
                'player_2_name' => $n2,
                'pair_name' => $n1 . ' & ' . $n2,
                'points' => 0,         // 1 set menang = 1 poin
                'sets_won' => 0,
                'sets_lost' => 0,
                'sets_played' => 0,
                'matches_played' => 0,
            ];
        }
        return $key;
    };

    foreach ($matches as $m) {
        $setCount = (int) $m['set_count'];
        $outcome = pbdrc_match_outcome($m);
        $winsA = $outcome['wins_a'];
        $winsB = $outcome['wins_b'];

        $keyA = $ensurePair($m['team_a_1'], $m['team_a_2']);
        $keyB = $ensurePair($m['team_b_1'], $m['team_b_2']);

        $pairsMap[$keyA]['matches_played']++;
        $pairsMap[$keyA]['sets_played'] += $setCount;
        $pairsMap[$keyA]['sets_won'] += $winsA;
        $pairsMap[$keyA]['sets_lost'] += $winsB;
        $pairsMap[$keyA]['points'] += $winsA;

        $pairsMap[$keyB]['matches_played']++;
        $pairsMap[$keyB]['sets_played'] += $setCount;
        $pairsMap[$keyB]['sets_won'] += $winsB;
        $pairsMap[$keyB]['sets_lost'] += $winsA;
        $pairsMap[$keyB]['points'] += $winsB;

        // Statistik individu (pendukung)
        foreach ([$m['team_a_1'], $m['team_a_2']] as $pid) {
            if (isset($individualsMap[$pid])) {
                $individualsMap[$pid]['matches_played']++;
                $individualsMap[$pid]['sets_won'] += $winsA;
            }
        }
        foreach ([$m['team_b_1'], $m['team_b_2']] as $pid) {
            if (isset($individualsMap[$pid])) {
                $individualsMap[$pid]['matches_played']++;
                $individualsMap[$pid]['sets_won'] += $winsB;
            }
        }
    }

    $pairs = array_values($pairsMap);
    usort($pairs, static function (array $x, array $y): int {
        if ($y['points'] !== $x['points']) {
            return $y['points'] <=> $x['points'];
        }
        $rateX = $x['sets_played'] > 0 ? ($x['sets_won'] / $x['sets_played']) : 0.0;
        $rateY = $y['sets_played'] > 0 ? ($y['sets_won'] / $y['sets_played']) : 0.0;
        if (abs($rateY - $rateX) > 0.0001) {
            return $rateY <=> $rateX;
        }
        if ($y['matches_played'] !== $x['matches_played']) {
            return $y['matches_played'] <=> $x['matches_played'];
        }
        return strcasecmp($x['pair_name'], $y['pair_name']);
    });

    // Statistik per orang diurutkan alfabetis A-Z (bukan ranking!)
    // Anggota nonaktif yang belum pernah main (mis. akun testing) tidak ditampilkan;
    // anggota nonaktif yang pernah main tetap tampil agar riwayat & poinnya utuh.
    $inactiveFlag = defined('PBDRC_MEMBER_INACTIVE') ? PBDRC_MEMBER_INACTIVE : 0;
    $individuals = [];
    foreach ($individualsMap as $memberId => $individual) {
        $isInactive = ($memberActive[$memberId] ?? $inactiveFlag) === $inactiveFlag;
        if ($isInactive && $individual['matches_played'] === 0) {
            continue;
        }
        $individuals[] = $individual;
    }

    return [
        'pairs' => $pairs,
        'individuals' => $individuals,
    ];
}

/**
 * Mengambil riwayat match (semua hari atau filter per tanggal YYYY-MM-DD).
 *
 * @return array{matches:array<int, array<string, mixed>>, dates:array<int, string>}
 */
function pbdrc_get_history(PDO $pdo, ?string $dateFilter = null): array
{
    $dates = $pdo->query(
        'SELECT DISTINCT date FROM matches ORDER BY date DESC'
    )->fetchAll(PDO::FETCH_COLUMN);

    $sql = 'SELECT m.*,
                ma1.name AS team_a_1_name,
                ma2.name AS team_a_2_name,
                mb1.name AS team_b_1_name,
                mb2.name AS team_b_2_name
            FROM matches m
            INNER JOIN members ma1 ON ma1.id = m.team_a_1
            INNER JOIN members ma2 ON ma2.id = m.team_a_2
            INNER JOIN members mb1 ON mb1.id = m.team_b_1
            INNER JOIN members mb2 ON mb2.id = m.team_b_2';

    $params = [];
    if ($dateFilter !== null && $dateFilter !== '') {
        $sql .= ' WHERE m.date = :date';
        $params[':date'] = $dateFilter;
    }
    $sql .= ' ORDER BY m.date DESC, m.created_at DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $enriched = [];
    foreach ($rows as $row) {
        $outcome = pbdrc_match_outcome($row);
        $row['set_count'] = (int) $row['set_count'];
        $row['set1_a'] = (int) $row['set1_a'];
        $row['set1_b'] = (int) $row['set1_b'];
        $row['set2_a'] = $row['set2_a'] !== null ? (int) $row['set2_a'] : null;
        $row['set2_b'] = $row['set2_b'] !== null ? (int) $row['set2_b'] : null;
        $row['wins_a'] = $outcome['wins_a'];
        $row['wins_b'] = $outcome['wins_b'];
        $row['is_draw'] = $outcome['is_draw'];
        $row['result_label'] = $outcome['result_label'];
        $enriched[] = $row;
    }

    return [
        'matches' => $enriched,
        'dates' => array_values($dates),
    ];
}
