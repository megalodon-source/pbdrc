# PRD — Turnamen Badminton Internal

- **Produk:** Website hiburan turnamen internal badminton
- **Versi PRD:** 1.5
- **Tanggal:** 10 Des 2026
- **Status:** Final (grill Q1–Q10 selesai, shared understanding dikonfirmasi Dave 10 Des 2026 17:00 WITA; koreksi leaderboard 17:08; keputusan hosting Termux 18:39; domain + builder Antigravity 18:56; subdomain + peran 19:01; stack PHP diputus 22:22)
- **Pemilik dokumen:** Dave
- **Builder:** Dave via Antigravity (+ GitHub)
- **QA:** Ruby via GitHub API
- **Operator (pasca-QA):** Kai (Termux + Cloudflare)
- **Akses repo GitHub:** Ruby + Kai
- **Repo GitHub:** `pbdrc` (diputus Dave 11 Des 2026 08:03 WITA)
- **Subdomain:** `pbdrc.wisanggeni.my.id`
- **Stack:** PHP + SQLite (PDO) + SSE, nginx + PHP-FPM di Termux
- **Folder task:** `workspace/tasks/turnamen-badminton-internal/`

## Changelog

- **v1.0 (10 Des 2026 17:01):** Final pertama dari hasil grill Q1–Q10.
- **v1.1 (10 Des 2026 17:08):** Koreksi Dave — leaderboard bukan per orang tapi per pasangan (1 set = 1 poin); match 1 set sebagai pengecualian bila ada yang hanya bisa main 1 set (normalnya 2 set baru rolling). Statistik per orang tetap ada sebagai info pendukung, bukan ranking utama.
- **v1.2 (10 Des 2026 18:39):** Keputusan hosting Dave — aplikasi jalan di device Android (Termux) sebagai web hosting, Cloudflare Tunnel sebagai jembatan ke internet via subdomain eksisting. Tech stack ganti dari Pages + Worker + D1 menjadi PocketBase (Go + SQLite) + Cloudflare Tunnel. Kedua sistem bersifat opsional: hanya dinyalakan saat dibutuhkan atau terjadwal, dimatikan saat tidak digunakan. Ringan untuk Android dan realtime.
- **v1.3 (10 Des 2026 18:56):** Domain diputus Dave — pakai `wisanggeni.my.id` (OQ-01 terjawab). Builder diputus Dave — coding dicoba Dave sendiri via Antigravity; Ruby QA.
- **v1.4 (10 Des 2026 19:01):** Subdomain diputus Dave — `pbdrc.wisanggeni.my.id`. Alur diputus Dave — Dave bangun via Antigravity + GitHub; Ruby cek via GitHub API; setelah lolos QA, sistem di-handle Kai (akses Termux + Cloudflare). Akses repo GitHub: Ruby + Kai.
- **v1.5 (10 Des 2026 22:22):** Stack diputus Dave — PHP + SQLite (PDO) + SSE, nginx + PHP-FPM di Termux. PocketBase DIBATALKAN sebagai stack (alasan: komparasi `KOMPARASI_Bahasa_Pemrograman.md` + `KOMPARASI_PHP_vs_NodeJS.md` — driver SQLite PHP matang tanpa kompilasi, RAM/baterai paling irit, operasi Kai paling sederhana, portabilitas cPanel terbaik). Realtime ganti dari PocketBase subscription menjadi SSE. Tunnel dan `pbdrc.wisanggeni.my.id` tetap.
- **v1.5 (11 Des 2026 08:03):** Nama repo diputus Dave — `pbdrc` (sama dengan prefix subdomain). Bukan perubahan versi, hanya melengkapi open question nama repo di v1.4.

## 1. Overview

Turnamen badminton internal dimainkan santai oleh 4–8 orang yang hadirnya berubah tiap hari. Selama ini tim dipilih manual, skor dicatat di kepala atau kertas, dan tidak ada catatan pasangan mana yang paling cocok dan siapa yang paling rajin datang.

Produk ini menyelesaikan itu: satu website yang dibuka di HP di lapangan — pilih siapa yang datang hari itu, undi tim ganda 2v2 secara random per match, catat skor rally point 21, ganti tim habis match selesai, dan simpan semuanya sebagai catatan akumulasi. Website-nya sendiri tinggal di satu device Android (Termux) dan hanya dinyalakan saat dibutuhkan, diakses lewat subdomain eksisting via Cloudflare Tunnel. Tujuan produk dalam satu kalimat: membuat pengundian tim, pencatatan skor, dan nilai akhir per pasangan menjadi cepat, adil, dan terlihat semua orang.

## 2. Goals dan Non-Goals

### Goals (terukur)

- G1. Pengundian tim 2v2 dari daftar hadir selesai dalam < 10 detik dan tanpa pemain ganda dalam satu match.
- G2. Satu match 2 set bisa dicatat sampai selesai dalam < 2 menit (mode input hasil akhir) dari HP.
- G3. Leaderboard per pasangan selalu menampilkan total poin (1 set = 1 poin) yang benar (0 kesalahan hitung pada pengujian).
- G4. Data satu hari main tidak hilang saat HP ditutup, aplikasi dimatikan, atau link dibuka dari HP lain saat aplikasi menyala.
- G5. Update leaderboard realtime: perubahan skor terlihat di HP lain dalam < 1 detik (WiFi yang sama) dan < 2 detik (via Tunnel).
- G6. Aplikasi bisa dinyalakan dan dimatikan sesuai kebutuhan (on-demand / terjadwal); saat mati, tidak ada proses yang berjalan di device Android.

### Non-Goals (versi ini)

- Tidak ada login, akun, atau password.
- Tidak ada payment, iuran, atau hadiah.
- Tidak ada jadwal turnamen tetap, bracket, atau sistem gugur.
- Tidak ada leaderboard per orang sebagai ranking utama (statistik per orang hanya info pendukung).
- Tidak ada wasit digital, video, atau analisis teknik bermain.
- Tidak ada notifikasi otomatis (WhatsApp / Telegram / push).
- Tidak ada hosting always-on 24/7 — aplikasi sengaja opsional dan dimatikan saat tidak digunakan.

## 3. Pengguna dan persona

- **Pemain (satu-satunya aktor):** anggota internal yang main badminton bareng. Membuka link di HP, melihat siapa yang hadir, ikut undian tim, melihat skor dan leaderboard pasangan. Tidak perlu login, tidak perlu install. Semua pemain punya hak yang sama: tambah anggota, pilih hadir, undi tim, input skor, pencet istirahat.
- **Operator (Kai):** setelah lolos QA, Kai yang meng-handle sistem — menyalakan dan mematikan aplikasi di device Android (Termux) saat dibutuhkan atau sesuai jadwal, dan mengelola Cloudflare Tunnel ke `pbdrc.wisanggeni.my.id`. Kai yang punya akses ke Termux device dan Cloudflare.
- **QA (Ruby):** memeriksa kode di GitHub via GitHub API dan memvonis lolos/gagal terhadap Acceptance Criteria PRD seksi 11 sebelum handoff ke Kai.
- **Batasan:** tidak ada peran admin di dalam aplikasi. Kepercayaan antar pemain diasumsikan — siapa saja bisa input skor, karena grup kecil internal 4–8 orang.

## 4. Requirements

| ID | Prioritas | Requirement |
|----|-----------|-------------|
| REQ-001 | Must | Pengguna bisa tambah anggota baru dengan nama saja. |
| REQ-002 | Must | Pengguna bisa memilih siapa saja yang hadir pada hari itu dari daftar anggota. |
| REQ-003 | Must | Sistem mengundi tim ganda 2v2 secara random dari pemain hadir yang tidak istirahat, tanpa pemain yang sama muncul dua kali dalam satu match. |
| REQ-004 | Must | Satu match normalnya terdiri dari 2 set rally point 21; pengecualian 1 set bila ada pemain yang hanya bisa main 1 set (lihat REQ-021). |
| REQ-005 | Must | Deuce 20-20 harus selisih 2 tanpa cap. |
| REQ-006 | Must | Hasil 1-1 dihitung seri, masing-masing tim mendapat 1 poin, lalu undi tim baru. |
| REQ-007 | Must | Pengguna bisa input skor live per poin (tombol +1 tiap rally). |
| REQ-008 | Must | Pengguna bisa input hasil akhir set secara langsung (mis. 21-15). |
| REQ-009 | Must | Pemain hadir bisa menandai dirinya istirahat dan tidak ikut undian match berikutnya; bisa kembali siap main kapan saja. |
| REQ-010 | Must | Pemain yang habis main (2 set, atau 1 set pada match pengecualian) boleh ikut undian lagi pada match berikutnya. |
| REQ-011 | Should | Statistik per orang (total set menang individu + jumlah hari main) tampil sebagai info pendukung, bukan leaderboard. |
| REQ-012 | Must | Leaderboard per pasangan menampilkan total poin (1 set menang = 1 poin) akumulasi semua hari, diurutkan tertinggi ke terendah. |
| REQ-013 | Must | Statistik kehadiran per orang (jumlah hari main) tampil terpisah dari poin kemenangan. |
| REQ-014 | Must | Riwayat match tercatat per hari (tanggal, tim, skor set, pemenang set, jumlah set). |
| REQ-015 | Must | Data tersimpan di device Android (SQLite lokal) dan bisa dilihat semua orang lewat subdomain eksisting saat aplikasi menyala, tanpa login. |
| REQ-016 | Must | Tampilan mobile-first, bisa dipakai dengan satu tangan di lapangan. |
| REQ-017 | Should | Pengguna bisa melihat leaderboard dan riwayat tanpa harus ikut main hari itu. |
| REQ-018 | Should | Undian tidak memasangkan dua pemain yang sama persis sebagai pasangan pada match berturut-turut bila ada alternatif lain. |
| REQ-019 | Could | Pengguna bisa mengoreksi skor match yang baru saja disimpan pada hari yang sama. |
| REQ-020 | Won't | Login, peran admin, bracket turnamen, dan notifikasi otomatis — tidak dikerjakan di versi ini. |
| REQ-021 | Must | Match 1 set boleh disimpan sebagai pengecualian bila ada pemain yang hanya bisa main 1 set; poin dihitung 1 set = 1 poin untuk pasangan pemenang, lalu rolling pemain. |
| REQ-022 | Must | Aplikasi berjalan di Termux Android dan hanya dinyalakan saat dibutuhkan atau terjadwal; saat dimatikan, nginx, PHP-FPM, dan Cloudflare Tunnel berhenti dan tidak ada proses yang berjalan. |
| REQ-023 | Must | Perubahan skor tersiar realtime via SSE ke semua HP yang membuka halaman (tanpa refresh manual). |
| REQ-024 | Must | Akses dari internet memakai subdomain `pbdrc.wisanggeni.my.id` via Cloudflare Tunnel (tanpa port forwarding, HTTPS). |
| REQ-025 | Must | Kode sumber disimpan di GitHub; Ruby memeriksa via GitHub API; setelah lolos QA, operasional sistem (Termux + Cloudflare) di-handle Kai. Akses repo: Ruby + Kai. |

## 5. Core Features

### F1. Manajemen anggota

- Deskripsi: daftar anggota internal, tambah anggota baru, pilih hadir hari itu.
- Aturan bisnis: nama anggota wajib unik (tidak boleh dua nama persis sama); tambah anggota hanya butuh nama; anggota yang tidak hadir hari itu tidak masuk undian.
- Edge case: nama yang sama dengan beda kapitalisasi ditolak sebagai duplikat; daftar anggota kosong → halaman undian menampilkan pesan "tambah anggota dulu".

### F2. Pengundian tim random

- Deskripsi: dari pemain hadir yang siap main, sistem mengacak dan membentuk tim 2v2 per match.
- Aturan bisnis: satu match butuh 4 pemain siap main; pemain yang sama tidak muncul dua kali dalam satu match; pemain istirahat tidak masuk undian; pemain yang habis main (2 set, atau 1 set pada match pengecualian) boleh masuk undian lagi.
- Edge case: pemain siap main < 4 orang → undian ditahan dengan pesan jumlah kurang; pemain siap main 5 atau 7 orang → 4 diundi main, sisanya menunggu (mereka tetap berstatus siap main untuk match berikutnya); pemain siap main 6 orang → 4 main, 2 menunggu.

### F3. Pencatatan skor — live per poin

- Deskripsi: saat match berjalan, skor tiap set dihitung dengan tombol +1 per tim.
- Aturan bisnis: set berakhir saat satu tim mencapai 21 dengan selisih minimal 2; pada 20-20, set berlanjut sampai selisih 2 tanpa cap (mis. 24-22, 31-29 sah); pemenang set mendapat 1 poin untuk pasangannya.
- Edge case: tombol salah pencet → ada tombol kurang (-1) sebelum set disimpan; set yang sudah selesai tidak bisa diubah skor live-nya lagi.

### F4. Pencatatan skor — input hasil akhir

- Deskripsi: habis main, pengguna mengisi skor akhir tiap set secara langsung.
- Aturan bisnis: tiap set wajib diisi dua angka (skor tim A dan tim B); sistem memvalidasi pemenang set sesuai aturan rally 21 + deuce selisih 2 tanpa cap; skor yang tidak memenuhi aturan (mis. 21-20, 15-10) ditolak dengan pesan yang jelas. Match normal mengisi 2 set; match pengecualian 1 set hanya mengisi set 1 dan menandai "hanya 1 set".
- Edge case: hasil 1-1 → masing-masing tim +1 poin, status match "Seri", langsung bisa undi baru. Match 1 set → pemenang set mendapat +1 poin, langsung bisa undi baru.

### F5. Istirahat bebas

- Deskripsi: pemain hadir bisa menandai istirahat atau kembali siap main kapan saja.
- Aturan bisnis: pemain istirahat tidak masuk undian; pemain istirahat tetap tercatat hadir hari itu; mengubah status tidak menghapus skor yang sudah didapat.
- Edge case: semua pemain hadir berstatus istirahat → undian ditahan dengan pesan "semua sedang istirahat".

### F6. Statistik per orang (pendukung, bukan leaderboard)

- Deskripsi: info per anggota — total set menang individu dan jumlah hari main — tampil terpisah di bawah leaderboard pasangan.
- Aturan bisnis: angka ini dihitung dari riwayat (derived), bukan disimpan terpisah; tidak ada ranking utama per orang.
- Edge case: anggota baru dengan 0 set menang tetap tampil dengan angka 0.

### F7. Leaderboard pasangan (ranking utama)

- Deskripsi: ranking pasangan dua pemain berdasarkan total poin akumulasi semua hari. 1 set menang = 1 poin.
- Aturan bisnis: tiap set menang menambah +1 poin untuk pasangan itu (bukan per pemain, tapi per pasangan); pasangan hanya terbentuk dari match yang benar-benar dimainkan bersama; ranking diurutkan total poin tertinggi; match 1 set menyumbang maksimal 1 poin, match 2 set maksimal 2 poin. Satu pemain bisa muncul di beberapa pasangan dengan poin berbeda (mis. A-B 5 poin, A-C 2 poin); tiap pasangan dihitung terpisah.
- Edge case: pasangan yang baru sekali main bareng dan menang 2 set tetap tampil, dengan jumlah match bareng ditampilkan sebagai konteks.

### F8. Riwayat match

- Deskripsi: log semua match per hari — tanggal, tim, skor set, pemenang set, jumlah set (1 atau 2).
- Aturan bisnis: riwayat tidak bisa dihapus diam-diam; tiap match menyimpan tanggal main; riwayat bisa difilter per hari.
- Edge case: hari tanpa match → riwayat hari itu kosong, bukan error.

### F9. Operasional on-demand (nyala saat dibutuhkan, mati saat tidak dipakai)

- Deskripsi: nginx, PHP-FPM, dan Cloudflare Tunnel dijalankan dari Termux hanya saat dibutuhkan atau sesuai jadwal, lalu dimatikan.
- Aturan bisnis: satu perintah untuk menyalakan (nginx + PHP-FPM + Tunnel), satu perintah untuk mematikan; saat mati, tidak ada proses yang berjalan; data tetap aman di file SQLite dan bisa dibuka lagi saat dinyalakan.
- Edge case: HP mati atau Termux tertutup saat main → aplikasi tidak bisa diakses sampai dinyalakan lagi; data yang sudah tersimpan tidak hilang karena tersimpan di file SQLite.

## 6. User Flow

### Alur utama — satu hari main

1. Kai menyalakan aplikasi di device Android (satu perintah: nginx + PHP-FPM + Tunnel) → aplikasi bisa diakses lewat `pbdrc.wisanggeni.my.id`.
2. Pemain membuka link website di HP → melihat daftar anggota dan leaderboard pasangan.
3. Pemain menandai siapa saja yang hadir hari itu (termasuk dirinya) → sistem menyimpan daftar hadir hari itu.
4. Pemain menekan "Undi Tim" → sistem mengacak 4 pemain siap main menjadi Tim A (2 orang) vs Tim B (2 orang).
5. Pemain main di lapangan — normalnya 2 set; bila ada yang hanya bisa main 1 set, match cukup 1 set → skor dicatat live per poin (F3) atau diisi hasil akhirnya habis main (F4). Leaderboard di HP lain ikut berubah realtime tanpa refresh.
6. Pemain menekan "Simpan Hasil" → sistem memvalidasi skor, menambah poin ke pasangan pemenang tiap set, mencatat riwayat.
7. Sistem menampilkan tombol "Undi Tim Baru" → kembali ke langkah 4 dengan tim baru; pemain yang mau istirahat menekan "Istirahat" sebelum undian.
8. Selesai main, Kai mematikan aplikasi (satu perintah) → nginx, PHP-FPM, dan Tunnel berhenti.

### Alur gagal

- Undi dengan pemain siap < 4 → pesan "Butuh minimal 4 pemain siap main", undian tidak jalan.
- Input skor akhir tidak valid (mis. 21-20) → pesan "Skor tidak valid: pemenang set harus unggul minimal 2 poin", data tidak tersimpan.
- Link dibuka saat aplikasi dimatikan → halaman tidak bisa diakses (Tunnel mati); pesan yang tampil adalah pesan standar browser/Tunnel, bukan data lama.
- Nama anggota duplikat → pesan "Nama sudah ada", anggota tidak ditambah.

## 7. Data dan Database Schema

Entitas (tabel SQLite, diakses PHP via PDO):

- **members:** `id` (TEXT, PK), `name` (TEXT, unik, wajib), `created_at` (TEXT, ISO 8601).
- **attendance_days:** `id` (TEXT, PK), `member_id` (TEXT, FK → members.id), `date` (TEXT, YYYY-MM-DD), `present` (INTEGER 0/1). Satu baris per anggota per hari; kehadiran dihitung dari jumlah `date` berbeda per anggota.
- **matches:** `id` (TEXT, PK), `date` (TEXT), `team_a_1`, `team_a_2`, `team_b_1`, `team_b_2` (TEXT, FK → members.id), `set_count` (INTEGER, 1 atau 2), `set1_a`, `set1_b`, `set2_a`, `set2_b` (INTEGER, `set2_*` NULL bila `set_count` = 1), `created_at` (TEXT, ISO 8601).
- **Aturan integritas:** skor set wajib memenuhi aturan rally 21 + deuce selisih 2 tanpa cap; satu match wajib punya 4 pemain berbeda; poin per pasangan dihitung (derived) dari `matches` (1 set menang = 1 poin), bukan disimpan terpisah — supaya tidak ada angka yang bisa berbeda antara leaderboard dan riwayat.
- **Pemisahan data:** satu grup internal saja, tidak ada multi-tenant di versi ini.
- **Backup:** file SQLite (`data/badminton.db`) dicopy sebagai backup; restore dengan mengembalikan file itu.

## 8. Architecture

- **Device Android (Termux):** satu-satunya server. nginx + PHP-FPM menyajikan frontend + API, SQLite (PDO) sebagai database — semuanya paket resmi Termux (`pkg install php php-fpm nginx`).
- **Frontend (single-page web app):** halaman anggota + hadir, halaman undian + skor live, halaman input hasil akhir, halaman leaderboard pasangan (+ statistik per orang + kehadiran), halaman riwayat. Dibangun vanilla HTML + CSS + JavaScript, disajikan nginx sebagai file statis.
- **Backend (PHP):** API `members`, `attendance`, `matches` (tambah anggota, simpan hadir, undi tim, simpan match, baca leaderboard pasangan, baca riwayat); validasi skor (rally 21 + deuce) di PHP — backend adalah sumber kebenaran, validasi layar di JS hanya pendamping; hitung derived poin pasangan dari `matches`; endpoint SSE (`GET /api/events`) mendorong perubahan skor dan leaderboard ke semua HP tanpa refresh.
- **Cloudflare Tunnel (`cloudflared`, dikelola Kai):** jembatan keluar ke internet. Tunnel memetakan `pbdrc.wisanggeni.my.id` ke nginx di `127.0.0.1:8080`. Tanpa port forwarding, akses HTTPS.
- **Aliran data:** HP pemain → (WiFi/LAN langsung atau Tunnel via subdomain) → nginx → PHP-FPM → SQLite lokal (PDO) → SSE push kembali ke semua HP. Tidak ada data yang hanya tersimpan di satu HP pemain; semua data tinggal di device Android.
- **On-demand:** nginx + PHP-FPM + `cloudflared` dijalankan bersama lewat satu script start dan dihentikan lewat satu script stop (atau jadwal Termux). Saat mati, tidak ada proses yang berjalan dan tidak ada akses dari internet.

## 9. Tech Stack

- **Bahasa backend: PHP 8 (PHP-FPM).** Alasan: paket resmi Termux, RAM pool belasan MB, start < 1 detik, proses pendek yang irit baterai; aturan validasi skor ditulis di PHP sebagai sumber kebenaran. Diputus Dave 22:22 setelah komparasi `KOMPARASI_PHP_vs_NodeJS.md` (PHP vs Node.js) dan `KOMPARASI_Bahasa_Pemrograman.md` (PHP/Node vs PocketBase).
- **Web server: nginx (paket resmi Termux).** Alasan: menyajikan file statis frontend + meneruskan API ke PHP-FPM; konfigurasi standar yang Kai kenal.
- **Database: SQLite (PDO bawaan PHP, WAL mode).** Alasan: driver bawaan yang stabil ±20 tahun tanpa kompilasi; file lokal di device, baca/tulis hitungan mikrodetik tanpa lewat jaringan, nol konfigurasi, backup tinggal copy file. Paling ringan dan paling cepat untuk grup 4–15 orang dengan konkurensi rendah.
- **Realtime: SSE (Server-Sent Events).** Alasan: arus satu arah (server → client) tepat guna untuk sinkronisasi leaderboard; tanpa library tambahan — satu endpoint PHP yang mengirim `data: {...}` tiap ada perubahan.
- **Bahasa frontend: JavaScript (vanilla, tanpa framework berat) + HTML + CSS.** Alasan: cepat dibuka di HP, tidak perlu build rumit, mudah di-QA, memanggil API PHP + SSE.
- **Jembatan internet: Cloudflare Tunnel (`cloudflared`).** Alasan: tanpa port forwarding, HTTPS otomatis lewat `pbdrc.wisanggeni.my.id`, Tunnel bisa dimatikan bersama aplikasi saat tidak digunakan.
- **MVP vs production:** MVP memakai stack di atas apa adanya; tidak ada auth, tidak ada layanan berbayar tambahan. Naik kelas hanya bila grup membesar (mis. multi-grup) — di luar versi ini. Stack yang DIBATALKAN: PocketBase (Go + SQLite) — lihat changelog v1.5.

## 10. Non-Functional Requirements

- NFR-01 Performa: halaman utama termuat < 3 detik di koneksi HP biasa; undian tim selesai < 10 detik.
- NFR-02 Realtime: perubahan skor / leaderboard terlihat di HP lain dalam < 1 detik (WiFi yang sama) dan < 2 detik (via Tunnel).
- NFR-03 Ringan di Android: nginx + PHP-FPM + Tunnel berjalan dengan RAM total < 150 MB saat idle dan tidak menguras baterai secara nyata selama satu sesi main (2–3 jam); start aplikasi (nginx + PHP-FPM + Tunnel sampai bisa diakses) < 30 detik.
- NFR-04 Mobile: semua tombol utama bisa ditekan dengan satu tangan, ukuran tombol minimal 44px, tidak ada teks yang terpotong di layar HP.
- NFR-05 Keandalan: data match yang sudah tersimpan tidak hilang saat aplikasi dimatikan atau HP di-restart (data di file SQLite).
- NFR-06 Keamanan: tanpa login, tidak ada data pribadi selain nama anggota; tidak ada password atau kredensial di kode; akses internet hanya lewat Tunnel ke subdomain eksisting.
- NFR-07 Aksesibilitas: semua teks berbahasa Indonesia, istilah teknis badminton (rally point, deuce, set) dipakai apa adanya.

## 11. Acceptance Criteria

- AC-001 Tambah anggota dengan nama unik berhasil dan langsung muncul di daftar.
- AC-002 Pilih hadir hari itu berhasil; yang tidak hadir tidak masuk undian.
- AC-003 Undian 4 pemain menghasilkan 2 tim berbeda tanpa pemain ganda; undian dengan < 4 pemain siap ditolak dengan pesan jelas.
- AC-004 Skor live: set 21-15 berakhir dan pasangan pemenang mendapat +1 poin; set 20-20 berlanjut sampai selisih 2 (mis. 24-22 sah, 21-20 tidak sah).
- AC-005 Input hasil akhir 21-15 dan 18-21 tersimpan sebagai seri 1-1, masing-masing pasangan +1 poin.
- AC-006 Input skor tidak valid (mis. 21-20) ditolak dan tidak tersimpan.
- AC-007 Pemain istirahat tidak masuk undian; kembali siap main bisa masuk undian berikutnya.
- AC-008 Leaderboard pasangan menampilkan total poin (1 set = 1 poin) yang sama dengan jumlah set menang pasangan itu di riwayat.
- AC-009 Statistik per orang (set menang individu + hari main) tampil sebagai info pendukung, bukan sebagai ranking utama.
- AC-010 Data bisa dibuka dari HP lain lewat subdomain eksisting tanpa login dan menampilkan data yang sama saat aplikasi menyala.
- AC-011 Tidak ada reset harian; total poin pasangan bertambah terus lintas hari.
- AC-012 Match pengecualian 1 set (21-15 saja) tersimpan sah, pasangan pemenang +1 poin, lalu bisa undi tim baru.
- AC-013 Start dan stop bekerja: satu perintah menyalakan nginx + PHP-FPM + Tunnel sampai bisa diakses lewat subdomain; satu perintah mematikan ketiganya dan tidak ada proses yang tertinggal.
- AC-014 Realtime: skor yang disimpan dari satu HP muncul di HP lain via SSE tanpa refresh manual.

## 12. Out of Scope

- Login, akun, peran admin, dan hak akses berbeda per pengguna.
- Leaderboard per orang sebagai ranking utama.
- Bracket turnamen, jadwal tetap, dan sistem gugur.
- Payment, iuran, hadiah, dan poin kehadiran sebagai poin kemenangan.
- Set ke-3 penentu — hasil 1-1 selalu seri.
- Hosting always-on 24/7.
- Notifikasi WhatsApp / Telegram / push.
- Multi-grup atau multi-tenant.
- Analisis teknik bermain, video, dan statistik rally per poin (hanya skor set yang disimpan).

## 13. Risiko dan Asumsi

- **Risiko R1:** Tanpa login, siapa saja yang punya link bisa input skor salah. Mitigasi: riwayat match transparan untuk semua; koreksi skor hari yang sama dipertimbangkan sebagai Could (REQ-019); grup kecil saling percaya.
- **Risiko R2:** Skor salah input tidak ketahuan sampai leaderboard berubah. Mitigasi: validasi aturan skor di backend; halaman riwayat menampilkan semua match hari itu sehingga kesalahan langsung terlihat.
- **Risiko R3:** Match 1 set bisa dipakai untuk menghindar dari set ke-2. Mitigasi: match 1 set ditandai jelas di riwayat (jumlah set = 1) sehingga terlihat; normalnya tetap 2 set.
- **Risiko R4:** Device Android mati / Termux tertutup / Tunnel putus saat main → aplikasi tidak bisa diakses. Mitigasi: aplikasi memang on-demand; data yang sudah tersimpan aman di file SQLite; nyalakan lagi dengan satu perintah, data kembali.
- **Risiko R5:** Device Android kehabisan baterai / storage saat dipakai hosting. Mitigasi: HP dicas selama main; PHP-FPM ringan (pool belasan MB); database SQLite kecil (ribuan match masih < 10 MB); backup file SQLite berkala.
- **Asumsi A1:** Mayoritas pengguna membuka website dari HP di lapangan. Verifikasi: uji langsung di HP saat demo pertama.
- **Asumsi A2:** Jumlah anggota tetap kecil (4–15 orang). Verifikasi: leaderboard dan undian diuji dengan 4, 6, dan 8 pemain.
- **Asumsi A3:** Device Android yang dipakai hosting tetap di lokasi main selama sesi (WiFi / internet stabil). Verifikasi: uji akses via subdomain saat demo pertama.

## 14. Open Questions

- **OQ-01 — TERJAWAB 19:01: subdomain `pbdrc.wisanggeni.my.id`.** Dipakai sebagai hostname lengkap untuk Tunnel.
- Tidak ada pertanyaan lain yang memblokir pengerjaan. Satu hal yang diserahkan ke implementasi (bukan ke Dave): detail tampilan leaderboard pasangan — selama angka dan urutannya benar, layout boleh diputuskan saat build.

## 15. Milestones

- **MVP (rilis pertama):** F1–F9 lengkap — anggota, hadir, undian, skor live + hasil akhir (termasuk match 1 set), istirahat, leaderboard pasangan + statistik per orang + kehadiran, riwayat, data PHP + SQLite (PDO) di Termux, akses via `pbdrc.wisanggeni.my.id` + Tunnel, realtime SSE, script start/stop. Alur rilis: Dave build via Antigravity + GitHub → Ruby QA via GitHub API (lolos/gagal per Acceptance Criteria) → Kai handle operasional (Termux + Cloudflare).
- **Fase lanjutan (ditunda):** koreksi skor hari yang sama (REQ-019), penghindaran pasangan yang sama berturut-turut (REQ-018), filter riwayat per pemain, jadwal otomatis nyala/mati (bila Dave mau).

## 16. Success Metrics

- Website dipakai pada satu hari main sungguhan: minimal 1 match 2 set tercatat dari undian sampai leaderboard pasangan.
- Nol kesalahan hitung: total poin pasangan di leaderboard sama dengan jumlah di riwayat pada pengujian.
- Waktu input hasil akhir satu match < 2 menit.
- Semua pemain yang hadir hari itu bisa membuka link yang sama dan melihat data yang sama saat aplikasi menyala.
- Start aplikasi sampai bisa diakses < 30 detik; update realtime terlihat di HP lain tanpa refresh.

## 17. Lampiran

- **Glosarium:** lihat KONTRAK.md di folder task yang sama.
- **Referensi:** hasil grill Q1–Q10 + koreksi 17:08 + keputusan hosting 18:39 (KONTRAK.md); Panduan PRD `workspace/tasks/pra-coding/PANDUAN-PRD.md`; contoh PRD padel `workspace/user/files/PRD_Booking_Lapangan_Padel_Multitenant_2_m6t0.md` (referensi knowledge saja).
