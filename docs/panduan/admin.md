# Panduan administrator

Untuk Super Administrator. Pemasangan server ada di [panduan instalasi](instalasi.md).

Super Administrator mengatur aplikasi, tetapi tidak otomatis boleh menyetujui transaksi.

## Setelah instalasi

1. Masuk di `/admin` dan aktifkan 2FA. Simpan kode pemulihannya.
2. **Konfigurasi > Pengaturan:** periksa identitas, logo, zona waktu, batas metode pengadaan, toleransi invoice, dan SMTP. Uji SMTP dengan memakai "Lupa kata sandi" untuk akun Anda sendiri.
3. **Konfigurasi > Modul:** matikan modul yang tidak dipakai. Datanya tetap ada bila modul dinyalakan lagi.
4. **Konfigurasi > Matriks persetujuan:** isi sesuai kewenangan perusahaan. Nilai bawaan hanya contoh.
5. **Master data > Pajak:** minta Finance mengonfirmasi tarif dan masa berlakunya.
6. **Konfigurasi > Format nomor** dan **Template email dan PDF:** sesuaikan sebelum dokumen pertama dibuat.
7. **Master data > Impor data awal**, berurutan: divisi, pengguna, barang dan jasa, vendor, anggaran. Super Administrator mengimpor tiga yang pertama, Procurement mengimpor vendor, dan Finance mengimpor anggaran.

Setelah pengguna diimpor, tentukan kepala divisi di **Organisasi > Divisi**. Tanpa kepala divisi, PR dari divisi itu ditolak saat diajukan.

## Pengguna dan peran

- **Organisasi > Pengguna** untuk menambah akun. Pengguna membuat kata sandinya lewat tautan di email yang berlaku 60 menit. Bila lewat, mereka memakai "Lupa kata sandi".
- **Reset 2FA** hanya setelah memastikan identitas pemohon. Pemilik akun diberi tahu lewat email.
- Pegawai yang berhenti dinonaktifkan, bukan dihapus, karena namanya tetap dibutuhkan di riwayat.
- **Organisasi > Peran dan izin** untuk membuat peran sendiri. Perubahan izin langsung berlaku.

| Peran | Tugas |
|---|---|
| Requester | Membuat PR untuk divisinya |
| Division Head | Menyetujui PR divisinya |
| Procurement Officer | Vendor, RFQ, tender, dan PO |
| Procurement Manager | Mengawasi dan menyetujui pengadaan |
| Tender Committee | Membuka dan menilai tender yang ditugaskan |
| Finance | Anggaran, rekening vendor, invoice, pembayaran |
| Warehouse / Receiving | Penerimaan barang dan jasa |
| Legal | Kontrak dan addendum |
| Management | Dashboard dan persetujuan nominal besar |
| Auditor | Membaca semua transaksi dan audit trail |

## Matriks persetujuan

- Aturan khusus divisi didahulukan, lalu aturan umum.
- "Di atas nominal" tidak termasuk nominal itu, sedangkan "Sampai nominal" termasuk.
- Dokumen yang sudah diajukan tetap memakai matriks saat diajukan. Perubahan hanya berlaku untuk pengajuan berikutnya.
- Bila tidak ada penyetuju yang cocok, pengajuan ditolak dengan pesan. Tidak ada persetujuan otomatis.
- Penyetuju yang cuti membuat **Delegasi persetujuan** sendiri sebelum tanggalnya.

## Konfigurasi lain

| Menu | Kegunaan |
|---|---|
| Field tambahan | Isian khusus perusahaan di PR, vendor, PO, dan kontrak |
| Kriteria kinerja | Bobot penilaian vendor. Totalnya harus 100% |
| Profil konfigurasi | Menyalin pengaturan ke instalasi lain. Kata sandi SMTP dan logo tidak ikut |
| Token API | Melihat dan mencabut akses sistem lain |
| Dokumentasi API | Alamat, contoh, dan berkas OpenAPI untuk pengembang sistem lain |

## Menghubungkan sistem lain lewat API

1. Buat akun khusus untuk integrasi, dengan peran sesempit mungkin. Finance dan Super Administrator boleh membuat token.
2. Masuk sebagai akun itu, buka **Token API > Buat token**, lalu pilih cakupan yang dibutuhkan saja.
3. Salin token saat tampil. Token tidak dapat dilihat lagi.
4. Berikan **Dokumentasi API** ke pengembangnya. Batas permintaan per menit ada di Pengaturan.

API dapat membaca vendor, PR, PO, kontrak, penerimaan, invoice, barang, dan anggaran, serta menulis barang, alokasi anggaran, dan pembayaran.

## Pengawasan rutin

| Kapan | Yang diperiksa |
|---|---|
| Setiap hari | **Pengawasan > Status backup**. Notifikasi juga dikirim bila ada masalah |
| Setiap minggu | **Persetujuan** yang lewat batas waktu |
| Setiap bulan | **Log login**, **Audit trail**, token yang tidak dipakai, dan akun yang seharusnya nonaktif |
| Awal tahun | **Hari libur** tahun baru, karena masa sanggah dihitung dalam hari kerja |

Audit trail tidak dapat diubah atau dihapus oleh siapa pun lewat aplikasi.
