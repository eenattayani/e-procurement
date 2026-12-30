# PRD: Produk E-Procurement untuk Perusahaan Swasta

Dokumen ini adalah sumber kebenaran untuk ruang lingkup dan aturan bisnis. Butir bertanda **[ASUMSI]** belum dikonfirmasi klien. Bangun sesuai default yang tertulis, dan buat bisa diatur dari layar admin bila disebut "dapat diatur".

## 1. Tujuan dan batasan

Produk web pengadaan barang/jasa dari perencanaan sampai penilaian vendor. Satu basis kode dipakai untuk banyak klien. Setiap klien mendapat instalasi, database, dan storage sendiri di server miliknya, untuk satu perusahaan dengan banyak divisi. Kode sumber diserahkan ke klien. Perbedaan antar klien ditangani lewat pengaturan (bagian 9), bukan mengubah kode inti.

**Termasuk:** 16 modul di bagian 5, portal vendor, REST API, data demo, dan dokumentasi serah terima.

**Tidak termasuk di versi 1:**
- Eksekusi pembayaran ke bank (hanya status dan bukti bayar)
- Jurnal akuntansi dan stok gudang penuh
- Integrasi ERP tertentu, e-Faktur/Coretax, e-meterai, dan tanda tangan elektronik tersertifikasi
- Aplikasi mobile native (tampilan web harus responsif)
- Banyak perusahaan dalam satu instalasi (multi-tenant SaaS) dan transaksi multi-mata uang (IDR saja)

## 2. Peran pengguna

| Peran | Tugas utama |
|---|---|
| Super Administrator | Konfigurasi, pengguna, master data. Tidak otomatis boleh menyetujui transaksi |
| Requester | Membuat PR untuk divisinya |
| Division Head | Penyetuju pertama PR divisinya (tambahan, tidak ada di daftar awal) |
| Procurement Officer | Vendor, RFQ, tender, draft PO |
| Procurement Manager | Pengawasan dan persetujuan pengadaan |
| Tender Committee | Pelaksanaan, pembukaan, dan evaluasi tender yang ditugaskan |
| Finance | Anggaran, verifikasi invoice, status bayar |
| Warehouse / Receiving | Penerimaan barang/jasa |
| Legal | Kontrak dan addendum |
| Management | Dashboard dan persetujuan nominal besar |
| Auditor | Baca saja ke semua transaksi dan audit trail |
| Vendor | Portal vendor, hanya data miliknya |

**Pemisahan wewenang (wajib ditegakkan di server):**
1. Pembuat dokumen tidak boleh menyetujui dokumennya sendiri, termasuk lewat delegasi.
2. Pencatat penerimaan tidak boleh menyetujui invoice atas PO yang sama.
3. Pembuat PO tidak boleh mencatat penerimaan PO tersebut.
4. Evaluator wajib menyatakan bebas konflik kepentingan sebelum menilai.

## 3. Alur utama

```
Planning -> PR -> Approval -> RFQ atau Tender -> Evaluasi -> Persetujuan pemenang
 -> PO dan/atau Kontrak -> Penerimaan/BAST -> Invoice + 3-way matching
 -> Status pembayaran -> Penilaian vendor
```

### Pemilihan metode [ASUMSI, dapat diatur]

| Nilai estimasi PR | Metode default |
|---|---|
| sampai Rp10 juta | Pembelian langsung, minimal 1 penawaran |
| di atas Rp10 juta sampai Rp200 juta | RFQ, minimal 3 vendor diundang |
| di atas Rp200 juta | Tender |

Metode boleh diganti dengan alasan tertulis dan persetujuan Procurement Manager.

### Matriks approval [ASUMSI, dapat diatur per jenis dokumen, divisi, dan rentang nominal]

| Nilai | Urutan penyetuju PR |
|---|---|
| sampai Rp10 juta | Division Head |
| di atas Rp10 juta sampai Rp200 juta | Division Head, Procurement Manager |
| di atas Rp200 juta | Division Head, Procurement Manager, Management |

Default dokumen lain: pemenang dan PO disetujui Procurement Manager, ditambah Management di atas Rp200 juta. Kontrak disetujui Legal lalu Management. Invoice disetujui Finance. Invoice yang tidak cocok juga perlu Procurement Manager.

## 4. Aturan bisnis lintas modul

### 4.1 Status dokumen

| Dokumen | Status |
|---|---|
| PR | draft, submitted, revision, approved, rejected, in_sourcing, partially_ordered, ordered, cancelled |
| RFQ | draft, published, closed, evaluation, award_approval, awarded, failed, cancelled |
| Tender | draft, published, submission_closed, opened, evaluation, award_approval, awarded, objection, completed, failed, cancelled |
| PO | draft, pending_approval, approved, sent, acknowledged, partially_received, received, closed, cancelled |
| Kontrak | draft, pending_approval, active, expired, terminated, completed |
| Penerimaan | draft, inspected, posted, cancelled |
| Invoice | draft, submitted, verification, mismatch, approved, rejected, partially_paid, paid |
| Vendor | registered, verification, revision, active, inactive, blacklisted |

Setiap transisi hanya lewat service khusus yang memeriksa status asal, hak akses, dan aturan bisnis, lalu mencatat audit.

### 4.2 Approval
- Satu mesin approval dipakai semua modul.
- Aksi: setujui, tolak (alasan wajib), minta revisi (catatan wajib).
- Saat diajukan, salin aturan ke dokumen. Perubahan matriks tidak memengaruhi dokumen yang sedang berjalan.
- Revisi mengulang approval dari tingkat pertama.
- Delegasi punya tanggal mulai/akhir, dan audit mencatat penyetuju asli serta penerima delegasi.
- Jika tidak ada penyetuju yang cocok, pengajuan ditolak dengan pesan jelas. Jangan disetujui otomatis.

### 4.3 Anggaran
- `tersedia = alokasi - reserved - committed - realized`
- PR disetujui: menambah reserved sebesar estimasi.
- PO disetujui: melepas reserved bagian terkait, menambah committed sebesar nilai PO.
- Invoice disetujui: memindahkan nilainya dari committed ke realized.
- Penolakan, pembatalan, revisi, dan penutupan PO melepas sisa nilai.
- Default: melebihi anggaran diblokir. Dapat diatur menjadi peringatan dengan persetujuan Finance.
- Gunakan ledger mutasi dan transaksi database dengan penguncian baris agar tidak terjadi pemakaian ganda.

### 4.4 Uang dan pajak
- Nominal `DECIMAL(18,2)`, kuantitas `DECIMAL(15,4)`. Dilarang memakai float.
- Total PO dihitung di server: subtotal, dikurangi diskon, menjadi DPP; ditambah pajak, menjadi total. Pajak dibulatkan ke rupiah terdekat per dokumen.
- Pajak adalah master data: kode, nama, tarif, faktor DPP, jenis (penambah/pemotong), masa berlaku. Jangan menulis tarif langsung di kode. Tarif contoh harus dikonfirmasi Finance klien.
- Dokumen menyimpan salinan tarif saat transaksi.

### 4.5 Penomoran
- Format dapat diatur, default `PR/2027/01/0001`, reset tahunan.
- Unik dan aman dari akses bersamaan. Nomor dokumen batal tidak dipakai ulang.

### 4.6 Kerahasiaan penawaran
- Berlaku untuk RFQ dan tender. Sebelum batas waktu, isi harga dan dokumen tidak bisa dibaca siapa pun di sisi internal, termasuk Super Administrator lewat aplikasi, API, ekspor, log, maupun notifikasi. Yang terlihat hanya jumlah penawaran masuk.
- Harga dienkripsi saat disimpan. Dokumen ada di storage privat.
- Waktu server menjadi acuan. Penawaran setelah batas waktu ditolak. Vendor boleh mengganti penawaran sebelum batas waktu, dan versinya tercatat.
- Pembukaan tender butuh dua anggota panitia berbeda, lalu menghasilkan berita acara.
- Perpanjangan batas waktu hanya sebelum ditutup, dengan alasan dan notifikasi ke semua peserta.
- Vendor tidak pernah melihat identitas atau harga pesaing.
- Batas teknis: pemegang akses server dan APP_KEY tetap bisa mendekripsi. Tulis ini di dokumentasi keamanan.

### 4.7 Three-way matching
- Per baris: jumlah ditagih tidak melebihi jumlah diterima baik dikurangi yang sudah ditagih, dan harga sama dengan harga PO.
- Toleransi kuantitas dan harga dapat diatur, default 0%.
- Tidak cocok: status `mismatch`, tampilkan selisih per baris, dan perlu persetujuan khusus dengan alasan.
- Nomor invoice unik per vendor. Kontrak bertermin memakai BAST/progres sebagai bukti penerimaan.

### 4.8 Dokumen dan audit
- Unggahan: pdf, jpg, png, docx, xlsx; maksimal 10 MB (dapat diatur). Periksa MIME asli, ganti nama file, simpan privat, unduh lewat pemeriksaan hak akses.
- Audit mencatat pelaku, waktu, IP, aksi, serta nilai sebelum/sesudah. Tidak bisa diubah atau dihapus dari aplikasi. Kata sandi, token, dan harga tersegel tidak boleh masuk log.
- Dokumen yang sudah disetujui tidak dihapus, hanya dibatalkan.

## 5. Ruang lingkup modul

### M01 Dashboard
Total nilai pengadaan, realisasi anggaran, status PR/RFQ/tender/PO, antrean persetujuan saya, tender aktif, kontrak akan berakhir, statistik vendor, grafik bulanan/tahunan. Isi berbeda per peran. Filter tahun dan divisi. Angka bisa diklik ke daftar sumbernya.

**Diterima bila:** angka dashboard sama dengan laporan pada filter yang sama.

### M02 Procurement Planning
Rencana tahunan per divisi, kategori, estimasi, sumber anggaran, jadwal per bulan, alokasi, revisi rencana, impor Excel dengan laporan baris gagal, rencana vs realisasi.

**Diterima bila:** PR bisa merujuk rencana dan sisa anggarannya langsung terlihat.

### M03 Purchase Requisition
Banyak item per PR, spesifikasi, satuan, kuantitas, estimasi, prioritas, tanggal dibutuhkan, lampiran, PR di luar rencana dengan alasan, salin PR lama, linimasa status, penggabungan item beberapa PR ke satu RFQ/tender.

**Diterima bila:** PR tidak bisa diubah setelah diajukan kecuali diminta revisi.

### M04 Approval Management
Aturan pada 4.2, kotak masuk persetujuan, pengaturan matriks, delegasi, pengingat bila lewat batas waktu (default 2 hari), riwayat.

**Diterima bila:** pembuat dokumen tidak bisa menyetujui dokumennya sendiri lewat UI, URL langsung, maupun API.

### M05 Vendor Management
Profil, NPWP, NIB, rekening, kontak, bidang usaha, dokumen legal dengan masa berlaku, verifikasi per dokumen, AVL, aktif/nonaktif, blacklist dengan alasan, masa berlaku, dan persetujuan, riwayat transaksi. Pengingat dokumen 60, 30, dan 7 hari sebelum kedaluwarsa. Perubahan rekening bank wajib diverifikasi ulang Finance.

**Diterima bila:** vendor blacklist, nonaktif, atau dengan dokumen wajib kedaluwarsa tidak bisa diundang atau menerima PO baru.

### M06 Vendor Portal
Registrasi dengan verifikasi email, profil, unggah legalitas, peluang dan undangan, tanya jawab, kirim penawaran, status, konfirmasi PO, kontrak, pengajuan invoice, status bayar, notifikasi, beberapa akun per vendor.

**Diterima bila:** vendor A selalu mendapat 403/404 untuk data vendor B, termasuk lewat tebak ID dan URL file.

### M07 E-Sourcing & RFQ
Buat dari PR, pilih vendor sesuai kategori, batas waktu, penawaran per item, tabel perbandingan harga, klarifikasi, putaran negosiasi tercatat, pemenang per paket atau per item, RFQ ulang.

**Diterima bila:** pemenang dari Bid Evaluation sudah disetujui sebelum PO dapat dibuat.

### M08 E-Tendering
Tender terbuka/terbatas, jadwal per tahap, dokumen, pendaftaran, aanwijzing dengan tanya jawab dan berita acara, addendum dokumen, penawaran satu file atau dua sampul (teknis dan harga), penguncian, pembukaan, klarifikasi, negosiasi, penetapan, pengumuman, masa sanggah (default 3 hari kerja, dapat dimatikan), tender gagal/ulang, pencatatan jaminan penawaran dan pelaksanaan.

**Diterima bila:** pada dua sampul, harga baru terbuka setelah evaluasi teknis dikunci, dan hanya untuk peserta yang lulus.

### M09 Bid Evaluation
Dipakai oleh RFQ dan tender. Administrasi: lulus/gugur. Teknis: kriteria berbobot dengan nilai minimum (default 70). Default bobot akhir teknis 60%, harga 40%, dapat diatur sebelum paket dipublikasikan lalu dikunci.
- `nilai harga = harga terendah yang lulus / harga peserta x 100`
- `nilai akhir = teknis x bobot teknis + harga x bobot harga`
- Untuk RFQ tersedia metode harga terendah yang memenuhi syarat.
- Nilai per evaluator dirata-rata. Bila seri, urutkan menurut nilai teknis, lalu harga terendah.
- Memilih peserta yang bukan peringkat 1 wajib beralasan.

**Diterima bila:** total bobot harus 100% dan hasil perhitungan cocok dengan contoh uji manual.

### M10 Purchase Order
Buat dari hasil pemenang atau pembelian langsung, pajak, diskon, syarat bayar, jadwal kirim, approval, kirim ke portal dan email, konfirmasi vendor, revisi dengan nomor versi dan approval ulang, pembatalan, PDF berkop perusahaan dengan kode QR verifikasi.

**Diterima bila:** jumlah PO tidak melebihi sisa PR, dan PO yang sudah ada penerimaan tidak bisa dibatalkan penuh.

### M11 Contract Management
Registrasi, dokumen, nilai, periode, termin (total 100%), progres, addendum, jaminan, kewajiban vendor, perpanjangan, penghentian, pengingat 90, 30, dan 7 hari. PO dapat berdiri sendiri atau merujuk kontrak. Total PO tidak melebihi nilai kontrak termasuk addendum.

### M12 Goods & Service Receipt
Penerimaan parsial, pemeriksaan kualitas (diterima/ditolak), ketidaksesuaian, retur, foto, surat jalan, BAST PDF, progres jasa per termin.

**Diterima bila:** total diterima baik tidak melebihi jumlah PO dan retur mengurangi jumlah yang bisa ditagih.

### M13 Invoice Management
Pengajuan vendor, unggah invoice dan faktur pajak, verifikasi, matching pada 4.7, PPh pemotong, jatuh tempo dari syarat bayar, pembayaran sebagian/penuh, bukti bayar, umur utang.

### M14 Vendor Performance
Kriteria default: kualitas 30%, ketepatan waktu 25%, harga 15%, kepatuhan 15%, pelayanan 15%. Ketepatan waktu dan kualitas diusulkan otomatis dari data penerimaan. Grade A sampai D, scorecard per periode, rekomendasi, tren.

### M15 Reporting & Analytics
PR, PO, RFQ/tender, kontrak, anggaran, vendor, invoice, umur proses PR sampai PO, dan penghematan. Filter periode, divisi, kategori. Ekspor Excel dan PDF, dengan ekspor besar lewat antrean.
- `penghematan = nilai estimasi PR - nilai PO sebelum pajak`

### M16 System Administration
Pengguna, peran dan izin, divisi, master barang/jasa/kategori/satuan/pajak, syarat bayar, matriks approval, template dokumen dan email, profil perusahaan dan logo, pengaturan sistem, audit trail, log login, status backup, token API. Restore dilakukan lewat prosedur server terdokumentasi, bukan tombol di web.

**REST API v1:** token dengan cakupan izin, pembatasan laju, dokumentasi OpenAPI. Baca: vendor, PR, PO, kontrak, penerimaan, invoice. Tulis: master barang, alokasi anggaran, status pembayaran.

## 6. Kebutuhan nonfungsional

| Aspek | Target |
|---|---|
| Kapasitas [ASUMSI] | 200 pengguna internal, 1.000 vendor, 50 pengguna bersamaan |
| Kinerja | Halaman daftar di bawah 2 detik dengan 10.000 PO |
| Keamanan | Mengacu OWASP Top 10, HTTPS, 2FA TOTP tersedia dan wajib untuk peran berwenang (dapat diatur), pembatasan percobaan login |
| Bahasa | Antarmuka Indonesia, file terjemahan disiapkan |
| Format | Asia/Jakarta (dapat diatur), `dd/mm/yyyy`, `Rp1.250.000` |
| Browser | Chrome, Edge, Firefox, Safari versi terbaru; responsif dari lebar 360 px |
| Backup | Harian untuk database dan file, disimpan di luar server aplikasi, retensi 30 hari, uji restore terdokumentasi |

## 7. Data demo

- Perusahaan fiktif "PT Contoh Nusantara Sejahtera", semua data jelas fiktif.
- 5 divisi, 1 akun per peran, 15 vendor dalam berbagai status, 60 barang/jasa.
- Transaksi 12 bulan yang saling konsisten, dibuat lewat service aplikasi agar anggaran dan status benar.
- Minimal satu contoh siap diperagakan untuk setiap tahap, termasuk invoice tidak cocok, tender aktif, kontrak hampir berakhir, dan PR menunggu persetujuan.
- Mode demo (`DEMO_MODE=true`): banner "Data Demo", email keluar dimatikan, reset data terjadwal harian, ubah kata sandi akun demo diblokir. Seeder dan reset menolak berjalan jika mode demo mati di production.

## 8. Yang perlu dikonfirmasi setiap klien

1. Matriks approval dan batas nominal sebenarnya
2. Batas metode pembelian langsung, RFQ, dan tender
3. Contoh format PR, PO, BAST, berita acara, dan kop surat
4. Tarif dan perlakuan pajak
5. Jumlah pengguna, vendor, dan volume dokumen
6. Integrasi yang dibutuhkan (ERP, akuntansi, SSO)
7. Spesifikasi cloud server, OS, domain, dan SMTP
8. Batas "penyesuaian minor" yang termasuk harga
9. Masa garansi dan dukungan

## 9. Produk yang dapat dipakai ulang

### 9.1 Yang diatur tanpa mengubah kode
| Kelompok | Isi |
|---|---|
| Identitas | Nama produk, nama perusahaan, logo, favicon, warna utama, kop dokumen, alamat, zona waktu |
| Organisasi | Divisi, peran, izin, pengguna |
| Aturan | Matriks approval, batas metode pengadaan, toleransi matching, kebijakan anggaran, bobot evaluasi, masa sanggah, pengingat |
| Dokumen | Format nomor, template PDF dan email dengan placeholder dari daftar yang diizinkan (tanpa eksekusi kode) |
| Master | Barang, jasa, kategori, satuan, pajak, syarat bayar, jenis dokumen vendor wajib |
| Field tambahan | Teks, angka, tanggal, pilihan, dan centang untuk PR, vendor, PO, dan kontrak; dapat wajib/opsional, tampil di detail dan ekspor |
| Modul opsional | Planning, E-Tendering, Kontrak, Kinerja Vendor, dan REST API dapat dimatikan |

Modul yang dimatikan hilang dari menu dan ditolak di URL, API, dan proses terjadwal, tetapi datanya tetap ada. Alur harus tetap berjalan: tanpa Planning, alokasi anggaran diisi lewat menu Finance; tanpa E-Tendering, nilai besar memakai RFQ; tanpa Kontrak, pengadaan memakai PO.

### 9.2 Instalasi klien baru
- Wizard instalasi sekali pakai: identitas, admin pertama, divisi, matriks approval, modul aktif, dan SMTP. Wizard terkunci permanen setelah selesai.
- Impor Excel untuk divisi, pengguna, vendor, barang/jasa, dan anggaran, dengan template unduhan, pratinjau, dan laporan baris gagal.
- Ekspor/impor profil konfigurasi dalam JSON berversi, tanpa kata sandi, token, atau data transaksi.

### 9.3 Kode khusus klien
- Penyesuaian yang tidak bisa lewat pengaturan ditempatkan di `app/Extensions/<Klien>` dan terhubung lewat event atau interface yang terdokumentasi.
- Dilarang menulis nama atau kondisi klien di kode inti.
- Produk memakai versi semantik dan CHANGELOG. Pembaruan harus menjaga data dan pengaturan klien.

### 9.4 Diterima bila
1. Dua instalasi dari kode yang sama, dengan identitas, matriks approval, modul aktif, dan format nomor berbeda, berjalan benar tanpa perubahan kode.
2. Setiap kombinasi satu modul opsional dimatikan tetap lulus alur PR sampai pembayaran.
3. Instalasi baru dari kondisi bersih tidak memuat akun atau data demo.
