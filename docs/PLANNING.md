# Planning — PB DRC (Dedikasi Responsif Ceria) Turnamen Badminton Internal

Dokumen ini adalah output **Fase 1 (Planning)** sesuai `PRD_Turnamen_Badminton_Internal.md` v1.5 Final, `KONTRAK.md`, `Checklist_Turnamen_Badminton_Internal.md`, dan `Workflow_Turnamen_Badminton_Internal.md`.

---

## 1. Skema Database SQLite (`sql/schema.sql`)

Database disimpan di file lokal `data/badminton.db`, diakses oleh PHP 8 melalui PDO SQLite dengan `PRAGMA journal_mode = WAL;` dan `PRAGMA foreign_keys = ON;`.

| Tabel | Kolom | Keterangan |
|---|---|---|
| `members` | `id` (TEXT PK), `name` (TEXT NOT NULL UNIQUE COLLATE NOCASE), `created_at` (TEXT ISO 8601) | Nama unik case-insensitive (beda kapitalisasi ditolak sebagai duplikat). |
| `attendance_days` | `id` (TEXT PK), `member_id` (TEXT FK → `members.id`), `date` (TEXT `YYYY-MM-DD`), `present` (INTEGER 0/1), `resting` (INTEGER 0/1) | `UNIQUE(member_id, date)`. Pemain istirahat tetap `present = 1` dan `resting = 1`. Kehadiran dihitung dari jumlah `date` berbeda dengan `present = 1`. |
| `matches` | `id` (TEXT PK), `date` (TEXT `YYYY-MM-DD`), `team_a_1`, `team_a_2`, `team_b_1`, `team_b_2` (TEXT FK → `members.id`), `set_count` (INTEGER 1/2), `set1_a`, `set1_b` (INTEGER), `set2_a`, `set2_b` (INTEGER NULL bila `set_count = 1`), `created_at` (TEXT ISO 8601) | 4 pemain wajib berbeda. Poin pasangan dan statistik individu **tidak disimpan** di sini melainkan dihitung (*derived*) dari tabel ini. |
| `app_state` | `key` (TEXT PK), `value` (TEXT JSON/scalar), `updated_at` (TEXT ISO 8601) | Menyimpan state koordinasi non-skor-permanen: `event_version` (pemicu SSE) dan `live_match` (draft match berjalan agar tersinkron ke semua HP). |

---

## 2. Daftar Endpoint API PHP + SSE

Semua endpoint berada di bawah prefix `/api` (diteruskan nginx ke `public/api/index.php` -> `api/router.php`, kecuali SSE yang langsung dilayani efisien oleh `api/events.php`). Format request/response menggunakan JSON UTF-8.

| Method & Path | Fungsi | Requirement / AC |
|---|---|---|
| `GET /api/health` | Status server, koneksi SQLite, versi event, dan tanggal aktif (WITA). | AC-010, AC-013 |
| `GET /api/bootstrap?date=YYYY-MM-DD` | Memuat seluruh state awal dalam 1 request (members, attendance hari itu, leaderboard pasangan, statistik per orang, riwayat, live_match, event_version). | NFR-01 (< 3 detik) |
| `GET /api/members` | Daftar semua anggota. | REQ-001, AC-001 |
| `POST /api/members` | Tambah anggota baru (`{ "name": "..." }`). Validasi nama tidak kosong & unik (case-insensitive). | REQ-001, F1, AC-001 |
| `GET /api/attendance?date=YYYY-MM-DD` | Daftar kehadiran + status istirahat untuk tanggal tertentu (default hari ini WITA). | REQ-002, REQ-009 |
| `POST /api/attendance` | Ubah status hadir (`present`: 0/1) dan/atau istirahat (`resting`: 0/1) untuk satu anggota pada tanggal tertentu. | REQ-002, REQ-009, F5, AC-002, AC-007 |
| `POST /api/draw` | Undi tim 2v2 secara random dari pemain hadir yang tidak istirahat (`present=1, resting=0`). Menolak bila < 4 pemain siap main dengan pesan spesifik. Menghindari pasangan persis sama berturut-turut bila ada alternatif (REQ-018). Opsional menyimpan draft ke `live_match`. | REQ-003, REQ-010, REQ-018, F2, AC-003, AC-007 |
| `GET /api/live` | Membaca state match aktif (tim hasil undian + skor live sementara). | REQ-007, REQ-023 |
| `POST /api/live` | Menyimpan/memperbarui skor live sementara (`+1`/`-1`, pindah set, mode 1 set) atau mengosongkan draft match; menaikkan `event_version` untuk SSE. | REQ-007, REQ-023, F3, AC-004, AC-014 |
| `GET /api/matches?date=YYYY-MM-DD` | Riwayat match (semua hari atau difilter per tanggal `YYYY-MM-DD`), beserta daftar tanggal yang memiliki match. | REQ-014, F8 |
| `POST /api/matches` | Validasi & simpan hasil match (1 set pengecualian atau 2 set normal) ke tabel `matches`, membersihkan `live_match`, dan memicu SSE. | REQ-004..008, REQ-021, AC-004..006, AC-012 |
| `GET /api/leaderboard` | Menghitung derived leaderboard per pasangan (1 set menang = 1 poin, akumulasi total lintas hari) + statistik pendukung per orang (set menang individu + jumlah hari main). | REQ-011..013, F6, F7, AC-008, AC-009, AC-011 |
| `GET /api/events` | Endpoint Server-Sent Events (SSE). Mendorong event `update` ke semua HP yang terhubung saat `event_version` berubah tanpa refresh manual. | REQ-023, G5, NFR-02, AC-014 |

---

## 3. Aturan Validasi Skor (Sumber Kebenaran di PHP: `api/lib/scoring.php`)

1. Skor tiap tim (`a`, `b`) wajib berupa bilangan bulat `>= 0`.
2. Skor set tidak boleh seri (`a != b`).
3. Misalkan `winner = max(a, b)` dan `loser = min(a, b)`:
   - **Normal (tanpa deuce):** sah bila `winner === 21` dan `loser <= 19` (contoh sah: `21-0`, `21-15`, `21-19`).
   - **Deuce (20-20 ke atas, tanpa cap):** sah bila `winner > 21` dan `winner - loser === 2` (contoh sah: `22-20`, `24-22`, `31-29`).
   - **Ditolak:** `21-20` (selisih < 2), `15-10` (belum mencapai 21), `23-20` atau `22-19` (melewati poin akhir tanpa deuce yang sah).
4. **Match 2 set (normal):** `set_count = 2`, wajib memiliki `set1` dan `set2` yang keduanya valid.
   - Hasil 2-0 atau 0-2: pasangan pemenang mendapat **+2 poin**.
   - Hasil 1-1: status **Seri**, masing-masing pasangan mendapat **+1 poin**, tanpa set ke-3.
5. **Match 1 set (pengecualian):** `set_count = 1`, wajib memiliki `set1` yang valid dan `set2_a = null, set2_b = null`.
   - Pasangan pemenang set 1 mendapat **+1 poin**, lalu pemain bisa langsung rolling/undi baru.
6. **Validasi 4 pemain:** `team_a_1`, `team_a_2`, `team_b_1`, `team_b_2` wajib berupa 4 ID anggota yang berbeda dan semuanya terdaftar di tabel `members`.

---

## 4. Perhitungan Derived Leaderboard & Statistik (`api/lib/stats.php`)

- **Identitas pasangan kanonik:** dua ID pemain diurutkan leksikografis (`min(id1, id2) + ":" + max(id1, id2)`) sehingga pasangan `(A, B)` dan `(B, A)` selalu terakumulasi sebagai satu pasangan yang sama.
- **Poin pasangan:** 1 set menang = 1 poin, diakumulasi dari seluruh baris di tabel `matches` tanpa reset harian.
- **Urutan leaderboard pasangan:** `points DESC`, `win_rate DESC`, `matches_played DESC`, `pair_name ASC`.
- **Satu pemain banyak pasangan:** tiap kombinasi pasangan berdiri sendiri (mis. `Andi & Budi: 5 poin`, `Andi & Cici: 2 poin`).
- **Statistik per orang (info pendukung, bukan ranking):**
  - `sets_won`: jumlah set yang dimenangkan oleh tim tempat anggota tersebut bermain.
  - `attendance_days`: jumlah tanggal unik (`COUNT(DISTINCT date)`) di `attendance_days` dengan `present = 1`.
  - Anggota baru dengan 0 set menang tetap ditampilkan dengan angka `0`.
  - Diurutkan alfabetis berdasarkan nama (tanpa nomor ranking) agar tidak menyerupai leaderboard per orang.

---

## 5. Operasional On-Demand Termux (`scripts/` & `deploy/`)

- **Subdomain:** `pbdrc.wisanggeni.my.id` → Cloudflare Tunnel (`cloudflared`) → `http://127.0.0.1:8080` (nginx) → Unix socket PHP-FPM (`run/php-fpm.sock`).
- **`scripts/start.sh`:** menyalakan `php-fpm`, `nginx`, dan `cloudflared` secara berurutan, menyimpan PID di folder `run/`, lalu memverifikasi endpoint lokal `/api/health` merespons 200 OK dalam < 30 detik.
- **`scripts/stop.sh`:** menghentikan `cloudflared`, `nginx`, dan `php-fpm` menggunakan PID yang tersimpan + pengecekan bersih hingga tidak ada proses yang tertinggal.
- **`scripts/status.sh`:** menampilkan status aktif/mati dan penggunaan RAM ketiga layanan.
- **`scripts/backup.sh`:** membuat salinan aman `data/badminton.db` ke `backups/badminton-YYYYMMDD-HHMMSS.db`.
