# Workflow — Turnamen Badminton Internal

- **Produk:** Website hiburan turnamen internal badminton
- **PRD:** `PRD_Turnamen_Badminton_Internal.md` v1.5 Final (10 Des 2026, stack PHP)
- **Urutan:** Planning → Frontend → Backend → Integration → Deployment

## Fase 1 — Planning

- **Input:** PRD v1.5 + KONTRAK.md (keputusan grill Q1–Q10 + koreksi leaderboard + Q11 + stack PHP).
- **Kegiatan:** subdomain sudah diputus (`pbdrc.wisanggeni.my.id`); tulis skema SQLite; tulis aturan validasi skor; tulis script start/stop (nginx + PHP-FPM + Tunnel).
- **Output:** skema SQLite + aturan validasi + script start/stop tertulis.
- **Exit:** skema dan script disetujui terhadap PRD seksi 7–8; tidak ada asumsi yang belum tertulis.

## Fase 2 — Frontend

- **Input:** hasil Planning.
- **Kegiatan:** bangun halaman anggota, hadir, undi tim, skor live, input hasil akhir (termasuk pilihan "hanya 1 set"), leaderboard pasangan realtime (+ statistik per orang + kehadiran), riwayat, dan tombol istirahat. Mobile-first.
- **Output:** UI lengkap yang bisa diklik (boleh pakai data dummy dulu).
- **Exit:** semua halaman tampil benar di HP; alur klik dari hadir sampai leaderboard bisa dijalani.

## Fase 3 — Backend (PHP + SQLite)

- **Input:** hasil Planning.
- **Kegiatan:** buat tabel SQLite via PDO; tulis API PHP; validasi skor di PHP; hitung derived (poin per pasangan, set menang per orang, hari main); pasang endpoint SSE (`GET /api/events`).
- **Output:** PHP + SQLite jalan di Termux dan menjawab benar untuk tiap operasi.
- **Exit:** tiap operasi diuji dengan contoh nyata (undian 4–8 pemain, skor valid dan tidak valid, match 1 set).

## Fase 4 — Integration

- **Input:** Frontend + Backend selesai.
- **Kegiatan:** sambungkan frontend ke API PHP + SSE; ganti semua data dummy dengan data live; uji alur penuh dari HP; uji Tunnel via subdomain.
- **Output:** aplikasi utuh: tambah anggota → hadir → undi → skor → simpan → leaderboard pasangan berubah di HP kedua tanpa refresh.
- **Exit:** alur penuh berjalan dari HP pertama dan terlihat sama dari HP kedua lewat subdomain yang sama saat aplikasi menyala.

## Fase 5 — Deployment (Termux + Tunnel, on-demand, oleh Kai pasca-QA)

- **Input:** aplikasi terintegrasi dan lolos testing (Checklist Fase 6) + Ruby QA via GitHub API lolos.
- **Kegiatan:** Kai jalankan nginx + PHP-FPM + Tunnel di Termux lewat script start; uji `pbdrc.wisanggeni.my.id` dari HP; uji script stop (tidak ada proses tertinggal); backup file SQLite (`data/badminton.db`); serahkan subdomain + cara start/stop + cara backup ke Dave.
- **Output:** subdomain live saat menyala + demo satu hari main sungguhan.
- **Exit:** Dave bisa membuka `pbdrc.wisanggeni.my.id`, mengundi tim, dan mencatat 1 match 2 set sampai leaderboard pasangan berubah di HP lain tanpa refresh. Perubahan sesudah ini kembali ke PRD dulu (naikkan versi), bukan langsung ke kode.
