# Progres

**Status terakhir (01-01-2027):** Fase 0 sampai 8 selesai. Rilis 1.0.0 sudah diberi tag. Versi 1.0.1 (dukungan uji coba di MariaDB, K-174) belum diberi tag. Belum dipasang di server mana pun.

**Audit (01-01-2027):** tiga masalah tingkat tinggi ditemukan dan diperbaiki. Satu masalah sedang (A-04) dan dua rendah (A-05, A-06) diperbaiki sesudahnya. Rinciannya di [AUDIT.md](AUDIT.md).

Rujukan: [PRD.md](PRD.md), [ARCHITECTURE.md](ARCHITECTURE.md), [DECISIONS.md](DECISIONS.md).

Sebuah fitur dicentang bila kodenya, Policy, dan test jalur berhasil, gagal, serta tanpa izin sudah lulus. Sebuah fase selesai bila semua perintah kualitas di CLAUDE.md lulus.

## Langkah A - Rencana

- [x] Pemeriksaan alat dan kompatibilitas paket
- [x] ARCHITECTURE, PROGRESS, DECISIONS
- [x] Persetujuan rencana

## Fase 0 - Fondasi

- [x] 0.1 Lingkungan: `php.ini`, Composer terbaru, MySQL 8.4 terpisah dari XAMPP (K-01)
- [x] 0.2 Instalasi Laravel 13, Filament 5, Pest, Larastan, Pint, `.env.example`, `docs/LICENSES.md`
- [x] 0.3 Kerangka `app/Domain`, kelas uang, dan uji arsitektur (tanpa float, tanpa nama klien)
- [x] 0.4 Dua panel dengan guard dan tabel akun terpisah (M06, M16)
- [x] 0.5 Autentikasi: login, reset kata sandi, batas percobaan, log login (PRD 6, M16)
- [x] 0.6 2FA TOTP, kode pemulihan, dan kewajiban per peran (PRD 6)
- [x] 0.7 Divisi, pengguna, 11 peran internal, izin, dan Policy (PRD 2, M16)
- [x] 0.8 Audit yang hanya dapat ditambah dan layar audit trail (PRD 4.8, M16)
- [x] 0.9 Pengaturan bertipe dan layarnya (PRD 9.1)
- [x] 0.10 Identitas dan tema: nama, logo, favicon, warna (PRD 9.1)
- [x] 0.11 Sakelar modul di menu, route, Action, API, dan jadwal (PRD 9.1)
- [x] 0.12 Field tambahan untuk PR, vendor, PO, dan kontrak (PRD 9.1)
- [x] 0.13 Penomoran dokumen beserta uji akses bersamaan (PRD 4.5)
- [x] 0.14 File privat: unggah, periksa MIME, unduh berotorisasi (PRD 4.8)
- [x] 0.15 Notifikasi database dan email lewat antrean, template dengan placeholder (PRD 9.1)
- [x] 0.16 CI: test, phpstan, pint, build, audit. Berkas workflow siap. Hasilnya di GitHub belum diperiksa

## Fase 1 - Master data, vendor, portal dasar

- [x] 1.1 Master kategori, satuan, barang/jasa (M16)
- [x] 1.2 Master pajak dengan masa berlaku, syarat bayar, hari libur (M16, PRD 4.4)
- [x] 1.3 Jenis dokumen vendor wajib (M16)
- [x] 1.4 Data vendor, kontak, bidang usaha, field tambahan (M05)
- [x] 1.5 Registrasi vendor dan verifikasi email (M06)
- [x] 1.6 Profil, legalitas, dan beberapa akun per vendor (M06)
- [x] 1.7 Verifikasi per dokumen, revisi, aktivasi, AVL (M05)
- [x] 1.8 Rekening bank dengan verifikasi ulang Finance (M05)
- [x] 1.9 Nonaktif dan usulan blacklist. Persetujuannya disambungkan di 2.6 (M05, K-16)
- [x] 1.10 Pemeriksa kelayakan vendor untuk undangan dan PO, dipakai oleh 3.1 dan 3.8 (M05)
- [x] 1.11 Pengingat dokumen 60, 30, dan 7 hari (M05)
- [x] 1.12 Uji isolasi vendor A dan B lewat ID dan URL file (M06)
- [x] 1.13 Data demo: 5 divisi, 13 akun internal, 60 barang/jasa, 15 vendor lewat Action (PRD 7)

## Fase 2 - Planning, anggaran, approval, PR

- [x] 2.1 Ledger anggaran, rekonsiliasi, dan uji akses bersamaan (PRD 4.3)
- [x] 2.2 Alokasi anggaran lewat menu Finance (PRD 4.3, 9.1)
- [x] 2.3 Rencana tahunan, jadwal bulanan, revisi (M02)
- [x] 2.4 Impor Excel rencana dengan laporan baris gagal (M02)
- [x] 2.5 Mesin approval, matriks, salinan aturan (M04, PRD 4.2)
- [x] 2.6 Sambungkan persetujuan blacklist vendor (M05)
- [x] 2.7 Delegasi, kotak masuk, pengingat, riwayat (M04)
- [x] 2.8 PR: item, lampiran, di luar rencana, salin PR, linimasa (M03)
- [x] 2.9 Pengajuan, revisi, pembatalan PR, dan reserved (M03, PRD 4.3)
- [x] 2.10 Penentuan dan penggantian metode pengadaan (PRD 3)
- [x] 2.11 Rencana vs realisasi (M02)
- [x] 2.12 Uji pembuat tidak dapat menyetujui lewat UI, URL, dan delegasi (M04)
- [x] 2.13 Data demo: rencana, anggaran, PR dalam semua status yang tersedia, antrean untuk setiap penyetuju (PRD 7)

Bagian M04 yang mengikuti fase lain: larangan menyetujui dokumen sendiri lewat API (8.1, 8.3).

## Fase 3 - RFQ, evaluasi, PO

- [x] 3.1 Paket RFQ dari satu atau beberapa PR, undangan vendor (M07)
- [x] 3.2 Penawaran tersegel berversi dari portal (M06, M07, PRD 4.6)
- [x] 3.3 Perpanjangan, tanya jawab, penutupan, pembukaan (M07, PRD 4.6)
- [x] 3.4 Evaluasi administrasi, teknis, harga, dan pernyataan bebas konflik (M09)
- [x] 3.5 Perhitungan nilai akhir, seri, dan contoh uji manual (M09)
- [x] 3.6 Tabel perbandingan, klarifikasi, negosiasi (M07)
- [x] 3.7 Persetujuan pemenang per paket atau per item, RFQ ulang (M07, M09)
- [x] 3.8 PO dari pemenang dan pembelian langsung, pajak, diskon (M10, PRD 4.4)
- [x] 3.9 Approval PO dan committed (M10, PRD 4.3)
- [x] 3.10 Kirim, konfirmasi vendor, revisi berversi, pembatalan (M06, M10)
- [x] 3.11 PDF berkop dengan QR verifikasi (M10)
- [x] 3.12 Nilai PO di laporan rencana dan realisasi (M02)
- [x] 3.13 Data demo: RFQ dan PO dalam semua status yang tersedia (PRD 7)

Bagian M06, M07, M09, dan M10 yang mengikuti fase lain:

- Status PO diterima dan ditutup, serta kontrak, invoice, dan status bayar di portal vendor, selesai di Fase 5.
- Evaluasi untuk tender dibuat di Fase 4. Segel lewat API dan ekspor diuji saat keduanya dibuat (6.5, 8.1).
- PO di atas nilai kontrak payung ditolak saat disimpan, diajukan, dan disetujui (5.2).

## Fase 4 - E-Tendering

- [x] 4.1 Tender terbuka/terbatas, jadwal, dokumen, pendaftaran (M08)
- [x] 4.2 Aanwijzing, berita acara, addendum (M08)
- [x] 4.3 Panitia dan pembukaan oleh dua orang dengan berita acara (M08, PRD 4.6)
- [x] 4.4 Evaluasi dua sampul (M08, M09)
- [x] 4.5 Klarifikasi, negosiasi, penetapan, pengumuman (M08)
- [x] 4.6 Masa sanggah hari kerja, tender gagal dan ulang (M08)
- [x] 4.7 Jaminan penawaran dan pelaksanaan (M08)
- [x] 4.8 Uji kebocoran segel di UI, API, ekspor, log, notifikasi (PRD 4.6)
- [x] 4.9 Data demo: tender di setiap tahap (PRD 7)

Bagian M08 dan PRD 4.6 yang mengikuti fase lain:

- Segel sudah diuji di layar, unduhan, isi database, audit, linimasa, dan notifikasi. API dan ekspor belum ada, sehingga ujinya dibuat bersama fiturnya (8.1 dan 6.5).
- Jaminan pelaksanaan dicatat pada pemenang tender atau langsung pada kontrak (5.1).

## Fase 5 - Kontrak, penerimaan, invoice

- [x] 5.1 Kontrak, termin 100%, kewajiban, approval (M11)
- [x] 5.2 Addendum, perpanjangan, penghentian, batas nilai PO (M11)
- [x] 5.3 Pengingat kontrak 90, 30, dan 7 hari (M11)
- [x] 5.4 Penerimaan parsial, pemeriksaan kualitas, foto, surat jalan (M12)
- [x] 5.5 Retur, BAST PDF, progres jasa per termin (M12)
- [x] 5.6 Pengajuan invoice vendor dan faktur pajak (M06, M13)
- [x] 5.7 Three-way matching dan toleransi (M13, PRD 4.7)
- [x] 5.8 Approval invoice, termasuk mismatch, dan realized (M13, PRD 4.3)
- [x] 5.9 PPh, jatuh tempo, pembayaran, bukti, umur utang (M13)
- [x] 5.10 Uji pemisahan wewenang butir 2 dan 3 (PRD 2)
- [x] 5.11 Penutupan PO, invoice dan status bayar di portal, nilai invoice di laporan rencana (M02, M06, M10)
- [x] 5.12 Data demo: kontrak hampir berakhir, penerimaan, invoice tidak cocok, dan pembayaran (PRD 7)
- [x] 5.13 Uji alur PR sampai pembayaran dengan tiap modul opsional dimatikan (PRD 9.4 butir 2)

Bagian yang mengikuti fase lain:

- Ekspor umur utang dan laporan lain dibuat di 6.5. Penilaian vendor dari ketepatan kirim dan mutu dibuat di 6.1.
- Nota kredit tidak termasuk versi 1 (K-20). Pembatalan pembayaran belum ada (K-132).

## Fase 6 - Kinerja, dashboard, laporan, demo

- [x] 6.0 Riwayat transaksi di halaman detail vendor (M05)
- [x] 6.1 Kriteria, usulan nilai otomatis, grade, tren (M14)
- [x] 6.2 Query metrik bersama untuk dashboard dan laporan (M01, M15)
- [x] 6.3 Dashboard per peran dengan filter dan tautan sumber (M01)
- [x] 6.4 Laporan, umur proses, penghematan (M15)
- [x] 6.5 Ekspor Excel dan PDF, ekspor besar lewat antrean (M15)
- [x] 6.6 Data demo 12 bulan lewat Action (PRD 7)
- [x] 6.7 Mode demo dan reset terjadwal (PRD 7)

Catatan fase:

- Segel penawaran lewat ekspor sudah diuji. Uji lewat API dibuat bersama API (8.1).
- Kurung placeholder pada template penerimaan dan invoice dari Fase 5 salah, sehingga email dan notifikasinya menampilkan `{nomor}`. Sudah diperbaiki, dan semua template bawaan kini diuji.
- Worker antrean memerlukan `memory_limit` minimal 512 MB untuk ekspor PDF terbesar. Diatur saat menyusun Docker di Fase 8.

## Fase 7 - Instalasi klien

- [x] 7.1 Wizard instalasi sekali pakai (PRD 9.2)
- [x] 7.2 Impor divisi, pengguna, vendor, barang/jasa, anggaran (PRD 9.2)
- [x] 7.3 Ekspor dan impor profil konfigurasi (PRD 9.2)
- [x] 7.4 Mekanisme Extensions, versi semantik, CHANGELOG (PRD 9.3)
- [x] 7.5 Uji dua instalasi berbeda (PRD 9.4 butir 1)
- [x] 7.6 Ulangi uji 5.13 setelah Kinerja Vendor jadi, termasuk penilaian vendornya (PRD 9.4 butir 2). Bagian REST API dipindah ke 8.1 karena API-nya baru dibuat di sana
- [x] 7.7 Uji instalasi bersih tanpa data demo (PRD 9.4 butir 3)

Catatan fase:

- Wizard, impor, dan profil juga dicoba di browser pada dua instalasi terpisah dari kode yang sama, dan `app:update` dicoba pada database demo Fase 6 tanpa perubahan data.
- Modul REST API belum dapat diuji karena API-nya dibuat di 8.1. PRD 9.4 butir 2 baru terpenuhi untuk empat modul lainnya.
- Avatar inisial kini dibuat di server, sehingga nama pengguna tidak lagi dikirim ke ui-avatars.com.
- Langkah pembaruan di README belum dicoba di Linux atau Docker. Dicek bersama 8.5.

## Fase 8 - API, pengerasan, serah terima

- [x] 8.1 REST API v1: token, cakupan, pembatasan laju (M16), dan uji 5.13 dengan modul REST API dimatikan (PRD 9.4 butir 2)
- [x] 8.2 Dokumentasi OpenAPI (M16)
- [x] 8.3 Uji keamanan OWASP dan uji akses API (PRD 6)
- [x] 8.4 Uji kinerja 10.000 PO dan pemeriksaan N+1 (PRD 6)
- [x] 8.5 Docker Compose (CLAUDE.md). Dibangun dan dijalankan dari kondisi bersih di Docker lokal
- [x] 8.6 Backup di luar server, layar status, uji restore (PRD 6, M16)
- [x] 8.7 Panduan pengguna, vendor, administrator, keamanan (PRD 5)
- [x] 8.8 Serah terima: DEPLOYMENT, BACKUP-RESTORE, USER-GUIDE, DEMO-SCRIPT, SECURITY, LICENSES, dan NEW-CLIENT

Catatan fase:

- **Docker (01-01-2027):** image dibangun dari kondisi bersih di Ubuntu 24.04 lokal (WSL2) dalam sekitar 7 menit. Wizard, alur PR sampai pembayaran, email, mode demo, backup, restore, pembaruan, dan rollback dijalankan di sana. Hasil CI di GitHub belum diperiksa, dan belum ada pemasangan di server sebenarnya.
- **Uji pemasangan (01-01-2027):** DEPLOYMENT.md diikuti dari lab yang dikosongkan. Dua langkah salah dan sudah dibetulkan: pemeriksaan jumlah akun dan alamat proxy di server yang sama. Seluruh DEMO-SCRIPT.md dijalankan lewat browser di instalasi demo baru.
- **Perintah kualitas (01-01-2027):** semuanya lulus, termasuk 1.043 test sesudah perbaikan A-04 sampai A-06.
- **Kinerja (31-12-2026):** 10.011 PO, 14.271 PR, 8.307 invoice, 1.005 vendor, dan sekitar 980 ribu catatan audit. Semua halaman daftar di bawah 0,5 detik, dashboard paling lama 1,6 detik bila semua widget dijumlah, dan laporan umur proses 1 detik. Diukur satu pengguna di laptop pengembang, belum dengan 50 pengguna bersamaan.
- **Backup dan restore:** pengiriman lewat rclone dan folder jaringan, restore ke instalasi kosong, pembaruan, dan rollback sudah dicoba di Docker lokal. Rinciannya di [BACKUP-RESTORE.md](BACKUP-RESTORE.md). Tujuan rclone adalah server S3 lokal, bukan layanan cloud.
- **Browser:** layar baru dicek di Chrome, lebar 1280 dan 360 px. Firefox, Safari, dan Edge belum.
- Uji penetrasi pihak ketiga belum dilakukan.
