<?php
declare(strict_types=1);

/**
 * Aturan validasi skor badminton PBDRC (SUMBER KEBENARAN di backend PHP).
 *
 * - Rally point 21 per set.
 * - Normal (tanpa deuce): pemenang tepat 21, kalah <= 19 (selisih >= 2).
 * - Deuce (20-20 ke atas): selisih tepat 2 tanpa cap (mis. 22-20, 24-22, 31-29 sah).
 * - Match normal: 2 set (hasil 1-1 = Seri, masing-masing pasangan +1 poin).
 * - Match pengecualian: 1 set (pemenang set +1 poin, set2_* wajib NULL).
 */

/**
 * Validasi satu set skor.
 *
 * @param mixed $rawA
 * @param mixed $rawB
 * @return array{valid:bool, error?:string, a?:int, b?:int, winner?:string, deuce?:bool}
 */
function pbdrc_validate_set_score($rawA, $rawB): array
{
    if (!is_int($rawA) && !(is_string($rawA) && preg_match('/^\d+$/', $rawA))) {
        return ['valid' => false, 'error' => 'Skor tidak valid: skor harus berupa angka bulat tidak negatif'];
    }
    if (!is_int($rawB) && !(is_string($rawB) && preg_match('/^\d+$/', $rawB))) {
        return ['valid' => false, 'error' => 'Skor tidak valid: skor harus berupa angka bulat tidak negatif'];
    }

    $a = (int) $rawA;
    $b = (int) $rawB;

    if ($a < 0 || $b < 0) {
        return ['valid' => false, 'error' => 'Skor tidak valid: skor harus berupa angka bulat tidak negatif'];
    }

    if ($a === $b) {
        return ['valid' => false, 'error' => 'Skor tidak valid: skor set tidak boleh seri'];
    }

    $winner = max($a, $b);
    $loser = min($a, $b);
    $diff = $winner - $loser;

    if ($winner < 21) {
        return ['valid' => false, 'error' => 'Skor tidak valid: pemenang set harus mencapai minimal 21 poin'];
    }

    if ($diff < 2) {
        return ['valid' => false, 'error' => 'Skor tidak valid: pemenang set harus unggul minimal 2 poin'];
    }

    if ($loser < 20 && $winner !== 21) {
        return ['valid' => false, 'error' => 'Skor tidak valid: tanpa deuce (20-20), set berakhir tepat di poin 21'];
    }

    if ($loser >= 20 && $diff !== 2) {
        return ['valid' => false, 'error' => 'Skor tidak valid: pada deuce (20-20 ke atas), selisih skor akhir harus tepat 2 poin'];
    }

    return [
        'valid' => true,
        'a' => $a,
        'b' => $b,
        'winner' => $a > $b ? 'A' : 'B',
        'deuce' => $loser >= 20,
    ];
}

/**
 * Validasi payload lengkap satu match (1 set pengecualian atau 2 set normal).
 *
 * @param array<string, mixed> $payload
 * @return array{valid:bool, error?:string, normalized?:array<string, mixed>}
 */
function pbdrc_validate_match_payload(array $payload): array
{
    $date = isset($payload['date']) && is_string($payload['date']) && trim($payload['date']) !== ''
        ? trim($payload['date'])
        : pbdrc_today();

    if (!pbdrc_valid_date($date)) {
        return ['valid' => false, 'error' => 'Format tanggal tidak valid (harus YYYY-MM-DD).'];
    }

    $playerKeys = ['team_a_1', 'team_a_2', 'team_b_1', 'team_b_2'];
    $players = [];
    foreach ($playerKeys as $k) {
        if (!isset($payload[$k]) || !is_string($payload[$k]) || trim($payload[$k]) === '') {
            return ['valid' => false, 'error' => 'Keempat pemain (Tim A dan Tim B) wajib diisi.'];
        }
        $players[$k] = trim($payload[$k]);
    }

    if (count(array_unique(array_values($players))) !== 4) {
        return ['valid' => false, 'error' => 'Satu match wajib memiliki 4 pemain berbeda (tidak boleh ada pemain ganda).'];
    }

    $setCountRaw = $payload['set_count'] ?? 2;
    if (!is_int($setCountRaw) && !(is_string($setCountRaw) && preg_match('/^[12]$/', $setCountRaw))) {
        return ['valid' => false, 'error' => 'Jumlah set harus 1 (pengecualian) atau 2 (normal).'];
    }
    $setCount = (int) $setCountRaw;
    if ($setCount !== 1 && $setCount !== 2) {
        return ['valid' => false, 'error' => 'Jumlah set harus 1 (pengecualian) atau 2 (normal).'];
    }

    $s1 = pbdrc_validate_set_score($payload['set1_a'] ?? null, $payload['set1_b'] ?? null);
    if (!$s1['valid']) {
        return ['valid' => false, 'error' => 'Set 1 — ' . $s1['error']];
    }

    $set2A = null;
    $set2B = null;

    if ($setCount === 2) {
        $s2 = pbdrc_validate_set_score($payload['set2_a'] ?? null, $payload['set2_b'] ?? null);
        if (!$s2['valid']) {
            return ['valid' => false, 'error' => 'Set 2 — ' . $s2['error']];
        }
        $set2A = $s2['a'];
        $set2B = $s2['b'];
    } else {
        if (isset($payload['set2_a']) && $payload['set2_a'] !== null && $payload['set2_a'] !== '') {
            return ['valid' => false, 'error' => 'Match 1 set tidak boleh mengisi skor Set 2.'];
        }
        if (isset($payload['set2_b']) && $payload['set2_b'] !== null && $payload['set2_b'] !== '') {
            return ['valid' => false, 'error' => 'Match 1 set tidak boleh mengisi skor Set 2.'];
        }
    }

    return [
        'valid' => true,
        'normalized' => [
            'date' => $date,
            'team_a_1' => $players['team_a_1'],
            'team_a_2' => $players['team_a_2'],
            'team_b_1' => $players['team_b_1'],
            'team_b_2' => $players['team_b_2'],
            'set_count' => $setCount,
            'set1_a' => $s1['a'],
            'set1_b' => $s1['b'],
            'set2_a' => $set2A,
            'set2_b' => $set2B,
        ],
    ];
}

/**
 * Menghitung ringkasan pemenang set dan label hasil untuk satu baris match.
 *
 * @param array<string, mixed> $match
 * @return array{wins_a:int, wins_b:int, is_draw:bool, result_label:string}
 */
function pbdrc_match_outcome(array $match): array
{
    $setCount = (int) $match['set_count'];
    $winsA = ((int) $match['set1_a'] > (int) $match['set1_b']) ? 1 : 0;
    $winsB = 1 - $winsA;

    if ($setCount === 2 && $match['set2_a'] !== null && $match['set2_b'] !== null) {
        if ((int) $match['set2_a'] > (int) $match['set2_b']) {
            $winsA++;
        } else {
            $winsB++;
        }
    }

    $isDraw = ($setCount === 2 && $winsA === 1 && $winsB === 1);
    if ($isDraw) {
        $label = 'Seri 1-1';
    } elseif ($setCount === 1) {
        $label = $winsA === 1 ? 'Tim A Menang (1-0)' : 'Tim B Menang (0-1)';
    } else {
        $label = $winsA === 2 ? 'Tim A Menang (2-0)' : 'Tim B Menang (0-2)';
    }

    return [
        'wins_a' => $winsA,
        'wins_b' => $winsB,
        'is_draw' => $isDraw,
        'result_label' => $label,
    ];
}
