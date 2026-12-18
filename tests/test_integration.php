<?php
declare(strict_types=1);

/**
 * Automated HTTP + Live SSE Integration Test — PBDRC (AC-001..AC-014)
 * Menyalakan server PHP lokal + menguji alur penuh HTTP & realtime SSE antar 2 klien tanpa refresh.
 * Jalankan: php -d extension=pdo_sqlite tests/test_integration.php
 */

$root = dirname(__DIR__);
$phpBin = PHP_BINARY;
$tmpDb = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pbdrc_int_' . bin2hex(random_bytes(4)) . '.db';
$portApi = 18081;
$portSse = 18082;

$passed = 0;
$failed = 0;

function check(bool $cond, string $label): void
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

function http_json(string $method, string $url, ?array $body = null): array
{
    $headers = "Accept: application/json\r\n";
    $content = '';
    if ($body !== null) {
        $headers .= "Content-Type: application/json\r\n";
        $content = json_encode($body);
    }
    $ctx = stream_context_create([
        'http' => [
            'method' => $method,
            'header' => $headers,
            'content' => $content,
            'ignore_errors' => true,
            'timeout' => 5,
        ],
    ]);
    $raw = @file_get_contents($url, false, $ctx);
    $status = 0;
    if (isset($http_response_header[0]) && preg_match('/HTTP\/\S+\s+(\d+)/', $http_response_header[0], $m)) {
        $status = (int) $m[1];
    }
    return [
        'status' => $status,
        'raw' => $raw,
        'json' => is_string($raw) ? json_decode($raw, true) : null,
    ];
}

function start_php_server(string $phpBin, int $port, string $root, string $dbPath): mixed
{
    $cmd = [
        $phpBin,
        '-d', 'extension=pdo_sqlite',
        '-S', "127.0.0.1:{$port}",
        '-t', $root . DIRECTORY_SEPARATOR . 'public',
        $root . DIRECTORY_SEPARATOR . 'router_dev.php',
    ];
    $env = array_merge($_ENV, getenv(), [
        'PBDRC_DB_PATH' => $dbPath,
        'PBDRC_TZ' => 'Asia/Makassar',
    ]);
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $proc = proc_open($cmd, $descriptors, $pipes, $root, $env);
    if (!is_resource($proc)) {
        throw new RuntimeException("Gagal menjalankan PHP server di port {$port}");
    }
    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);
    return ['proc' => $proc, 'pipes' => $pipes];
}

function stop_php_server(?array $srv): void
{
    if (!$srv) {
        return;
    }
    if (is_resource($srv['proc'])) {
        proc_terminate($srv['proc']);
        @fclose($srv['pipes'][1]);
        @fclose($srv['pipes'][2]);
        proc_close($srv['proc']);
    }
}

$srvApi = null;
$srvSse = null;

try {
    $srvApi = start_php_server($phpBin, $portApi, $root, $tmpDb);
    $srvSse = start_php_server($phpBin, $portSse, $root, $tmpDb);

    $baseApi = "http://127.0.0.1:{$portApi}";
    $baseSse = "http://127.0.0.1:{$portSse}";

    // Tunggu kedua server siap
    $ready = false;
    for ($i = 0; $i < 40; $i++) {
        $h1 = http_json('GET', "{$baseApi}/api/health");
        $h2 = http_json('GET', "{$baseSse}/api/health");
        if ($h1['status'] === 200 && $h2['status'] === 200) {
            $ready = true;
            break;
        }
        usleep(150000);
    }
    check($ready, 'Server lokal HTTP siap merespons /api/health');
    if (!$ready) {
        exit(1);
    }

    // 1. Cek Frontend HTML & asset statis disajikan
    $home = http_json('GET', "{$baseApi}/");
    check($home['status'] === 200 && str_contains((string) $home['raw'], 'PB DRC (Dedikasi Responsif Ceria)'), 'Frontend SPA index.html termuat HTTP 200 tanpa login');

    // 2. Alur penuh: tambah 4 anggota -> tandai hadir -> undi tim -> simpan match
    $ids = [];
    foreach (['Raka', 'Sinta', 'Tono', 'Wati'] as $name) {
        $r = http_json('POST', "{$baseApi}/api/members", ['name' => $name]);
        check($r['status'] === 201, "HTTP POST /api/members ({$name})");
        $ids[$name] = $r['json']['member']['id'];
    }

    $today = date('Y-m-d');
    foreach ($ids as $name => $id) {
        $r = http_json('POST', "{$baseApi}/api/attendance", [
            'member_id' => $id,
            'date' => $today,
            'present' => 1,
            'resting' => 0,
        ]);
        check($r['status'] === 200, "HTTP POST /api/attendance ({$name} hadir)");
    }

    $draw = http_json('POST', "{$baseApi}/api/draw", ['date' => $today]);
    check($draw['status'] === 200 && isset($draw['json']['live_match']['team_a']), 'HTTP POST /api/draw menghasilkan tim 2v2');
    $lm = $draw['json']['live_match'];

    // 3. AC-014: Uji Realtime SSE!
    // Buka koneksi SSE non-blocking di client kedua (portSse), lalu simpan match dari client pertama (portApi),
    // pastikan SSE menerima `event: update` dalam < 2 detik tanpa refresh!
    $startVersion = (int) $draw['json']['event_version'];
    $fp = @fsockopen('127.0.0.1', $portSse, $errno, $errstr, 5);
    check($fp !== false, 'AC-014: Koneksi TCP ke endpoint SSE terbuka');

    if ($fp !== false) {
        $req = "GET /api/events?since={$startVersion}&timeout=8&once=1 HTTP/1.1\r\n"
             . "Host: 127.0.0.1:{$portSse}\r\n"
             . "Accept: text/event-stream\r\n"
             . "Connection: close\r\n\r\n";
        fwrite($fp, $req);
        stream_set_blocking($fp, false);

        // Tunggu sebentar sampai event `connected` masuk
        $sseBuffer = '';
        $t0 = microtime(true);
        while ((microtime(true) - $t0) < 2.0) {
            $chunk = fread($fp, 4096);
            if ($chunk !== false && $chunk !== '') {
                $sseBuffer .= $chunk;
                if (str_contains($sseBuffer, 'event: connected')) {
                    break;
                }
            }
            usleep(50000);
        }
        check(str_contains($sseBuffer, 'text/event-stream') && str_contains($sseBuffer, 'event: connected'), 'AC-014: SSE header text/event-stream & event connected diterima');

        // Sekarang HP pertama menyimpan hasil match!
        $writeStart = microtime(true);
        $saveRes = http_json('POST', "{$baseApi}/api/matches", [
            'date' => $today,
            'team_a_1' => $lm['team_a'][0]['id'],
            'team_a_2' => $lm['team_a'][1]['id'],
            'team_b_1' => $lm['team_b'][0]['id'],
            'team_b_2' => $lm['team_b'][1]['id'],
            'set_count' => 2,
            'set1_a' => 21,
            'set1_b' => 16,
            'set2_a' => 23,
            'set2_b' => 21,
        ]);
        check($saveRes['status'] === 201, 'HP pertama menyimpan hasil match 2 set (termasuk deuce 23-21)');

        // Baca stream SSE di HP kedua sampai menerima `event: update`
        $gotUpdate = false;
        $latencyMs = 0.0;
        while ((microtime(true) - $writeStart) < 3.0) {
            $chunk = fread($fp, 4096);
            if ($chunk !== false && $chunk !== '') {
                $sseBuffer .= $chunk;
                if (str_contains($sseBuffer, 'event: update')) {
                    $gotUpdate = true;
                    $latencyMs = round((microtime(true) - $writeStart) * 1000, 1);
                    break;
                }
            }
            usleep(50000);
        }
        fclose($fp);

        check($gotUpdate && $latencyMs < 2000.0, "AC-014 & NFR-02: HP kedua menerima push SSE event: update tanpa refresh (latensi {$latencyMs} ms < 2000 ms)");
    }

    // 4. AC-010: Klien kedua membuka data tanpa login dan melihat leaderboard yang sama persis
    $lbClient1 = http_json('GET', "{$baseApi}/api/leaderboard");
    $lbClient2 = http_json('GET', "{$baseSse}/api/leaderboard");
    check(
        $lbClient1['status'] === 200 &&
        $lbClient2['status'] === 200 &&
        $lbClient1['json']['pairs'] === $lbClient2['json']['pairs'] &&
        $lbClient2['json']['pairs'][0]['points'] === 2,
        'AC-010: Klien kedua melihat leaderboard pasangan yang sama persis (2 poin) tanpa login'
    );

    // 5. Setup manual: tambah pemain ke-5, mulai match manual, tolak saat berjalan, simpan hasilnya
    $rYoga = http_json('POST', "{$baseApi}/api/members", ['name' => 'Yoga']);
    check($rYoga['status'] === 201, 'HTTP POST /api/members (Yoga)');
    $ids['Yoga'] = $rYoga['json']['member']['id'];
    http_json('POST', "{$baseApi}/api/attendance", [
        'member_id' => $ids['Yoga'],
        'date' => $today,
        'present' => 1,
        'resting' => 0,
    ]);

    $manual = http_json('POST', "{$baseApi}/api/manual-match", [
        'date' => $today,
        'team_a' => [$ids['Raka'], $ids['Sinta']],
        'team_b' => [$ids['Tono'], $ids['Wati']],
    ]);
    check($manual['status'] === 200 && isset($manual['json']['live_match']['team_a']), 'HTTP POST /api/manual-match menghasilkan live_match');
    $lmManual = $manual['json']['live_match'];
    check(
        $lmManual['team_a'][0]['id'] === $ids['Raka']
        && $lmManual['team_a'][1]['id'] === $ids['Sinta']
        && $lmManual['team_b'][0]['id'] === $ids['Tono']
        && $lmManual['team_b'][1]['id'] === $ids['Wati'],
        'Manual: susunan tim persis seperti pilihan'
    );
    check(
        count($lmManual['waiting']) === 1 && $lmManual['waiting'][0]['id'] === $ids['Yoga'],
        'Manual: pemain siap yang tidak terpilih otomatis menunggu'
    );
    check(
        array_keys($lmManual) === array_keys($lm)
        && !isset($lmManual['manual']) && !isset($lmManual['source']),
        'Manual: bentuk live_match identik undian, tanpa penanda manual'
    );

    $manualWhileRunning = http_json('POST', "{$baseApi}/api/manual-match", [
        'date' => $today,
        'team_a' => [$ids['Raka'], $ids['Tono']],
        'team_b' => [$ids['Sinta'], $ids['Wati']],
    ]);
    check($manualWhileRunning['status'] === 409, 'Manual: ditolak saat match lain masih berjalan');

    $saveManual = http_json('POST', "{$baseApi}/api/matches", [
        'date' => $today,
        'team_a_1' => $lmManual['team_a'][0]['id'],
        'team_a_2' => $lmManual['team_a'][1]['id'],
        'team_b_1' => $lmManual['team_b'][0]['id'],
        'team_b_2' => $lmManual['team_b'][1]['id'],
        'set_count' => 2,
        'set1_a' => 21,
        'set1_b' => 10,
        'set2_a' => 21,
        'set2_b' => 12,
    ]);
    check($saveManual['status'] === 201, 'Hasil match manual tersimpan sama seperti match undian');

    $lbAfterManual = http_json('GET', "{$baseApi}/api/leaderboard");
    $pairNamesAfterManual = array_column($lbAfterManual['json']['pairs'], 'pair_name');
    check(
        in_array('Raka & Sinta', $pairNamesAfterManual, true),
        'Manual: poin pasangan match manual masuk leaderboard'
    );

    echo "\n================================================\n";
    echo "INTEGRATION TEST SUMMARY: {$passed} PASSED, {$failed} FAILED\n";
    echo "================================================\n";
    exit($failed > 0 ? 1 : 0);
} finally {
    stop_php_server($srvApi);
    stop_php_server($srvSse);
    usleep(200000);
    foreach ([$tmpDb, $tmpDb . '-wal', $tmpDb . '-shm', $tmpDb . '.event_version'] as $f) {
        if (is_file($f)) {
            @unlink($f);
        }
    }
}
