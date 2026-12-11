# PB DRC (Dedikasi Responsif Ceria) — Website Turnamen Badminton Internal

Website hiburan turnamen internal badminton sesuai **`PRD_Turnamen_Badminton_Internal.md` v1.5 Final** dan **`KONTRAK.md`**.

- **Subdomain publik (saat menyala):** `https://pbdrc.wisanggeni.my.id`
- **Repo GitHub:** `pbdrc` (akses: Ruby + Kai)
- **Stack:** PHP 8 (PHP-FPM) + SQLite (PDO, WAL mode) + SSE (`GET /api/events`) + nginx di Termux Android + frontend vanilla HTML/CSS/JS + Cloudflare Tunnel (on-demand)
- **Tanpa login:** langsung dipakai bersama dari HP di lapangan

---

## Ringkasan Aturan Main (PRD v1.5 Final)

- **Format tim:** Ganda 2v2, diacak random tiap match dari pemain hadir hari itu yang berstatus **Siap Main**.
- **Istirahat bebas:** Pemain hadir bisa pencet **Istirahat** / **Siap Main** kapan saja (tetap tercatat hadir hari itu, tidak ikut undian saat istirahat).
- **Skor:** Rally point 21, deuce 20-20 wajib selisih 2 **tanpa cap** (mis. 24-22, 31-29 sah; 21-20 ditolak).
- **Jumlah set:** Normal 2 set baru rolling pemain; seri 1-1 langsung undi baru (masing-masing pasangan +1 poin). Pengecualian **1 set** tersedia bila ada pemain yang hanya bisa main 1 set.
- **Cara input:** Keduanya tersedia — **Skor Live (+1 / -1)** dan **Input Hasil Akhir**.
- **Leaderboard utama:** **Per pasangan**, 1 set menang = 1 poin, akumulasi total lintas hari **tanpa reset harian**. Satu pemain bisa muncul di beberapa pasangan dengan poin berbeda.
- **Info pendukung:** Statistik per orang (set menang individu) dan jumlah hari hadir tampil terpisah di bawah leaderboard pasangan, bukan ranking utama.
- **Realtime:** Perubahan skor & leaderboard tersiar otomatis ke HP lain via SSE (`GET /api/events`) tanpa refresh manual.

---

## Struktur Proyek

```text
pbdrc/
├── api/
│   ├── config.php              # Konfigurasi path DB SQLite & timezone (Asia/Makassar)
│   ├── db.php                  # Koneksi PDO SQLite (WAL mode, FK ON, auto-migrate)
│   ├── events.php              # Endpoint SSE realtime (GET /api/events)
│   ├── router.php              # REST API (/api/members, /attendance, /draw, /live, /matches, /leaderboard)
│   └── lib/
│       ├── scoring.php         # Sumber kebenaran validasi skor (rally 21 + deuce + 1/2 set)
│       ├── draw.php            # Undian tim 2v2 random + anti-pasangan beruntun (REQ-018)
│       ├── stats.php           # Derived leaderboard pasangan + statistik individu + riwayat
│       └── events.php          # Versioning & state koordinasi SSE
├── public/
│   ├── index.html              # SPA mobile-first Bahasa Indonesia
│   ├── css/style.css           # Tombol >= 44px, satu tangan, kontras tinggi
│   ├── js/
│   │   ├── scoring.js          # Pendamping validasi skor di layar
│   │   ├── api.js              # Fetch API + EventSource SSE client
│   │   └── app.js              # UI & alur lengkap (Main, Hadir, Klasemen, Riwayat)
│   └── api/index.php           # Front controller FastCGI untuk nginx
├── sql/schema.sql              # Skema tabel SQLite (members, attendance_days, matches, app_state)
├── deploy/
│   ├── nginx.conf.tpl          # Template nginx Termux (127.0.0.1:8080 + SSE buffering off)
│   ├── php-fpm.conf.tpl        # Template pool PHP-FPM ringan (RAM idle < 150 MB)
│   └── cloudflared.yml.example # Contoh konfigurasi Cloudflare Tunnel ke pbdrc.wisanggeni.my.id
├── scripts/
│   ├── start.sh                # Satu perintah nyalakan PHP-FPM + nginx + cloudflared
│   ├── stop.sh                 # Satu perintah matikan ketiganya tanpa proses tertinggal
│   ├── status.sh               # Cek status & estimasi RAM proses
│   ├── backup.sh               # Backup aman SQLite (WAL-safe) ke backups/
│   ├── autopull.py             # Daemon Python 3 (stdlib) polling & fast-forward pull dari origin/main
│   ├── autopull-start.sh       # Nyalakan autopull.py di background (PID: runtime/autopull.pid)
│   └── autopull-stop.sh        # Hentikan autopull.py lewat PID file
├── tests/
│   ├── test_unit.php           # Uji otomatis AC-001 .. AC-012 (54 assertions)
│   └── test_integration.php    # Uji HTTP + live SSE push antar 2 klien AC-010 & AC-014 (16 assertions)
├── docs/PLANNING.md            # Dokumen Fase 1 Planning
└── router_dev.php              # Router lokal untuk pengujian via `php -S`
```

---

## Menjalankan & Menguji Secara Lokal

Prasyarat: PHP 8+ dengan ekstensi `pdo_sqlite`.

```bash
# 1. Jalankan unit test (AC-001 .. AC-012)
php -d extension=pdo_sqlite tests/test_unit.php

# 2. Jalankan integration test HTTP + live SSE (AC-010, AC-014)
php -d extension=pdo_sqlite tests/test_integration.php

# 3. Jalankan server pengembangan lokal
php -d extension=pdo_sqlite -S 127.0.0.1:8080 -t public router_dev.php
# Lalu buka http://127.0.0.1:8080 di browser
```

---

## Panduan Operasional Termux + Cloudflare Tunnel (untuk Kai)

### 1. Instalasi Awal di Termux Android

```bash
pkg update && pkg upgrade -y
pkg install -y php php-fpm nginx git curl python
# Pastikan binary cloudflared (android-arm64) sudah terpasang di PATH
```

### 2. Clone Repo & Konfigurasi Tunnel

```bash
git clone <URL_REPO_GITHUB_PBDRC> ~/pbdrc
cd ~/pbdrc
chmod +x scripts/*.sh
```

Pilih **salah satu** cara autentikasi Cloudflare Tunnel (jangan commit file rahasia ke GitHub):

- **Opsi A (Tunnel Token — paling praktis):**
  ```bash
  echo 'CLOUDFLARED_TOKEN="PASTE_TOKEN_TUNNEL_DI_SINI"' > ~/pbdrc/.env.tunnel
  ```
- **Opsi B (Config file YAML):**
  ```bash
  cp deploy/cloudflared.yml.example deploy/cloudflared.yml
  # Edit deploy/cloudflared.yml dan isi tunnel ID + credentials-file
  ```

### 3. Nyalakan & Matikan (On-Demand)

```bash
# Menyalakan PHP-FPM + nginx (127.0.0.1:8080) + Cloudflare Tunnel (pbdrc.wisanggeni.my.id)
./scripts/start.sh

# Cek status & penggunaan RAM
./scripts/status.sh

# Mematikan ketiganya secara bersih (0 proses tertinggal)
./scripts/stop.sh
```

*(Opsional: untuk uji lokal di WiFi tanpa Tunnel, jalankan `PBDRC_NO_TUNNEL=1 ./scripts/start.sh`.)*

### 4. Backup & Restore Database SQLite

Lokasi file database: `data/badminton.db`.

```bash
# Backup aman (bisa dijalankan bahkan saat aplikasi menyala)
./scripts/backup.sh
# Hasil tersimpan di: backups/badminton-YYYYMMDD-HHMMSS.db

# Restore (matikan aplikasi terlebih dahulu)
./scripts/stop.sh
cp backups/badminton-YYYYMMDD-HHMMSS.db data/badminton.db
rm -f data/badminton.db-wal data/badminton.db-shm
./scripts/start.sh
```

---

## Auto-pull (Termux Android)

Daemon ringan berbasis Python 3 standard library ([scripts/autopull.py](scripts/autopull.py)) untuk memantau commit baru di `origin/main` secara berkala dan menarik perubahan secara aman (`git fetch` + `git merge --ff-only`, tanpa pernah menimpa perubahan lokal).

### 1. Menyiapkan Token GitHub (Read-Only)

Karena repository `pbdrc` bersifat **private**, siapkan **Fine-grained Personal Access Token (PAT)** di GitHub dengan izin minimal:
- **Repository access:** Only select repositories → `pbdrc`
- **Repository permissions:** `Contents: Read-only`

Simpan token di device Termux (jangan pernah commit ke repo):

```bash
mkdir -p ~/.config/pbdrc
chmod 700 ~/.config/pbdrc
cat > ~/.config/pbdrc/.env << 'EOF'
GIT_TOKEN="PASTE_FINE_GRAINED_PAT_READONLY_DI_SINI"
EOF
chmod 600 ~/.config/pbdrc/.env
```

*(Alternatif: export `GIT_TOKEN` langsung di environment shell atau atur path file env lain melalui `AUTOPULL_ENV_FILE`.)*

### 2. Menyalakan & Menghentikan Auto-pull

```bash
# Pastikan executable
chmod +x scripts/autopull.py scripts/autopull-start.sh scripts/autopull-stop.sh

# Menyalakan daemon di background (PID disimpan di runtime/autopull.pid)
./scripts/autopull-start.sh

# Menghentikan daemon secara bersih
./scripts/autopull-stop.sh
```

`scripts/autopull-start.sh` otomatis menolak start ganda apabila `runtime/autopull.pid` masih menunjuk ke proses yang hidup.

### 3. Mengubah Interval Polling & Mode Uji

Interval default adalah **60 detik**. Dapat diubah lewat argumen `--interval` atau environment variable `AUTOPULL_INTERVAL_SEC`:

```bash
# Lewat argumen CLI (mis. tiap 30 detik)
./scripts/autopull-start.sh --interval 30

# Atau lewat environment variable (bisa juga ditaruh di ~/.config/pbdrc/.env)
AUTOPULL_INTERVAL_SEC=120 ./scripts/autopull-start.sh

# Uji 1 siklus tanpa mengubah file (dry-run)
python3 scripts/autopull.py --once --dry-run

# Uji 1 siklus penuh (cek + pull bila ada commit baru)
python3 scripts/autopull.py --once
```

### 4. Lokasi Log & Kebijakan Restart Layanan

- **Lokasi log:** `logs/autopull.log` (juga tampil di stdout saat dijalankan langsung).
- **Melihat log realtime:** `tail -f logs/autopull.log`.
- **Perubahan kode aplikasi (`public/`, `api/`, `sql/`):** langsung aktif setelah pull tanpa perlu restart PHP-FPM/nginx.
- **Perubahan konfigurasi/script (`deploy/`, `scripts/`):** daemon **tidak** me-restart layanan secara otomatis agar koneksi SSE pemain di tengah pertandingan tidak terputus, melainkan menulis peringatan jelas di log:
  `RESTART DIPERLUKAN: jalankan scripts/stop.sh lalu scripts/start.sh`.
- **Verifikasi live di Termux dengan token asli** dilakukan oleh Kai saat deployment di device Android.

---

## Matriks Bukti Acceptance Criteria (PRD Seksi 11 — untuk QA Ruby)

| AC | Ringkasan | Implementasi Utama | Bukti Uji Otomatis |
|---|---|---|---|
| **AC-001** | Tambah anggota unik & langsung muncul | `api/router.php` (`POST /api/members`), `sql/schema.sql` (`UNIQUE COLLATE NOCASE`) | `tests/test_unit.php` |
| **AC-002** | Pilih hadir hari itu; tidak hadir tak masuk undian | `api/router.php` (`POST /api/attendance`), `api/lib/draw.php` | `tests/test_unit.php` |
| **AC-003** | Undi 4..8 pemain 2v2 tanpa ganda; < 4 ditolak jelas | `api/lib/draw.php` (`pbdrc_draw_teams`) | `tests/test_unit.php` |
| **AC-004** | Skor live: 21-15 sah (+1 poin); deuce 20-20 selisih 2 tanpa cap (24-22, 31-29) | `public/js/app.js`, `public/js/scoring.js`, `api/lib/scoring.php` | `tests/test_unit.php` |
| **AC-005** | Hasil akhir 21-15 & 18-21 → Seri 1-1, masing-masing +1 poin | `api/lib/scoring.php`, `api/lib/stats.php` | `tests/test_unit.php` |
| **AC-006** | Skor tidak valid (mis. 21-20, 15-10) ditolak & tidak tersimpan | `api/lib/scoring.php`, `api/router.php` (`POST /api/matches`) | `tests/test_unit.php` |
| **AC-007** | Istirahat tidak masuk undian; kembali siap masuk undian berikutnya | `api/router.php`, `api/lib/draw.php`, `public/js/app.js` | `tests/test_unit.php` |
| **AC-008** | Leaderboard pasangan total poin = jumlah set menang di riwayat (derived) | `api/lib/stats.php` (`pbdrc_compute_leaderboard`) | `tests/test_unit.php` |
| **AC-009** | Statistik per orang + hari main tampil sebagai info pendukung, bukan ranking utama | `api/lib/stats.php`, `public/index.html`, `public/js/app.js` | `tests/test_unit.php` |
| **AC-010** | Data bisa dibuka HP lain tanpa login & tampil sama | `public/index.html`, `api/router.php`, `deploy/nginx.conf.tpl` | `tests/test_integration.php` (live subdomain diuji Kai) |
| **AC-011** | Tidak ada reset harian; total poin pasangan akumulasi lintas hari | `api/lib/stats.php` (query seluruh `matches`) | `tests/test_unit.php` |
| **AC-012** | Match pengecualian 1 set (21-15 saja) sah, pemenang +1 poin, bisa undi baru | `sql/schema.sql`, `api/lib/scoring.php`, `public/js/app.js` | `tests/test_unit.php` |
| **AC-013** | Script `start.sh` & `stop.sh` menyalakan/mematikan nginx + PHP-FPM + Tunnel bersih | `scripts/start.sh`, `scripts/stop.sh`, `deploy/*.tpl` | `bash -n` lulus (uji Termux oleh Kai) |
| **AC-014** | Realtime SSE: skor dari HP pertama muncul di HP lain tanpa refresh | `api/events.php`, `api/lib/events.php`, `public/js/api.js` | `tests/test_integration.php` (latensi ~300 ms) |
