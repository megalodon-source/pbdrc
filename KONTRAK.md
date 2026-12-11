# KONTRAK — Turnamen Badminton Internal

- **Task:** Website hiburan turnamen internal badminton — pengundian tim random, penghitungan skor, nilai akhir per pasangan.
- **Pemilik:** Dave
- **Tanggal:** 10 Des 2026
- **Status:** Grill SELESAI + shared understanding dikonfirmasi Dave 10 Des 2026 17:00 WITA. PRD v1.5 Final (stack PHP 22:22). Coding oleh Dave via Antigravity + GitHub; QA Ruby via GitHub API; operator Kai.
- **Builder:** Dave via Antigravity + GitHub
- **QA:** Ruby via GitHub API
- **Operator (pasca-QA):** Kai (Termux + Cloudflare)
- **Akses repo GitHub:** Ruby + Kai
- **Repo GitHub:** `pbdrc` (diputus Dave 11 Des 2026 08:03 WITA)
- **Subdomain:** `pbdrc.wisanggeni.my.id`
- **Stack:** PHP + SQLite (PDO) + SSE, nginx + PHP-FPM di Termux
- **Folder task:** `workspace/tasks/turnamen-badminton-internal/`

## Tujuan

Bangun website online tanpa login yang dipakai di lapangan untuk internal 4–8 orang: pilih siapa yang hadir hari itu, undi tim ganda 2v2 per match, catat skor rally point 21, dan tampilkan leaderboard per pasangan (1 set menang = 1 poin) — semuanya akumulasi total tanpa reset harian. Normalnya 1 match itu 2 set baru rolling pemain; pengecualian bila ada yang hanya bisa main 1 set, match boleh selesai setelah 1 set lalu rolling.

Hosting: device Android (Termux) sebagai web hosting, Cloudflare Tunnel sebagai jembatan ke internet via `pbdrc.wisanggeni.my.id`. Stack PHP + SQLite (PDO) + SSE, nginx + PHP-FPM — diputus Dave 22:22 setelah komparasi (driver SQLite PHP matang tanpa kompilasi, RAM/baterai paling irit, operasi Kai paling sederhana, portabilitas cPanel terbaik). Sistem bersifat opsional: hanya dinyalakan saat dibutuhkan atau terjadwal, dimatikan saat tidak digunakan.

## Keputusan hasil grill (10 Des 2026, Q1–Q10)

- **Q1 — Format tim: B.** Ganda 2v2, tim diacak ulang tiap pertandingan.
- **Q2 — Format turnamen: jawaban custom Dave.** Fleksibel berbasis kehadiran hari itu, bukan liga atau sistem gugur. Pilih siapa saja yang datang hari itu, bisa tambah anggota. Sistem main rally point 21 per set, 2 set per match, habis itu baru ganti tim lagi. Kalau orangnya kurang atau hanya 4–8 orang, yang habis main 2 set boleh main lagi. Tujuan: melihat pasangan mana yang ideal dengan perolehan kemenangan terbanyak dan yang paling aktif datang. Sistem fleksibel dan dinamis sebagai catatan dan pemilihan tim.
- **Q3 — Nilai akhir: A (dikoreksi 17:08, lihat Koreksi).** Jumlah set menang saja, 1 set = 1 poin. Kehadiran dicatat terpisah sebagai statistik, bukan poin.
- **Q4 — Pemain ganjil / istirahat: C.** Bebas pilih istirahat. Yang mau istirahat pencet istirahat, slot kosong diisi dari yang siap main. Tidak ada giliran paksa.
- **Q5 — Cara input skor: C.** Keduanya bisa — live per poin dan input hasil akhir set.
- **Q6 — Hasil 1-1: A.** Seri saja, masing-masing tim dapat 1 set menang, langsung undi tim baru. Tidak ada set ke-3.
- **Q7 — Pasangan ideal: A.** Total set menang saat berpasangan itu main bareng.
- **Q8 — Leaderboard: C (dikoreksi 17:08, lihat Koreksi).** Total saja, akumulasi terus tanpa reset harian. Riwayat per hari tetap tercatat sebagai log.
- **Q9 — Bentuk & pemakaian: B.** Website online tanpa login. Link dibagikan ke semua yang main, data tersimpan online dan bisa dilihat semua.
- **Q10 — Deuce 20-20: C.** Harus selisih 2 tanpa cap. Main terus sampai ada yang unggul 2.

## Koreksi Dave 10 Des 2026 17:08 WITA (PRD v1.0 → v1.1)

- **Leaderboard bukan per orang, tapi per pasangan.** Ranking utama adalah pasangan mana yang memiliki poin kemenangan terbanyak. 1 set menang = 1 poin untuk pasangan itu.
- **Statistik per orang tetap ada sebagai info pendukung** (set menang individu + jumlah hari main), tapi bukan leaderboard dan bukan ranking utama.
- **Match 1 set sebagai pengecualian.** Normalnya 1 match itu 2 set baru rolling pemain. Bila ada yang hanya bisa main 1 set, match boleh selesai setelah 1 set (poin dihitung 1 set = 1 poin untuk pasangan pemenang), lalu rolling pemain.

## Keputusan hosting Dave 10 Des 2026 18:39 WITA (PRD v1.1 → v1.2, Q11: A) — DISELESAIKAN / DIGANTI 22:22

- **Q11 — Bahasa + database di Termux: A. PocketBase (Go + SQLite) + Cloudflare Tunnel.** Keputusan ini DIGANTI oleh keputusan 22:22 WITA — stack final **PHP + SQLite (PDO) + SSE, nginx + PHP-FPM**. PocketBase tidak lagi dipakai; catatan ini tinggal sebagai riwayat.
- **Akses:** subdomain eksisting via Cloudflare Tunnel — sudah diputus: `pbdrc.wisanggeni.my.id`.
- **Operasional:** sistem opsional — hanya dinyalakan saat dibutuhkan atau terjadwal, dimatikan saat tidak digunakan. Satu perintah start (nginx + PHP-FPM + Tunnel), satu perintah stop.
- **Alasan awal (18:39):** paling ringan di Android (binary Go, RAM puluhan MB, start < 1 detik), database SQLite file lokal (baca/tulis mikrodetik, backup copy file), realtime bawaan PocketBase (leaderboard ke-update tanpa refresh, < 1 detik di WiFi yang sama). Alasan ini kalah di komparasi 22:14–22:22: driver SQLite PHP lebih matang, RAM/baterai PHP lebih irit, operasi Kai lebih sederhana.

## Keputusan Dave 10 Des 2026 18:56 WITA (PRD v1.2 → v1.3)

- **Builder: Dave sendiri via Antigravity.** Coding dicoba Dave di Antigravity; Ruby QA atas hasilnya.
- **Domain: `wisanggeni.my.id`.** Hostname lengkap ditentukan kemudian (saat itu usulan `badminton.wisanggeni.my.id`).

## Keputusan Dave 10 Des 2026 19:01 WITA (PRD v1.3 → v1.4)

- **Subdomain: `pbdrc.wisanggeni.my.id`.**
- **Alur build:** Dave bangun via Antigravity + GitHub → Ruby cek via GitHub API → setelah lolos QA, sistem di-handle Kai.
- **Operator: Kai** — Kai yang punya akses ke Termux device dan Cloudflare.
- **Akses repo GitHub: Ruby + Kai. Repo: `pbdrc`.**

## Keputusan Dave 10 Des 2026 22:22 WITA (PRD v1.4 → v1.5)

- **Stack: PHP + SQLite (PDO) + SSE, nginx + PHP-FPM di Termux.**
- **PocketBase DIBATALKAN** sebagai stack setelah komparasi `KOMPARASI_Bahasa_Pemrograman.md` dan `KOMPARASI_PHP_vs_NodeJS.md`.
- Realtime ganti dari PocketBase subscription menjadi SSE. Tunnel dan `pbdrc.wisanggeni.my.id` tetap. Semua keputusan grill dan alur tidak berubah.

## Glosarium

- **Match:** satu pertemuan ganda 2v2 — normalnya 2 set, pengecualian 1 set bila ada yang hanya bisa main 1 set; habis itu tim diundi ulang.
- **Set:** satu set rally point 21, deuce selisih 2 tanpa cap.
- **Set menang / poin:** satu set yang dimenangkan sebuah tim = 1 poin untuk pasangan itu.
- **Pasangan ideal / leaderboard:** ranking pasangan dua pemain berdasarkan total poin (total set menang bareng) tertinggi.
- **Satu pemain, banyak pasangan:** satu pemain bisa muncul di beberapa pasangan dengan poin berbeda (mis. A-B 5 poin, A-C 2 poin); tiap pasangan dihitung terpisah.
- **Hadir:** pemain yang dipilih sebagai hadir pada hari itu; kehadiran dihitung per hari main, bukan per match.
- **Istirahat:** status pemain hadir yang memilih tidak ikut undian match berikutnya.
- **Leaderboard total:** ranking pasangan akumulasi semua hari, tanpa reset.

## Checklist / Runbook

1. PRD, Checklist, Workflow selesai dan dibaca Dave — DONE (10 Des 2026, direvisi v1.5 pukul 22:22).
2. Coding oleh Dave sendiri via Antigravity + GitHub (diputus Dave 18:56–19:01). Ruby QA via GitHub API atas hasil build, bukan eksekutor coding untuk task ini.
3. Build sesuai PRD v1.5 Final, urutan Workflow: Planning → Frontend → Backend → Integration → Deployment.
4. Setelah QA lolos, handoff operasional ke Kai (Termux + Cloudflare, `pbdrc.wisanggeni.my.id`).
5. Verifikasi tiap Acceptance Criteria di PRD sebelum klaim selesai.

## DoD (Definition of Done)

- [ ] Undian tim 2v2 bekerja dari daftar hadir hari itu, tidak ada pemain yang terundi dua kali dalam satu match.
- [ ] Skor rally 21 tercatat benar, deuce selisih 2 tanpa cap, seri 1-1 masing-masing +1 poin; match 1 set (pengecualian) tercatat benar.
- [ ] Input live per poin dan input hasil akhir keduanya bekerja.
- [ ] Leaderboard per pasangan (total poin, 1 set = 1 poin) tampil benar dan update realtime via SSE di HP lain tanpa refresh; statistik per orang + kehadiran tampil sebagai info pendukung.
- [ ] Data tersimpan di SQLite (PDO) di Termux, bisa dibuka dari HP lain lewat `pbdrc.wisanggeni.my.id` tanpa login saat aplikasi menyala.
- [ ] Kode ada di GitHub (akses Ruby + Kai); Ruby sudah QA via GitHub API; setelah lolos QA, operasional di-handle Kai.
- [ ] Pemain bisa tambah anggota, pilih hadir, dan pencet istirahat secara bebas.
- [ ] Tidak ada reset harian; total akumulasi terus.
- [ ] Start/stop bekerja: satu perintah menyalakan nginx + PHP-FPM + Tunnel, satu perintah mematikan ketiganya tanpa proses tertinggal.

## Syarat bukti

- Link `pbdrc.wisanggeni.my.id` live yang bisa dibuka Dave dari HP saat aplikasi menyala (dijalankan Kai).
- Demo alur lengkap: tambah anggota → pilih hadir → undi tim → input skor 2 set → undi ulang → leaderboard pasangan berubah (terlihat juga di HP kedua tanpa refresh).
- Screenshot atau rekaman leaderboard pasangan sebelum dan sesudah satu match, menunjukkan poin bertambah.
