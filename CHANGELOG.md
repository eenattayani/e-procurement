# Changelog

Mengikuti [Semantic Versioning](https://semver.org/lang/id/). Versi teratas harus sama dengan `App\Support\Version::CURRENT`.

Sebelum 1.0, kenaikan angka kedua boleh mengubah kontrak Extensions. Mulai 1.0, hanya kenaikan angka pertama. Setiap versi yang memerlukan langkah tambahan saat pembaruan menuliskannya di bagian "Langkah pembaruan".

## [1.0.1] - 2027-01-01

### Diperbaiki

- Di MariaDB 11.6.2 ke atas, menyimpan dokumen secara bersamaan tidak lagi gagal dengan galat 1020. MySQL tidak terpengaruh

## [1.0.0] - 2026-12-31

### Ditambahkan

- REST API v1 dengan token bercakupan, masa berlaku wajib, dan pembatasan laju. Membaca vendor, PR, PO, kontrak, penerimaan, invoice, barang, dan anggaran. Menulis barang, alokasi anggaran, dan pembayaran
- Dokumentasi API di panel dan berkas OpenAPI 3.1
- Backup harian terenkripsi ke luar server, skrip restore, perintah `backup:verify-restore`, dan layar Status backup
- Docker Compose untuk pemasangan di server
- Panduan pemasangan, backup dan restore, pengguna per peran, keamanan, klien baru, dan skenario peragaan di `docs`

### Keamanan

- Content-Security-Policy melarang skrip dan koneksi ke server lain
- Permintaan dengan host selain `APP_URL` ditolak
- Header proxy hanya dipercaya dari alamat di `TRUSTED_PROXIES`

### Diperbaiki

- Penyunting PO, kontrak, paket pengadaan, dan penilaian vendor dapat menyetujui isi yang disusunnya sendiri
- Penyunting PO dapat mencatat penerimaannya, dan pengubah atau pembatal penerimaan dapat menyetujui invoicenya
- PO yang semua barangnya ditolak atau diretur tidak dapat ditutup, sehingga komitmen anggarannya tertahan
- Sisa PR yang tidak jadi dipesan dapat ditutup, sehingga cadangan anggarannya dilepas. API menampilkannya sebagai `closed_quantity`
- Masa berlaku penawaran dan jaminan diperiksa dengan tanggal perusahaan, bukan UTC
- Laporan rencana dan realisasi dengan kategori induk memuat kategori turunannya
- Email reset kata sandi, email verifikasi, dan halaman galat masih berbahasa Inggris
- Query berulang di daftar peluang vendor dan laporan rencana, dan perhitungan umur proses yang lambat

### Langkah pembaruan

- Penyunting dicatat mulai versi ini. Untuk dokumen yang sedang berjalan, periksa audit trail bila perlu memastikan penyetujunya bukan penyunting lama
- Isi `TRUSTED_PROXIES` bila aplikasi berada di belakang proxy, dan pastikan `APP_URL` sama dengan alamat yang dibuka pengguna. Tanpa itu halaman menjawab 400 atau pengguna tidak dapat masuk
- Peran buatan sendiri tidak mendapat izin token API. Berikan lewat **Peran dan izin** bila perlu
- Extension perlu diuji ulang, lalu `coreVersion()` diganti menjadi `1.0.0`
- Pasang backup sesuai [BACKUP-RESTORE.md](docs/BACKUP-RESTORE.md). Administrator akan diberi tahu setiap hari selama backup belum berjalan

## [0.7.0] - 2026-12-31

### Ditambahkan

- Panel internal dan portal vendor dengan akun terpisah, 2FA, pembatasan login, dan log login
- Pengguna, divisi, peran, dan izin
- Audit trail yang hanya dapat ditambah
- Pengaturan bertipe, identitas dan tema, sakelar modul, field tambahan, format nomor, template email
- Penyimpanan berkas privat dengan unduhan berotorisasi
- Master kategori, satuan, barang/jasa, pajak dengan masa berlaku, syarat bayar, hari libur, dan jenis dokumen vendor
- Registrasi vendor dengan verifikasi email, profil perusahaan, dokumen legal, rekening, kontak, dan beberapa akun per vendor
- Verifikasi vendor per dokumen, verifikasi rekening oleh Finance, AVL, nonaktif, dan usulan blacklist
- Pengingat dokumen vendor yang akan berakhir
- Rencana pengadaan tahunan dengan impor Excel, anggaran dengan buku mutasi, serta laporan rencana dan realisasi
- Mesin approval dengan matriks, delegasi, kotak masuk, dan pengingat
- Purchase Requisition dengan lampiran, revisi, pembatalan, dan penggantian metode pengadaan
- RFQ dari satu atau beberapa PR, undangan vendor, tanya jawab, perpanjangan, dan RFQ ulang
- Penawaran tersegel dari portal vendor dengan versi dan tanda terima
- Evaluasi administrasi, teknis, dan harga, klarifikasi, negosiasi, serta persetujuan pemenang per paket atau per item
- Purchase Order dari pemenang dan pembelian langsung, dengan pajak, diskon, revisi berversi, pembatalan, dan konfirmasi vendor
- PDF PO berkop dengan kode QR dan halaman verifikasinya
- Tender terbuka dan terbatas dengan jadwal, pendaftaran, aanwijzing, addendum, dan berita acara PDF
- Penawaran satu atau dua sampul, dibuka oleh dua anggota panitia. Sampul harga hanya terbuka untuk peserta yang lulus evaluasi teknis
- Pengumuman pemenang, masa sanggah dalam hari kerja, tender gagal dan ulang, serta pencatatan jaminan
- Kontrak dengan termin, kewajiban, jaminan, addendum, penghentian, batas nilai PO, dan pengingat
- Penerimaan barang dan jasa: parsial, pemeriksaan mutu, retur, progres per termin, dan BAST PDF
- Invoice dari portal vendor dengan pencocokan terhadap PO dan penerimaan, toleransi, persetujuan khusus, PPh, pembayaran sebagian atau penuh, dan laporan umur utang
- Penutupan PO, otomatis saat lunas atau oleh petugas
- Riwayat transaksi di halaman vendor
- Penilaian kinerja vendor per periode dengan usulan nilai dari penerimaan, persetujuan, grade, dan tren
- Dashboard per peran dengan saringan tahun dan divisi. Setiap angka membuka laporan sumbernya
- Laporan PR, RFQ/tender, PO, kontrak, anggaran, vendor, invoice, umur proses, dan penghematan
- Ekspor laporan ke Excel dan PDF. Ekspor besar dibuat di latar belakang
- Data demo lewat seeder terpisah, termasuk riwayat 12 bulan
- Mode demo dengan banner, email mati, kredensial akun demo terkunci, dan reset harian
- Wizard instalasi sekali pakai di `/install`, dilindungi kode instalasi
- Impor Excel untuk divisi, pengguna, barang/jasa, vendor, dan anggaran, dengan template, pratinjau, dan laporan baris gagal
- Ekspor dan impor profil konfigurasi dalam JSON berversi
- Titik sambung untuk kode khusus klien di `app/Extensions`, dijelaskan di `docs/EXTENSIONS.md`
- Perintah `app:update` untuk memperbarui versi tanpa menimpa data dan pengaturan klien
- Nomor versi di bagian bawah menu panel internal

### Diperbaiki

- Email dan notifikasi penerimaan serta invoice menampilkan nama placeholder, bukan isinya

### Diubah

- Avatar pengguna dibuat di server. Nama pengguna tidak lagi dikirim ke layanan luar
- Kelas di `EXTENSION_PROVIDERS` wajib turunan `App\Support\Extensions\ExtensionServiceProvider`
