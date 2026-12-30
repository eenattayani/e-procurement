# Keputusan, asumsi, dan pertentangan

Status:

- **DISETUJUI**: diputuskan pemilik produk.
- **DEFAULT**: dipakai kecuali ada keberatan.
- **PERLU KONFIRMASI**: sudah berjalan, tetapi menyimpang dari aturan tertulis.

Butir **[ASUMSI]** di PRD tetap memakai nilai tertulis di sana dan dikonfirmasi per klien (PRD 8).

## A. Keputusan pemilik produk

### K-01 MySQL 8.4 belum tersedia di komputer ini

- **Temuan:** port 3306 dipakai MariaDB 10.4.28 milik XAMPP. Laragon memuat MySQL 8.0.30. Tidak ada MySQL 8.4 maupun Docker.
- **Usulan:** unduh MySQL 8.4 portabel ke `D:\mysql-8.4` di port 3307, tanpa mengubah XAMPP atau Laragon.
- **Alternatif:** MySQL 8.0.30 Laragon (berbeda dari aturan proyek), atau Docker Desktop (perlu instalasi dan memori lebih besar).
- **Status:** DISETUJUI sesuai usulan (30-12-2026)

### K-02 Versi minimal PHP

- **Pertentangan:** CLAUDE.md mengizinkan PHP 8.3, tetapi Pest 5 dan activitylog 5 membutuhkan PHP 8.4. Di PHP 8.3, activitylog turun ke versi 4 yang skemanya berbeda.
- **Usulan:** wajibkan PHP 8.4 di semua instalasi.
- **Akibat:** server klien yang hanya memiliki PHP 8.3 harus memakai Docker atau meningkatkan PHP.
- **Status:** DISETUJUI sesuai usulan (30-12-2026)

### K-04 Kontrak tanpa PO

- **Pertentangan:** PRD 3 menulis "PO dan/atau Kontrak" dan PRD 4.7 mengizinkan invoice termin dari kontrak. Namun PRD 4.3 hanya membebankan committed lewat PO, dan pemisahan wewenang PRD 2 juga merujuk ke PO.
- **Usulan:** setiap pengeluaran memiliki PO. Kontrak menjadi payung bagi satu atau beberapa PO, dan invoice termin merujuk PO serta terminnya. Untuk kontrak jasa, PO dapat dibuat otomatis sebagai draft dari kontrak.
- **Alternatif:** kontrak dapat ditagih langsung. Ini membutuhkan jalur kedua untuk anggaran, matching, wewenang, dan laporan.
- **Status:** DISETUJUI sesuai usulan (30-12-2026)

### K-05 Dasar nilai anggaran: termasuk atau sebelum pajak

- **Celah:** PRD 4.3 menyebut "nilai PO" tanpa menjelaskan pajak. PRD M15 menghitung penghematan dari nilai PO sebelum pajak.
- **Usulan:** anggaran, batas metode, dan matriks approval memakai nilai **termasuk** pajak penambah. PR menyimpan estimasi sebelum pajak dan estimasi pajaknya, sehingga penghematan tetap membandingkan nilai sebelum pajak dengan sebelum pajak.
- **Alternatif:** sebelum pajak, cocok bila PPN klien selalu dapat dikreditkan.
- **Akibat:** mengubahnya setelah ada transaksi membutuhkan penghitungan ulang ledger.
- **Status:** DISETUJUI sesuai usulan (30-12-2026)

### K-06 Satu akun per peran bertentangan dengan pemisahan wewenang

- **Pertentangan:** PRD 7 meminta satu akun per peran. Namun pembukaan tender membutuhkan dua panitia, dan kontrak yang dibuat Legal tidak boleh disetujui oleh Legal yang sama.
- **Usulan:** data demo berisi **minimal** satu akun per peran, dengan dua akun untuk Legal dan Tender Committee. Kontrak boleh juga disusun Procurement Officer, sehingga klien dengan satu staf Legal tetap dapat berjalan.
- **Status:** DISETUJUI sesuai usulan (30-12-2026)

## B. Pertentangan dan celah yang diselesaikan dengan default

| Kode | Temuan | Default | Status |
|---|---|---|---|
| K-03 | CLAUDE.md memberi pilihan maatwebsite/excel atau exporter Filament | Exporter Filament dan openspout, karena sudah terbawa dan hemat memori. Impor `.xlsx` ditulis dengan openspout | DEFAULT |
| K-07 | RFQ dan tender adalah dokumen berbeda, tetapi berbagi penawaran, segel, dan evaluasi | Satu tabel `sourcing_packages` dengan kolom `type`. Status dan aturan tetap terpisah per jenis | DEFAULT |
| K-08 | PRD 4.2 memiliki aksi tolak dan revisi, tetapi status PO dan kontrak tidak memuat `rejected` atau `revision` | Kembali ke `draft`. Hasil dan alasannya tersimpan di riwayat approval. Untuk pemenang, kembali ke `evaluation`. Untuk invoice, revisi kembali ke `draft` | DEFAULT |
| K-09 | Tidak diatur apakah satu orang boleh menyetujui dua tingkat | Tidak boleh, dapat diatur untuk perusahaan kecil | DEFAULT |
| K-10 | Kepala divisi yang membuat PR sendiri tidak memiliki penyetuju tingkat pertama | Pengajuan ditolak dengan pesan jelas sesuai PRD 4.2. Solusinya aturan khusus divisi. Delegasi tidak berlaku | DEFAULT |
| K-11 | Kriteria M07 mensyaratkan pemenang dari Bid Evaluation, tetapi pembelian langsung tidak melalui evaluasi | Syarat itu berlaku untuk RFQ dan tender. Pembelian langsung membutuhkan minimal satu penawaran tercatat dan approval PO | DEFAULT |
| K-12 | Status tender hanya memiliki satu `opened`, padahal dua sampul dibuka dua kali | `opened` berarti sampul pertama. Pembukaan harga dicatat per sampul selama `evaluation` dan juga membutuhkan dua panitia | DEFAULT |
| K-13 | M08 meminta pengumuman, tetapi PRD 4.6 melarang vendor melihat identitas pesaing | Pengumuman hanya memuat nama pemenang. Nilai pemenang dan peserta lain tidak ditampilkan. Peserta melihat hasilnya sendiri | DEFAULT |
| K-14 | "Yang terlihat hanya jumlah penawaran masuk" | Nama vendor yang sudah mengirim juga disembunyikan sampai pembukaan | DEFAULT |
| K-15 | Masa sanggah memakai hari kerja, tetapi master hari libur tidak ada | Tambah master hari libur. Sabtu dan Minggu selalu libur | DEFAULT |
| K-16 | Blacklist membutuhkan persetujuan (Fase 1), sedangkan mesin approval baru ada di Fase 2 | Usulan dibuat di Fase 1. Sejak Fase 2 usulan berlaku setelah disetujui Procurement Manager | DEFAULT |
| K-17 | PO dapat menggabungkan PR dari beberapa divisi, padahal matriks approval per divisi | Anggaran dibebankan per baris PR. PO lintas divisi memakai aturan umum | DEFAULT |
| K-18 | Saat nomor diberikan tidak ditentukan | Saat dokumen pertama kali disimpan. Nomor draft yang dibatalkan tidak dipakai ulang | DEFAULT |
| K-19 | Audit tidak boleh diubah "dari aplikasi" | Dijaga di model dan trigger MySQL. Server dengan binary log membutuhkan `log_bin_trust_function_creators=1` saat migrasi | DEFAULT |
| K-20 | Retur setelah invoice disetujui tidak diatur | Retur dicatat dan mengurangi jumlah yang dapat ditagih berikutnya. Nota kredit tidak termasuk versi 1 | DEFAULT |
| K-21 | PO lintas tahun anggaran tidak diatur | Tetap membebani anggaran tahun asal | DEFAULT |
| K-22 | PRD 9.1 mematikan Kontrak, tetapi termin berada di kontrak | Tanpa modul Kontrak, jasa bertahap memakai penerimaan parsial pada PO | DEFAULT |
| K-23 | Pembulatan pajak per dokumen dapat berselisih pada tagihan parsial | Invoice terakhir atas PO menyerap selisih pembulatan | DEFAULT |
| K-24 | Dasar harga evaluasi tidak dijelaskan | Harga setelah diskon, sebelum pajak. Untuk pemenang per item, nilai harga dihitung per item | DEFAULT |
| K-25 | Harga hasil negosiasi dapat mengubah peringkat | Putaran negosiasi tersegel. Nilai harga dihitung ulang dari penawaran terakhir yang sah | DEFAULT |
| K-26 | Vendor menjadi tidak layak setelah mengirim penawaran | Kelayakan diperiksa lagi saat penetapan pemenang dan persetujuan PO | DEFAULT |
| K-27 | Masa blacklist habis | Vendor kembali ke `inactive`, dan pengaktifan membutuhkan pemeriksaan | DEFAULT |
| K-28 | PRD M16 meminta status backup, sedangkan backup berjalan di server | Skrip backup menulis hasilnya, dan aplikasi hanya menampilkan | DEFAULT |
| K-29 | Wizard baru ada di Fase 7, tetapi admin dibutuhkan sejak Fase 0 | Perintah artisan interaktif, tanpa kata sandi bawaan | DEFAULT |
| K-30 | `lightningcss` (MPL-2.0) adalah dependensi wajib Vite dan Tailwind, tetapi MPL tidak ada di daftar lisensi CLAUDE.md | Dipakai tanpa modifikasi dan hanya saat build. Tidak ikut dalam aplikasi yang berjalan | PERLU KONFIRMASI |
| K-31 | Batas login bawaan Filament 5 kali per menit per IP akan mengunci kantor yang berbagi IP | Dibatasi per akun dan IP (default 5 kali, 15 menit), per akun dari semua IP (5 kali lipatnya), dan 60 kali per menit per IP | DEFAULT |
| K-32 | Peran "berwenang" yang wajib 2FA tidak disebutkan | Super Administrator, Division Head, Procurement Manager, Finance, Legal, Management. Vendor tidak wajib. Dapat diatur | DEFAULT |
| K-33 | Perubahan periode reset dapat menghasilkan nomor yang pernah terbit | Semua nomor terbit dicatat di `issued_document_numbers` dan dilewati | DEFAULT |
| K-34 | Kebijakan kata sandi tidak disebutkan | Minimal 12 karakter dengan huruf besar, huruf kecil, dan angka | DEFAULT |
| K-35 | Logo tampil di halaman masuk, sedangkan berkas bisnis harus privat | Logo dan favicon menjadi satu-satunya berkas publik, lewat route khusus. Hanya PNG dan JPG | DEFAULT |
| K-36 | Penyedia Git belum ditentukan | CI memakai GitHub Actions | DEFAULT |
| K-37 | Pengaturan aturan bisnis (batas metode, toleransi, bobot, pengingat) | Didaftarkan bersama modul pemakainya, agar tidak ada pengaturan yang belum berfungsi | DEFAULT |
| K-38 | Template PDF | Mesin template sudah ada. Template PDF ditambahkan bersama dokumennya mulai Fase 3 | DEFAULT |
| K-39 | Vendor dapat dibuat petugas, tetapi pemeriksanya tidak diatur | Pengunggah tidak boleh memverifikasi berkas atau rekening yang diunggahnya, dan pengaju tidak boleh mengaktifkan vendor yang diajukannya | DEFAULT |
| K-40 | Faktor DPP 11/12 tidak dapat ditulis tepat sebagai desimal | Disimpan sebagai pembilang dan penyebut, bukan satu angka `base_factor`. Pembulatan hanya sekali di akhir | DEFAULT |
| K-41 | Syarat aktivasi vendor tidak disebutkan | Semua dokumen wajib terverifikasi dan berlaku, serta satu rekening terverifikasi Finance | DEFAULT |
| K-42 | Vendor aktif dapat mengubah identitas hukum yang sudah diperiksa | Nama, NPWP, NIB, dan bidang usaha hanya dapat diubah petugas setelah vendor pernah disetujui. Semua data terkunci selama verifikasi | DEFAULT |
| K-43 | PRD hanya menyebut dokumen wajib yang kedaluwarsa | Dokumen wajib yang tidak ada juga membuat vendor tidak layak. Akibatnya, menambah jenis dokumen wajib membuat vendor lama tidak layak sampai melengkapinya | DEFAULT |
| K-44 | Siapa yang boleh melihat nomor rekening lengkap | Finance, Auditor, dan vendor itu sendiri. Pengguna lain melihat empat angka terakhir | DEFAULT |
| K-45 | Penerima pengingat dokumen | Akun pemilik dari vendor aktif. Ambang yang terlewat karena server mati dikirim pada kesempatan berikutnya, sekali saja | DEFAULT |
| K-46 | Jenis dokumen wajib awal | NPWP, NIB, dan akta. Diisi hanya bila tabelnya masih kosong, sehingga perubahan klien tidak tertimpa | DEFAULT |
| K-47 | Email akun portal | Tidak dapat diubah setelah dibuat. Tautan reset kata sandi membuktikan kepemilikan email akun yang dibuatkan orang lain | DEFAULT |
| K-48 | Siapa yang boleh melihat dan mengubah master data | Semua peran internal melihat. Hanya Super Administrator yang mengubah. Dapat diatur lewat izin `master.manage` | DEFAULT |
| K-49 | Tidak semua klien menerima pendaftaran terbuka | Pendaftaran mandiri dapat ditutup dari pengaturan | DEFAULT |
| K-50 | 2FA wajib menghambat peragaan | Data demo mematikan kewajiban 2FA. Instalasi biasa tetap mewajibkannya | DEFAULT |
| K-51 | Tahun anggaran sebuah PR tidak disebutkan | Tahun dari tanggal dibutuhkan. PR yang diajukan akhir tahun untuk tahun depan memakai anggaran tahun depan | DEFAULT |
| K-52 | Satuan batas waktu persetujuan (PRD: 2 hari) tidak jelas | Hari kalender, dapat diatur per tingkat. Pengingat dikirim setiap hari setelah lewat batas | DEFAULT |
| K-53 | Siapa yang boleh membuat delegasi | Hanya pemilik wewenang. Administrator tidak dapat mendelegasikan atas nama orang lain. Masa delegasi seseorang tidak boleh bertumpuk | DEFAULT |
| K-54 | Pembuat dan pengaju dapat berbeda orang | Keduanya dikecualikan dari semua tingkat, dan dicatat saat pengajuan | DEFAULT |
| K-55 | Setiap tingkat punya penyetuju, tetapi orangnya sama | Pengajuan ditolak bila tingkat-tingkatnya tidak dapat diisi orang yang berbeda. Perusahaan kecil dapat mengizinkannya lewat pengaturan | DEFAULT |
| K-56 | Aksi revisi untuk blacklist dan penggantian metode | Tidak tersedia. Keduanya usulan singkat, sehingga cukup ditolak lalu diusulkan ulang | DEFAULT |
| K-57 | Penyetuju rencana tahunan tidak ada di matriks PRD | Default kepala divisi, lewat mesin approval yang sama. Penolakan dan revisi mengembalikannya ke draft (K-08) | DEFAULT |
| K-58 | Item rencana yang sudah dipakai PR dapat hilang saat rencana direvisi | Item tersebut wajib tetap ada di revisi, dan nilainya tetap ditelusuri antar revisi | DEFAULT |
| K-59 | Bentuk alokasi dari rencana | Finance mengalokasikan satu pos per kategori dan sumber anggaran. Anggaran di luar rencana dapat dibuat langsung | DEFAULT |
| K-60 | Pajak pada estimasi PR | Satu pajak per PR, dibulatkan sekali, lalu dibagi ke baris agar jumlahnya tepat. Nilai termasuk pajak menjadi dasar anggaran, approval, dan metode | DEFAULT |
| K-61 | Kapan metode ditentukan dan boleh diganti | Ditentukan saat pengajuan. Diganti setelah PR disetujui, diusulkan tim pengadaan, dan disetujui Procurement Manager lain dari pengusul | DEFAULT |
| K-62 | Batas dengan metode tender saat modul E-Tendering mati | Memakai RFQ | DEFAULT |
| K-63 | Letak tingkat Finance pada mode peringatan anggaran | Ditambahkan di akhir, hanya bila PR melebihi sisa saat diajukan | DEFAULT |
| K-64 | Anggaran cukup saat diajukan tetapi habis saat disetujui | Persetujuan terakhir dibatalkan dengan pesan, dan PR tetap menunggu. Pada mode peringatan, PR harus diminta revisi agar melewati Finance | DEFAULT |
| K-65 | Siapa yang boleh membatalkan PR | Draft dan revisi: pemohon. PR disetujui: pemohon atau tim pengadaan, dengan alasan. PR yang sedang berjalan tidak dapat dibatalkan pemohon, tetapi dapat ditolak atau diminta revisi | DEFAULT |
| K-66 | Realisasi pada laporan rencana | Dihitung dari PR yang disetujui, pada bulan tanggal dibutuhkan. Nilai PO dan invoice menyusul di Fase 3 dan 5 | DEFAULT |
| K-67 | Pencabutan blacklist sebelum waktunya | Membutuhkan izin `vendors.lift_blacklist` (default Procurement Manager) dan alasan. Vendor menjadi `inactive` (K-27) | DEFAULT |
| K-68 | Alasan blacklist di email vendor | Tidak disertakan. Vendor diminta menghubungi perusahaan | DEFAULT |

## C. Risiko

| Risiko | Dampak | Penanganan |
|---|---|---|
| Selisih anggaran karena akses bersamaan, revisi PO, atau pembulatan | Tinggi | Ledger hanya tambah, kunci baris, kunci idempoten, uji proses paralel di MySQL asli, rekonsiliasi |
| Kebocoran harga sebelum pembukaan | Tinggi | Satu pintu baca, enkripsi, uji kebocoran di tiap jalur keluar |
| `APP_KEY` hilang | Tinggi | Prosedur cadangan kunci terpisah, dicek saat uji restore |
| Kombinasi modul dan pengaturan melebar | Tinggi | Uji alur penuh per modul yang dimatikan dijalankan sejak modulnya jadi, bukan menunggu Fase 7 |
| Asumsi PRD ditolak klien pertama | Sedang | Nilai dapat diatur. Konfirmasi matriks, pajak, dan format dokumen sebelum Fase 3 |
| Kode sumber di tangan klien membuat versi bercabang | Sedang | Extensions, versi semantik, CHANGELOG |
| dompdf terbatas untuk tata letak rumit | Sedang | Uji contoh kop dan PO klien pada awal Fase 3 |
