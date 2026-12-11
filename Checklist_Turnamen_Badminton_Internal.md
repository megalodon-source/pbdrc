# Checklist — Turnamen Badminton Internal

- **Produk:** Website hiburan turnamen internal badminton
- **PRD:** `PRD_Turnamen_Badminton_Internal.md` v1.5 Final (10 Des 2026, stack PHP 22:22)
- **Status:** Implementasi & verifikasi otomatis lokal selesai (Fase 1–6 lokal lulus 70/70 assertions). Menunggu push GitHub, QA Ruby via GitHub API, dan deploy Termux + Tunnel oleh Kai (Fase 7–8).

## Fase 1 — Persiapan

- [x] Baca PRD v1.5 + KONTRAK.md sampai paham (leaderboard per pasangan, 1 set = 1 poin, match 1 set pengecualian, PHP + SQLite + SSE on-demand).
- [x] Subdomain sudah diputus: `pbdrc.wisanggeni.my.id`.
- [ ] Siapkan di Termux: `pkg install php php-fpm nginx` + `cloudflared` (android-arm64); uji semuanya jalan. *(Dijalankan Kai di device Android)*
- [x] Siapkan folder build dan struktur file (frontend statis + API PHP + `data/badminton.db` + script start/stop).

## Fase 2 — Planning

- [x] Tulis skema SQLite: `members`, `attendance_days`, `matches` (termasuk `set_count` 1/2, `set2_*` NULL bila 1 set).
- [x] Tulis daftar endpoint API PHP + endpoint SSE (`GET /api/events`) yang dipakai.
- [x] Tulis aturan validasi skor (rally 21 + deuce selisih 2 tanpa cap + tolak 21-20 + match 1 set sah) — sumber kebenaran di PHP.
- [x] Tulis script start (nginx + PHP-FPM + Tunnel) dan script stop.

## Fase 3 — Frontend

- [x] Halaman anggota: daftar + tambah anggota (nama unik).
- [x] Halaman hadir: pilih siapa yang hadir hari itu.
- [x] Halaman undi tim: tombol undi, tampil Tim A vs Tim B.
- [x] Halaman skor live: tombol +1 / -1 per tim, status set berjalan.
- [x] Halaman input hasil akhir: isi skor set 1 dan set 2, pilihan "hanya 1 set" untuk match pengecualian, validasi di layar.
- [x] Halaman leaderboard: ranking pasangan (poin, 1 set = 1 poin) sebagai ranking utama, update realtime tanpa refresh; statistik per orang + kehadiran sebagai info pendukung.
- [x] Halaman riwayat: log match per hari (termasuk jumlah set 1/2).
- [x] Tombol istirahat / siap main di halaman hadir dan undian.
- [x] Mobile-first: tombol minimal 44px, bisa dipakai satu tangan.

## Fase 4 — Backend (PHP + SQLite)

- [x] Tabel SQLite via PDO: simpan anggota, hadir, match.
- [x] API PHP: tambah anggota, simpan hadir, undi tim, simpan match, leaderboard pasangan, riwayat.
- [x] Undi tim: acak dari pemain hadir yang siap main, tanpa pemain ganda (logika di frontend + validasi saat simpan).
- [x] Validasi skor (rally 21 + deuce) di PHP — backend sumber kebenaran.
- [x] Hitung derived: poin per pasangan (1 set = 1 poin), set menang per orang, hari main per orang.
- [x] Endpoint SSE (`GET /api/events`): leaderboard + riwayat ke-update di semua HP tanpa refresh.

## Fase 5 — Integrasi

- [x] Frontend memanggil API PHP + SSE (bukan data dummy).
- [x] Alur penuh: tambah anggota → hadir → undi → skor → simpan → leaderboard pasangan berubah di HP kedua tanpa refresh.
- [ ] Buka dari HP kedua lewat subdomain yang sama: data sama tanpa login (saat aplikasi menyala). *(Uji lokal 2 klien lulus; uji subdomain live pasca-deploy Kai)*

## Fase 6 — Testing

- [x] Uji undian: 4, 5, 6, 7, 8 pemain siap; < 4 pemain ditolak dengan pesan jelas.
- [x] Uji skor: 21-15 sah; 20-20 lanjut sampai selisih 2; 21-20 ditolak; 1-1 seri masing-masing +1.
- [x] Uji match 1 set: 21-15 saja tersimpan sah, pasangan pemenang +1 poin, bisa undi baru.
- [x] Uji istirahat: yang istirahat tidak masuk undian; kembali siap bisa masuk undian berikut.
- [x] Uji leaderboard pasangan: total poin sama dengan riwayat; tanpa reset lintas hari; tidak ada leaderboard per orang sebagai ranking utama.
- [x] Uji realtime (SSE): simpan skor dari HP pertama, leaderboard di HP kedua berubah < 2 detik tanpa refresh.
- [ ] Uji start/stop: start < 30 detik sampai bisa diakses; stop mematikan nginx + PHP-FPM + Tunnel tanpa proses tertinggal; data tetap ada setelah start lagi. *(Syntax bash lulus; uji runtime di Termux oleh Kai)*
- [ ] Uji HP: semua tombol bisa ditekan, tidak ada teks terpotong. *(CSS >= 44px terpasang; uji langsung di HP saat demo)*

## Fase 7 — Deploy (Termux + Tunnel, oleh Kai pasca-QA)

- [ ] Ruby QA via GitHub API: kode di GitHub lolos semua Acceptance Criteria PRD seksi 11.
- [ ] Kai jalankan nginx + PHP-FPM + Tunnel di Termux lewat script start; uji akses via `pbdrc.wisanggeni.my.id` dari HP Dave.
- [ ] Uji URL live dari HP Dave: buka link, tambah anggota, undi, simpan 1 match.
- [ ] Backup file SQLite (`data/badminton.db`) dan catat lokasinya.
- [ ] Serahkan ke Dave: subdomain, cara start/stop, dan cara backup.

## Fase 8 — Showcase

- [ ] Demo satu hari main sungguhan: minimal 1 match 2 set tercatat dari undi sampai leaderboard pasangan.
- [ ] Tunjukkan leaderboard pasangan sebelum dan sesudah match (poin bertambah, terlihat di HP kedua tanpa refresh).
- [ ] Catat masukan Dave untuk fase lanjutan (REQ-018, REQ-019, jadwal otomatis).
