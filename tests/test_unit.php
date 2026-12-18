<?php
declare(strict_types=1);

/**
 * Automated Unit & API Logic Tests — PBDRC (PRD v1.5 Seksi 11: AC-001 .. AC-012)
 * Jalankan: php -d extension=pdo_sqlite tests/test_unit.php
 */

// Buffer output utama sejak awal agar echo hasil assert tidak memicu headers_sent()
// sehingga http_response_code() di call_api() tetap akurat meski output_buffering=Off.
ob_start();

$tmpDb = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pbdrc_unit_' . bin2hex(random_bytes(4)) . '.db';
putenv('PBDRC_DB_PATH=' . $tmpDb);
putenv('PBDRC_TZ=Asia/Makassar');

require_once dirname(__DIR__) . '/api/router.php';

$passed = 0;
$failed = 0;

function assert_true(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
}

function call_api(string $method, string $path, array $query = [], ?array $body = null): array
{
    http_response_code(200);
    ob_start();
    pbdrc_handle_api_request($method, $path, $query, $body);
    $raw = (string) ob_get_clean();
    $code = http_response_code();
    $json = json_decode($raw, true);
    return [
        'status' => $code,
        'body' => is_array($json) ? $json : ['raw' => $raw],
    ];
}

try {
    // --- AC-001: Tambah anggota unik & tolak duplikat (beda kapitalisasi) ---
    $rEmptyDraw = call_api('POST', '/api/draw', [], ['date' => '2026-12-10']);
    assert_true($rEmptyDraw['status'] === 422, 'F1 edge case: undian saat anggota kosong ditolak');

    $names = ['Andi', 'Budi', 'Cici', 'Dedi', 'Eka', 'Fajar', 'Gita', 'Hadi', 'Indra'];
    $memberIds = [];
    foreach ($names as $n) {
        $res = call_api('POST', '/api/members', [], ['name' => $n]);
        assert_true($res['status'] === 201 && $res['body']['member']['name'] === $n, "AC-001: tambah anggota {$n}");
        $memberIds[$n] = $res['body']['member']['id'];
    }

    $dupExact = call_api('POST', '/api/members', [], ['name' => 'Andi']);
    assert_true($dupExact['status'] === 409, 'AC-001: nama duplikat persis ditolak');
    $dupCase = call_api('POST', '/api/members', [], ['name' => 'aNdI']);
    assert_true($dupCase['status'] === 409, 'AC-001: nama duplikat beda kapitalisasi ditolak');

    $listRes = call_api('GET', '/api/members');
    assert_true(count($listRes['body']['members']) === count($names), 'AC-001: semua anggota langsung tampil di daftar');

    // --- AC-002 & AC-003: Hadir hari itu & undian 4..8 pemain, < 4 ditolak ---
    $day1 = '2026-12-10';
    foreach (['Andi', 'Budi', 'Cici'] as $n) {
        call_api('POST', '/api/attendance', [], ['member_id' => $memberIds[$n], 'date' => $day1, 'present' => 1, 'resting' => 0]);
    }
    $draw3 = call_api('POST', '/api/draw', [], ['date' => $day1]);
    assert_true($draw3['status'] === 422 && str_contains($draw3['body']['error'], 'minimal 4'), 'AC-003: undian < 4 pemain siap ditolak dengan pesan jelas');

    // Tambah pemain ke-4 (Dedi) -> hadir = 4, siap = 4
    call_api('POST', '/api/attendance', [], ['member_id' => $memberIds['Dedi'], 'date' => $day1, 'present' => 1, 'resting' => 0]);
    $draw4 = call_api('POST', '/api/draw', [], ['date' => $day1]);
    assert_true($draw4['status'] === 200, 'AC-003: undian 4 pemain berhasil');
    $lm4 = $draw4['body']['live_match'];
    $picked4 = [$lm4['team_a'][0]['id'], $lm4['team_a'][1]['id'], $lm4['team_b'][0]['id'], $lm4['team_b'][1]['id']];
    assert_true(count(array_unique($picked4)) === 4, 'AC-003: 4 pemain terundi tanpa duplikat');
    assert_true(count($lm4['waiting']) === 0, 'AC-003: 4 pemain siap -> 0 menunggu');
    $presentSet4 = [$memberIds['Andi'], $memberIds['Budi'], $memberIds['Cici'], $memberIds['Dedi']];
    assert_true(count(array_diff($picked4, $presentSet4)) === 0, 'AC-002: yang tidak hadir tidak masuk undian');

    // Uji 5, 6, 7, 8 pemain siap
    $extraPlayers = ['Eka', 'Fajar', 'Gita', 'Hadi'];
    $expectedWaiting = 1;
    foreach ($extraPlayers as $ep) {
        call_api('POST', '/api/attendance', [], ['member_id' => $memberIds[$ep], 'date' => $day1, 'present' => 1, 'resting' => 0]);
        $d = call_api('POST', '/api/draw', [], ['date' => $day1]);
        $lm = $d['body']['live_match'];
        $ids = [$lm['team_a'][0]['id'], $lm['team_a'][1]['id'], $lm['team_b'][0]['id'], $lm['team_b'][1]['id']];
        assert_true(
            $d['status'] === 200 && count(array_unique($ids)) === 4 && count($lm['waiting']) === $expectedWaiting,
            'AC-003 / F2: undian ' . (4 + $expectedWaiting) . ' pemain -> 4 main + ' . $expectedWaiting . ' menunggu'
        );
        $expectedWaiting++;
    }

    // --- AC-007: Istirahat bebas ---
    // Tandai Eka, Fajar, Gita, Hadi, Dedi istirahat -> sisa 3 siap (Andi, Budi, Cici) -> undian ditolak
    foreach (['Eka', 'Fajar', 'Gita', 'Hadi', 'Dedi'] as $rp) {
        call_api('POST', '/api/attendance', [], ['member_id' => $memberIds[$rp], 'date' => $day1, 'present' => 1, 'resting' => 1]);
    }
    $drawRestFail = call_api('POST', '/api/draw', [], ['date' => $day1]);
    assert_true($drawRestFail['status'] === 422, 'AC-007: pemain istirahat tidak masuk undian (sisa 3 siap -> ditolak)');

    // Semua hadir istirahat -> pesan "semua pemain hadir sedang istirahat"
    foreach (['Andi', 'Budi', 'Cici'] as $rp) {
        call_api('POST', '/api/attendance', [], ['member_id' => $memberIds[$rp], 'date' => $day1, 'present' => 1, 'resting' => 1]);
    }
    $drawAllRest = call_api('POST', '/api/draw', [], ['date' => $day1]);
    assert_true($drawAllRest['status'] === 422 && str_contains(strtolower($drawAllRest['body']['error']), 'istirahat'), 'F5 edge case: semua hadir istirahat -> pesan jelas');

    // Kembalikan Andi, Budi, Cici, Dedi menjadi siap main -> Eka tetap istirahat -> Eka tidak boleh ikut terundi
    foreach (['Andi', 'Budi', 'Cici', 'Dedi'] as $rp) {
        call_api('POST', '/api/attendance', [], ['member_id' => $memberIds[$rp], 'date' => $day1, 'present' => 1, 'resting' => 0]);
    }
    $drawAfterRest = call_api('POST', '/api/draw', [], ['date' => $day1]);
    assert_true($drawAfterRest['status'] === 200, 'AC-007: kembali siap main -> bisa masuk undian berikutnya');
    $lmAfter = $drawAfterRest['body']['live_match'];
    $pickedAfter = [$lmAfter['team_a'][0]['id'], $lmAfter['team_a'][1]['id'], $lmAfter['team_b'][0]['id'], $lmAfter['team_b'][1]['id']];
    assert_true(!in_array($memberIds['Eka'], $pickedAfter, true), 'AC-007: pemain yang masih istirahat tidak masuk undian');

    // --- AC-004 & AC-006: Validasi skor rally 21 + deuce selisih 2 tanpa cap ---
    assert_true(pbdrc_validate_set_score(21, 15)['valid'] === true, 'AC-004: 21-15 sah');
    assert_true(pbdrc_validate_set_score(21, 19)['valid'] === true, 'AC-004: 21-19 sah');
    assert_true(pbdrc_validate_set_score(22, 20)['valid'] === true, 'AC-004: 22-20 (deuce) sah');
    assert_true(pbdrc_validate_set_score(24, 22)['valid'] === true, 'AC-004: 24-22 (deuce) sah');
    assert_true(pbdrc_validate_set_score(31, 29)['valid'] === true, 'AC-004: 31-29 (deuce tanpa cap) sah');
    assert_true(pbdrc_validate_set_score(21, 20)['valid'] === false, 'AC-006: 21-20 ditolak');
    assert_true(pbdrc_validate_set_score(15, 10)['valid'] === false, 'AC-006: 15-10 ditolak');
    assert_true(pbdrc_validate_set_score(20, 20)['valid'] === false, 'AC-006: 20-20 ditolak');
    assert_true(pbdrc_validate_set_score(22, 18)['valid'] === false, 'AC-006: 22-18 ditolak');
    assert_true(pbdrc_validate_set_score(25, 22)['valid'] === false, 'AC-006: 25-22 ditolak');

    // Simpan skor tidak valid via API -> ditolak dan tidak tersimpan
    $badMatch = call_api('POST', '/api/matches', [], [
        'date' => $day1,
        'team_a_1' => $memberIds['Andi'],
        'team_a_2' => $memberIds['Budi'],
        'team_b_1' => $memberIds['Cici'],
        'team_b_2' => $memberIds['Dedi'],
        'set_count' => 2,
        'set1_a' => 21,
        'set1_b' => 20,
        'set2_a' => 21,
        'set2_b' => 15,
    ]);
    assert_true($badMatch['status'] === 422, 'AC-006: POST /api/matches dengan skor 21-20 ditolak HTTP 422');
    $histCheck = call_api('GET', '/api/matches');
    assert_true(count($histCheck['body']['matches']) === 0, 'AC-006: skor tidak valid tidak tersimpan di database');

    // --- AC-005: Input hasil akhir 21-15 & 18-21 -> seri 1-1, masing-masing pasangan +1 poin ---
    $m1 = call_api('POST', '/api/matches', [], [
        'date' => $day1,
        'team_a_1' => $memberIds['Andi'],
        'team_a_2' => $memberIds['Budi'],
        'team_b_1' => $memberIds['Cici'],
        'team_b_2' => $memberIds['Dedi'],
        'set_count' => 2,
        'set1_a' => 21,
        'set1_b' => 15,
        'set2_a' => 18,
        'set2_b' => 21,
    ]);
    assert_true($m1['status'] === 201 && $m1['body']['match']['is_draw'] === true, 'AC-005: match 21-15 & 18-21 tersimpan sebagai Seri 1-1');

    // Uji REQ-018: undian berikut dengan 4 pemain yang sama menghindari pasangan persis sama (Andi&Budi vs Cici&Dedi)
    $drawNext = call_api('POST', '/api/draw', [], ['date' => $day1]);
    $lmNext = $drawNext['body']['live_match'];
    $pairNextA = pbdrc_canonical_pair_key($lmNext['team_a'][0]['id'], $lmNext['team_a'][1]['id']);
    $pairPrevA = pbdrc_canonical_pair_key($memberIds['Andi'], $memberIds['Budi']);
    $pairPrevB = pbdrc_canonical_pair_key($memberIds['Cici'], $memberIds['Dedi']);
    assert_true($pairNextA !== $pairPrevA && $pairNextA !== $pairPrevB, 'REQ-018: undian berikutnya menghindari pasangan persis sama berturut-turut');

    // --- AC-012: Match pengecualian 1 set (21-15 saja) ---
    // Urutan dibalik (Budi, Andi) untuk verifikasi pasangan kanonik yang sama!
    $m2 = call_api('POST', '/api/matches', [], [
        'date' => $day1,
        'team_a_1' => $memberIds['Budi'],
        'team_a_2' => $memberIds['Andi'],
        'team_b_1' => $memberIds['Cici'],
        'team_b_2' => $memberIds['Dedi'],
        'set_count' => 1,
        'set1_a' => 24,
        'set1_b' => 22,
        'set2_a' => null,
        'set2_b' => null,
    ]);
    assert_true($m2['status'] === 201 && $m2['body']['match']['set_count'] === 1 && $m2['body']['match']['set2_a'] === null, 'AC-012: match pengecualian 1 set (deuce 24-22) tersimpan sah');

    // --- AC-011: Lintas hari tanpa reset + satu pemain muncul di beberapa pasangan ---
    $day2 = '2026-12-11';
    foreach (['Andi', 'Cici', 'Budi', 'Dedi'] as $n) {
        call_api('POST', '/api/attendance', [], ['member_id' => $memberIds[$n], 'date' => $day2, 'present' => 1, 'resting' => 0]);
    }
    // Hari ke-2: Andi & Cici menang 2-0 atas Budi & Dedi (termasuk deuce 31-29!)
    $m3 = call_api('POST', '/api/matches', [], [
        'date' => $day2,
        'team_a_1' => $memberIds['Andi'],
        'team_a_2' => $memberIds['Cici'],
        'team_b_1' => $memberIds['Budi'],
        'team_b_2' => $memberIds['Dedi'],
        'set_count' => 2,
        'set1_a' => 21,
        'set1_b' => 17,
        'set2_a' => 31,
        'set2_b' => 29,
    ]);
    assert_true($m3['status'] === 201, 'AC-011: match hari ke-2 dengan deuce 31-29 tersimpan');

    // --- AC-008 & AC-009: Cek Derived Leaderboard Pasangan + Statistik per Orang ---
    $lb = call_api('GET', '/api/leaderboard')['body'];
    $pairPoints = [];
    foreach ($lb['pairs'] as $p) {
        $pairPoints[$p['pair_name']] = $p['points'];
    }

    // Cek angka tepat:
    // Andi & Budi: Match1 (1 set) + Match2 (1 set, urutan dibalik!) = 2 poin
    // Andi & Cici: Match3 (2 set) = 2 poin
    // Cici & Dedi: Match1 (1 set) + Match2 (0 set) = 1 poin
    // Budi & Dedi: Match3 (0 set) = 0 poin
    assert_true(($pairPoints['Andi & Budi'] ?? -1) === 2, 'AC-008: pasangan Andi & Budi akumulasi tepat 2 poin (urutan kanonik)');
    assert_true(($pairPoints['Andi & Cici'] ?? -1) === 2, 'AC-008 & AC-011: Andi muncul di pasangan lain (Andi & Cici) dengan 2 poin terpisah, lintas hari tanpa reset');
    assert_true(($pairPoints['Cici & Dedi'] ?? -1) === 1, 'AC-008: pasangan Cici & Dedi = 1 poin');
    assert_true(($pairPoints['Budi & Dedi'] ?? -1) === 0, 'AC-008: pasangan Budi & Dedi = 0 poin');

    // Cek total poin seluruh pasangan sama persis dengan total set di riwayat (2 + 1 + 2 = 5 set!)
    $sumPairPoints = array_sum($pairPoints);
    $allMatches = call_api('GET', '/api/matches')['body']['matches'];
    $sumHistorySets = 0;
    foreach ($allMatches as $hm) {
        $sumHistorySets += $hm['set_count'];
    }
    assert_true($sumPairPoints === $sumHistorySets && $sumPairPoints === 5, 'AC-008: total poin leaderboard pasangan (5) = total set di riwayat (5)');

    // Cek statistik per orang (pendukung)
    $indMap = [];
    foreach ($lb['individuals'] as $ind) {
        $indMap[$ind['name']] = $ind;
    }
    assert_true($indMap['Andi']['sets_won'] === 4 && $indMap['Andi']['attendance_days'] === 2, 'AC-009: Andi = 4 set menang individu, 2 hari hadir (terpisah)');
    assert_true($indMap['Eka']['sets_won'] === 0 && $indMap['Eka']['attendance_days'] === 1, 'AC-007 & AC-009: Eka (istirahat hari 1) tetap tercatat 1 hari hadir, 0 set menang');
    assert_true($indMap['Indra']['sets_won'] === 0 && $indMap['Indra']['attendance_days'] === 0, 'F6 edge case: anggota baru Indra tampil dengan 0 set menang dan 0 hari hadir');

    // Cek filter riwayat per tanggal (termasuk hari kosong -> array kosong, bukan error)
    $hDay1 = call_api('GET', '/api/matches', ['date' => $day1]);
    $hDay2 = call_api('GET', '/api/matches', ['date' => $day2]);
    $hEmpty = call_api('GET', '/api/matches', ['date' => '2026-12-09']);
    assert_true(count($hDay1['body']['matches']) === 2, 'F8: filter riwayat hari 1 = 2 match');
    assert_true(count($hDay2['body']['matches']) === 1, 'F8: filter riwayat hari 2 = 1 match');
    assert_true($hEmpty['status'] === 200 && count($hEmpty['body']['matches']) === 0, 'F8 edge case: hari tanpa match = kosong, bukan error');

    // Cek persistensi SQLite (NFR-05): buka ulang koneksi PDO baru ke file yang sama
    $freshPdo = new PDO('sqlite:' . $tmpDb);
    $persistedCount = (int) $freshPdo->query('SELECT COUNT(*) FROM matches')->fetchColumn();
    assert_true($persistedCount === 3, 'NFR-05: data match tersimpan permanen di file SQLite');
    $freshPdo = null;

    // --- Part 1: Edit (PUT) & Soft Delete (DELETE) & Reaktivasi Anggota ---
    // 1. Rename berhasil (Andi -> Andika) & riwayat/leaderboard tetap menyambung lewat id yang sama
    $renameOk = call_api('PUT', '/api/members/' . $memberIds['Andi'], [], ['name' => 'Andika']);
    assert_true(
        $renameOk['status'] === 200 && $renameOk['body']['member']['id'] === $memberIds['Andi'] && $renameOk['body']['member']['name'] === 'Andika',
        'Edit anggota: rename Andi -> Andika berhasil (200) dengan id tetap'
    );

    // 2. Rename ke nama anggota lain (case-insensitive) ditolak 409
    $renameDup = call_api('PUT', '/api/members/' . $memberIds['Andi'], [], ['name' => 'bUdI']);
    assert_true(
        $renameDup['status'] === 409 && str_contains($renameDup['body']['error'], 'sudah dipakai anggota lain'),
        'Edit anggota: rename ke nama anggota lain ditolak 409'
    );

    // 3. Rename kosong ditolak 422
    $renameEmpty = call_api('PUT', '/api/members/' . $memberIds['Andi'], [], ['name' => '   ']);
    assert_true($renameEmpty['status'] === 422, 'Edit anggota: rename nama kosong ditolak 422');

    // 4. Rename id tidak dikenal ditolak 404
    $rename404 = call_api('PUT', '/api/members/id-tidak-ada', [], ['name' => 'Baru']);
    assert_true($rename404['status'] === 404, 'Edit anggota: id tidak dikenal ditolak 404');

    // 5. Soft delete anggota yang punya riwayat match (Andika): hilang dari GET /api/members & undian,
    //    tetapi namanya TETAP muncul di riwayat match dan leaderboard
    $delOk = call_api('DELETE', '/api/members/' . $memberIds['Andi']);
    assert_true($delOk['status'] === 200 && $delOk['body']['ok'] === true, 'Hapus anggota: soft delete berhasil (200)');

    $delAgain = call_api('DELETE', '/api/members/' . $memberIds['Andi']);
    assert_true($delAgain['status'] === 404, 'Hapus anggota: hapus ulang anggota nonaktif ditolak 404');

    $activeList = call_api('GET', '/api/members')['body']['members'];
    $activeIds = array_column($activeList, 'id');
    assert_true(!in_array($memberIds['Andi'], $activeIds, true), 'Hapus anggota: anggota nonaktif tidak muncul di GET /api/members');

    // Pastikan anggota nonaktif yang sebelumnya hadir hari ke-2 tidak bisa terundi lagi (sisa 3 siap -> 422)
    $drawAfterSoftDel = call_api('POST', '/api/draw', [], ['date' => $day2]);
    assert_true($drawAfterSoftDel['status'] === 422, 'Hapus anggota: anggota nonaktif tidak masuk undian (sisa 3 siap -> ditolak)');

    // Pastikan nama anggota nonaktif tetap tampil di riwayat & leaderboard
    $histAfterDel = call_api('GET', '/api/matches')['body']['matches'];
    $lbAfterDel = call_api('GET', '/api/leaderboard')['body'];
    $histHasAndika = false;
    foreach ($histAfterDel as $hm) {
        if ($hm['team_a_1_name'] === 'Andika' || $hm['team_a_2_name'] === 'Andika') {
            $histHasAndika = true;
            break;
        }
    }
    $lbHasAndika = false;
    foreach ($lbAfterDel['pairs'] as $p) {
        if (str_contains($p['pair_name'], 'Andika')) {
            $lbHasAndika = true;
            break;
        }
    }
    assert_true($histHasAndika && $lbHasAndika, 'Hapus anggota: nama anggota nonaktif tetap tampil di riwayat match dan leaderboard');

    // 6. Tambah anggota baru dengan nama anggota nonaktif -> REAKTIVASI (bukan 409, id sama)
    $reactivate = call_api('POST', '/api/members', [], ['name' => 'andika']);
    assert_true(
        $reactivate['status'] === 201 && $reactivate['body']['member']['id'] === $memberIds['Andi'],
        'Reaktivasi anggota: POST nama anggota nonaktif mengaktifkan kembali id lama (bukan 409)'
    );
    $activeListAfter = call_api('GET', '/api/members')['body']['members'];
    assert_true(in_array($memberIds['Andi'], array_column($activeListAfter, 'id'), true), 'Reaktivasi anggota: muncul kembali di GET /api/members');

    // 7. Migrasi idempoten pada database lama tanpa kolom `active`
    $legacyDb = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pbdrc_legacy_' . bin2hex(random_bytes(4)) . '.db';
    try {
        $legacyRaw = new PDO('sqlite:' . $legacyDb);
        $legacyRaw->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $legacyRaw->exec('CREATE TABLE members (id TEXT PRIMARY KEY, name TEXT NOT NULL UNIQUE COLLATE NOCASE, created_at TEXT NOT NULL)');
        $legacyRaw->exec("INSERT INTO members (id, name, created_at) VALUES ('leg-1', 'Pemain Lama', '2026-12-01T08:00:00+08:00')");
        $legacyRaw = null;

        $migratedPdo = pbdrc_get_db($legacyDb);
        $rowLegacy = $migratedPdo->query("SELECT id, name, active FROM members WHERE id = 'leg-1'")->fetch();
        assert_true(
            $rowLegacy !== false && $rowLegacy['name'] === 'Pemain Lama' && (int) $rowLegacy['active'] === 1,
            'Migrasi DB: kolom active ditambahkan idempoten tanpa menghapus data lama'
        );
    } finally {
        foreach ([$legacyDb, $legacyDb . '-wal', $legacyDb . '-shm', $legacyDb . '.event_version'] as $lf) {
            if (is_file($lf)) {
                @unlink($lf);
            }
        }
    }

    // --- Leaderboard: anggota nonaktif tanpa pertandingan keluar dari statistik per orang ---
    $ujiNonaktif = call_api('POST', '/api/members', [], ['name' => 'Uji Nonaktif']);
    $ujiNonaktifId = $ujiNonaktif['body']['member']['id'];
    // Kehadiran saja (tanpa pertandingan) tidak cukup untuk tetap tampil sesudah nonaktif
    call_api('POST', '/api/attendance', [], ['member_id' => $ujiNonaktifId, 'date' => $day2, 'present' => 1, 'resting' => 0]);
    call_api('DELETE', '/api/members/' . $ujiNonaktifId);

    $ujiAktif = call_api('POST', '/api/members', [], ['name' => 'Uji Aktif']);
    $ujiAktifId = $ujiAktif['body']['member']['id'];

    $lbFilter = call_api('GET', '/api/leaderboard')['body'];
    $indNamesAfterFilter = array_column($lbFilter['individuals'], 'name');
    assert_true(
        !in_array('Uji Nonaktif', $indNamesAfterFilter, true),
        'Leaderboard: anggota nonaktif tanpa pertandingan tidak tampil di statistik per orang'
    );
    assert_true(
        in_array('Uji Aktif', $indNamesAfterFilter, true) && in_array('Andika', $indNamesAfterFilter, true),
        'Leaderboard: anggota aktif tanpa pertandingan dan anggota yang pernah main tetap tampil'
    );

    // --- Setup manual: validasi pool hadir & siap yang sama dengan undian ---
    $day3 = '2026-12-12';
    foreach (['Andi', 'Budi', 'Cici', 'Dedi', 'Eka'] as $n) {
        call_api('POST', '/api/attendance', [], ['member_id' => $memberIds[$n], 'date' => $day3, 'present' => 1, 'resting' => 0]);
    }
    call_api('POST', '/api/attendance', [], ['member_id' => $memberIds['Fajar'], 'date' => $day3, 'present' => 1, 'resting' => 1]);

    $manualDup = call_api('POST', '/api/manual-match', [], [
        'date' => $day3,
        'team_a' => [$memberIds['Andi'], $memberIds['Andi']],
        'team_b' => [$memberIds['Cici'], $memberIds['Dedi']],
    ]);
    assert_true($manualDup['status'] === 422, 'Manual: pemain duplikat ditolak 422');

    $manualResting = call_api('POST', '/api/manual-match', [], [
        'date' => $day3,
        'team_a' => [$memberIds['Andi'], $memberIds['Fajar']],
        'team_b' => [$memberIds['Cici'], $memberIds['Dedi']],
    ]);
    assert_true($manualResting['status'] === 422, 'Manual: pemain istirahat ditolak 422');

    $manualAbsent = call_api('POST', '/api/manual-match', [], [
        'date' => $day3,
        'team_a' => [$memberIds['Andi'], $memberIds['Gita']],
        'team_b' => [$memberIds['Cici'], $memberIds['Dedi']],
    ]);
    assert_true($manualAbsent['status'] === 422, 'Manual: pemain tidak hadir ditolak 422');

    $manualInactive = call_api('POST', '/api/manual-match', [], [
        'date' => $day3,
        'team_a' => [$memberIds['Andi'], $ujiNonaktifId],
        'team_b' => [$memberIds['Cici'], $memberIds['Dedi']],
    ]);
    assert_true($manualInactive['status'] === 422, 'Manual: anggota nonaktif ditolak 422');

    $day4 = '2026-12-13';
    foreach (['Andi', 'Budi', 'Cici'] as $n) {
        call_api('POST', '/api/attendance', [], ['member_id' => $memberIds[$n], 'date' => $day4, 'present' => 1, 'resting' => 0]);
    }
    $manualTooFew = call_api('POST', '/api/manual-match', [], [
        'date' => $day4,
        'team_a' => [$memberIds['Andi'], $memberIds['Budi']],
        'team_b' => [$memberIds['Cici'], $memberIds['Dedi']],
    ]);
    assert_true(
        $manualTooFew['status'] === 422 && str_contains($manualTooFew['body']['error'], 'minimal 4'),
        'Manual: kurang dari 4 pemain siap ditolak dengan pesan yang sama seperti undian'
    );

    $manualOk = call_api('POST', '/api/manual-match', [], [
        'date' => $day3,
        'team_a' => [$memberIds['Andi'], $memberIds['Budi']],
        'team_b' => [$memberIds['Cici'], $memberIds['Dedi']],
    ]);
    assert_true($manualOk['status'] === 200, 'Manual: setup 4 pemain siap berhasil');
    $lmManual = $manualOk['body']['live_match'];
    assert_true(
        $lmManual['team_a'][0]['id'] === $memberIds['Andi']
        && $lmManual['team_a'][1]['id'] === $memberIds['Budi']
        && $lmManual['team_b'][0]['id'] === $memberIds['Cici']
        && $lmManual['team_b'][1]['id'] === $memberIds['Dedi'],
        'Manual: susunan tim persis seperti pilihan'
    );
    assert_true(
        count($lmManual['waiting']) === 1 && $lmManual['waiting'][0]['id'] === $memberIds['Eka'],
        'Manual: pemain siap yang tidak terpilih otomatis menunggu'
    );
    assert_true(
        $lmManual['current_set'] === 1
        && $lmManual['set1_a'] === 0 && $lmManual['set1_b'] === 0
        && !isset($lmManual['manual']) && !isset($lmManual['source']),
        'Manual: bentuk live_match identik undian, tanpa penanda manual'
    );

    $manualWhileRunning = call_api('POST', '/api/manual-match', [], [
        'date' => $day3,
        'team_a' => [$memberIds['Andi'], $memberIds['Cici']],
        'team_b' => [$memberIds['Budi'], $memberIds['Dedi']],
    ]);
    assert_true($manualWhileRunning['status'] === 409, 'Manual: ditolak saat match lain masih berjalan');

    call_api('POST', '/api/live', [], ['live_match' => null]);

    echo "\n========================================\n";
    echo "UNIT TEST SUMMARY: {$passed} PASSED, {$failed} FAILED\n";
    echo "========================================\n";
    while (ob_get_level() > 0) {
        ob_end_flush();
    }
    exit($failed > 0 ? 1 : 0);
} finally {
    while (ob_get_level() > 0) {
        ob_end_flush();
    }
    foreach ([$tmpDb, $tmpDb . '-wal', $tmpDb . '-shm', $tmpDb . '.event_version'] as $f) {
        if (is_file($f)) {
            @unlink($f);
        }
    }
}
