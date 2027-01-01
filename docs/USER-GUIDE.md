# Panduan pengguna

Buka bagian sesuai peran Anda. Vendor cukup membaca [Panduan vendor](#panduan-vendor), dan pengelola aplikasi membaca [Panduan administrator](#panduan-administrator).

## Peran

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
| Super Administrator | Mengatur aplikasi, pengguna, dan data master |
| Auditor | Membaca semua transaksi dan audit trail |

Aturan berikut berlaku untuk setiap dokumen, apa pun perannya:

- Pembuat dan penyunting dokumen tidak dapat menyetujuinya, termasuk lewat delegasi.
- Pembuat dan penyunting PO tidak dapat mencatat penerimaannya.
- Orang yang mengurus penerimaan tidak dapat menyetujui invoice PO yang sama.

## Memulai

Masuk di `/admin`. Menu yang tampil mengikuti peran Anda. Tugas yang menunggu Anda ada di dashboard, bagian "Perlu ditindak".

## Alur singkat

PR disetujui → pembelian langsung, RFQ, atau tender → PO → penerimaan → invoice → pembayaran.

Metode dipilih sistem dari nilai PR. Awalnya sampai Rp10 juta memakai pembelian langsung, sampai Rp200 juta memakai RFQ, dan di atasnya tender. Batasnya dapat berbeda di perusahaan Anda.

## Requester: membuat PR

1. **Pengadaan > Purchase Requisition**, buat PR baru.
2. Isi judul, prioritas, tanggal dibutuhkan, dan barangnya. Pilih anggaran untuk setiap baris. Bila tidak berasal dari rencana pengadaan, isi alasannya.
3. Tambahkan lampiran, lalu pilih **Ajukan**.

| Status | Artinya |
|---|---|
| Menunggu persetujuan | Tahapnya terlihat di halaman PR |
| Perlu revisi | Baca catatan penyetuju, perbaiki, lalu ajukan lagi. Persetujuan diulang dari awal |
| Disetujui | Anggaran sudah dicadangkan dan PR diproses Procurement |
| Ditolak | Gunakan **Salin PR** bila ingin mengajukan yang baru |

PR ditolak sistem bila melebihi sisa anggaran. Hubungi Finance untuk menambah alokasi.

## Penyetuju: memutuskan

1. Buka **Pengadaan > Persetujuan**.
2. Periksa dokumennya, lalu pilih setujui, tolak, atau minta revisi. Menolak wajib disertai alasan, dan minta revisi wajib disertai catatan.

Anda tidak dapat menyetujui dokumen yang Anda buat atau ubah, termasuk lewat delegasi. Sebelum cuti, buat **Delegasi persetujuan** dengan tanggal mulai dan akhir.

## Procurement: memilih vendor

**Vendor.** Periksa setiap dokumen di halaman vendor, lalu pilih **Aktifkan** atau minta perbaikan. Rekening diperiksa Finance. Vendor dengan dokumen wajib yang kedaluwarsa tidak dapat diundang.

**Pembelian langsung.** Catat penawaran di halaman PR, lalu buat PO.

**RFQ:**

1. Buat paket dari satu atau beberapa PR, tentukan kriteria dan batas waktu, undang vendor, lalu **Publikasikan**.
2. Sebelum batas waktu hanya jumlah penawaran yang terlihat. Perpanjangan harus dilakukan sebelum paket ditutup.
3. Setelah batas waktu, **Buka penawaran**, **Mulai evaluasi**, lalu **Kunci hasil evaluasi**.
4. **Usulkan pemenang**. Setelah disetujui, **Umumkan pemenang** dan buat PO.

**Tender.** Sama seperti RFQ, dengan tambahan panitia, aanwijzing, dan masa sanggah. PO atau kontrak baru dapat dibuat setelah tender selesai.

**Sisa PR.** Bila sisa jumlah di PR tidak jadi dipesan, pilih **Tutup sisa PR** di halaman PR dan isi alasannya. Cadangan anggarannya dilepas, dan sisa itu tidak dapat dipesan lagi. Selesaikan dulu PO yang belum disetujui dan pengadaan yang masih berjalan.

**PO.** Setelah PO disetujui, pilih **Kirim ke vendor**. Perubahan setelah itu memakai **Revisi** dan disetujui ulang.

## Panitia tender

1. Pilih **Saya bebas konflik** sebelum bekerja. Bila ada hubungan dengan peserta, pilih **Laporkan konflik**.
2. Pembukaan memerlukan dua anggota yang berbeda. Masing-masing memilih **Konfirmasi pembukaan** dari akunnya sendiri.
3. Isi penilaian per peserta. Pada dua sampul, harga baru terbuka setelah evaluasi teknis dikunci, dan hanya untuk peserta yang lulus.

## Legal: kontrak

Buat kontrak dari pemenang, lengkapi termin, kewajiban, dan jaminan, lalu ajukan persetujuan. Perubahan setelah kontrak berlaku memakai **Ajukan addendum**. Pengingat dikirim 90, 30, dan 7 hari sebelum kontrak berakhir.

## Warehouse: penerimaan

1. Buka PO, pilih **Catat penerimaan**, isi jumlah datang, dan unggah surat jalan serta foto.
2. **Catat pemeriksaan** untuk jumlah yang baik dan yang tidak sesuai.
3. **Sahkan**. Hanya jumlah yang baik dan sudah disahkan yang dapat ditagih vendor.

Barang yang dikembalikan setelah disahkan dicatat dengan **Catat retur**. Pembuat dan penyunting PO tidak dapat mencatat penerimaan PO itu. Bila semua barang ditolak atau diretur dan tidak akan diganti, petugas pengadaan memakai **Tutup PO**.

## Finance: anggaran, invoice, pembayaran

**Anggaran.** Sisa anggaran = alokasi − dicadangkan PR − terikat PO − terpakai invoice. Setiap perubahan alokasi memerlukan alasan.

**Invoice:**

1. Buka invoice yang diajukan. Sistem membandingkannya dengan PO dan penerimaan per baris.
2. Bila cocok, isi PPh bila ada, lalu ajukan persetujuan. Bila tidak cocok, kembalikan ke vendor atau ajukan persetujuan khusus dengan alasan.
3. Setelah disetujui, **Catat pembayaran** dengan tanggal, nominal, dan bukti. Pembayaran boleh bertahap.

Pembayaran yang salah catat belum dapat dibatalkan, jadi periksa sebelum menyimpan. Orang yang mengurus penerimaan tidak dapat menyetujui invoice PO yang sama.

## Management dan Auditor

Management memutuskan dokumen bernilai besar di **Pengadaan > Persetujuan** dan memantau dashboard. Auditor membaca semua transaksi, **Audit trail**, dan **Log login**, tetapi tidak dapat mengubah apa pun.

## Laporan

**Laporan > Semua laporan** menyediakan saringan periode, divisi, dan kategori, serta ekspor Excel dan PDF. Ekspor besar dibuat di latar belakang dan muncul di **Ekspor saya**. Hasilnya dihapus setelah 7 hari.

## Bila mengalami kendala

| Kendala | Lakukan |
|---|---|
| Akun terkunci | Tunggu 15 menit atau gunakan "Lupa kata sandi" |
| Kode 2FA ditolak | Samakan jam ponsel, atau pakai kode pemulihan. Bila keduanya gagal, minta administrator mereset 2FA |
| Tombol tidak tampil | Status dokumen atau peran Anda belum mengizinkan. Lihat linimasa di halaman dokumen |
| Email tidak datang | Periksa folder spam. Pemberitahuan yang sama ada di ikon lonceng |

## Panduan vendor

Portal vendor ada di alamat `/vendor` pada situs pengadaan perusahaan yang mengundang Anda.

### Mendaftar

1. Pilih daftar di halaman masuk, isi data Anda, lalu buka tautan verifikasi di email.
2. Di **Profil perusahaan**, lengkapi data perusahaan dan bidang usaha, kontak, dokumen legal, dan rekening bank.
3. Pilih **Ajukan verifikasi**. Tombol ini berfungsi setelah semua data wajib lengkap.

| Status | Artinya |
|---|---|
| Verifikasi | Sedang diperiksa |
| Revisi | Baca catatan petugas, perbaiki, lalu ajukan lagi |
| Aktif | Anda dapat menerima undangan dan mengikuti tender terbuka |

Pilih bidang usaha dengan tepat, karena tender terbuka hanya tampil untuk bidang yang sesuai. Perbarui dokumen sebelum kedaluwarsa. Vendor dengan dokumen wajib yang kedaluwarsa tidak dapat mengikuti pengadaan.

Rekening baru dipakai untuk pembayaran setelah diperiksa Finance. Rekan kerja dapat dibuatkan akun sendiri, jadi tidak perlu berbagi kata sandi.

### Mengirim penawaran

1. Buka **RFQ dan tender** dan pilih paketnya. Untuk tender terbuka, pilih **Daftar tender** lebih dulu.
2. Unduh dokumen dan gunakan **Ajukan pertanyaan** bila ada yang kurang jelas. Jawaban dibagikan ke semua peserta tanpa menyebut nama penanya.
3. Isi harga dan unggah dokumen, lalu **Kirim penawaran**. Simpan kode tanda terimanya.

Yang perlu diketahui:

- **Batas waktu mengikuti jam server.** Penawaran yang terlambat satu detik pun ditolak, jadi kirim lebih awal.
- Sebelum batas waktu, Anda dapat mengganti atau menarik penawaran. Yang dinilai adalah versi terakhir.
- Harga dan dokumen Anda tersegel sampai waktu pembukaan. Peserta lain tidak pernah melihat harga Anda.
- Bila ada addendum, periksa apakah penawaran Anda perlu dikirim ulang.
- Permintaan klarifikasi dan negosiasi muncul di halaman paket yang sama, dengan batas waktunya sendiri.

Setelah tender diumumkan, peserta dapat memilih **Ajukan sanggahan** selama masa sanggah.

### Menerima PO

Buka PO di portal, periksa isinya, lalu pilih **Konfirmasi PO**. PDF-nya memuat kode QR untuk memeriksa keasliannya. Bila PO direvisi, konfirmasi lagi versi terbarunya.

### Menagih

1. Buka PO yang barangnya sudah diterima, lalu pilih **Buat invoice**.
2. Isi nomor dan tanggal invoice, jumlah yang ditagih, dan nomor faktur pajak. Unggah berkasnya.
3. Pilih **Ajukan**.

Tagih sebatas jumlah yang sudah diterima dengan baik agar tidak tertahan. Nomor invoice tidak dapat dipakai dua kali, termasuk nomor yang pernah ditolak. Status pembayaran terlihat di halaman invoice.

### Bila mengalami kendala

| Kendala | Lakukan |
|---|---|
| Email verifikasi tidak datang | Periksa folder spam, lalu minta kirim ulang di halaman verifikasi |
| Akun terkunci | Tunggu 15 menit atau gunakan "Lupa kata sandi" |
| Paket tidak tampil | Pastikan status Aktif, dokumen masih berlaku, dan bidang usaha sesuai |
| Berkas ditolak | Gunakan PDF, JPG, PNG, DOCX, atau XLSX, awalnya paling besar 10 MB |

## Panduan administrator

Pemasangan server ada di [DEPLOYMENT.md](DEPLOYMENT.md). Super Administrator mengatur aplikasi, tetapi tidak otomatis boleh menyetujui transaksi.

### Setelah instalasi

1. Masuk di `/admin` dan aktifkan 2FA. Simpan kode pemulihannya.
2. **Konfigurasi > Pengaturan:** periksa identitas, logo, zona waktu, batas metode pengadaan, toleransi invoice, dan SMTP. Uji SMTP dengan memakai "Lupa kata sandi" untuk akun Anda sendiri.
3. **Konfigurasi > Modul:** matikan modul yang tidak dipakai. Datanya tetap ada bila modul dinyalakan lagi.
4. **Konfigurasi > Matriks persetujuan:** isi sesuai kewenangan perusahaan. Nilai bawaan hanya contoh.
5. **Master data > Pajak:** minta Finance mengonfirmasi tarif dan masa berlakunya.
6. **Konfigurasi > Format nomor** dan **Template email dan PDF:** sesuaikan sebelum dokumen pertama dibuat.
7. **Master data > Impor data awal**, berurutan: divisi, pengguna, barang dan jasa, vendor, anggaran. Super Administrator mengimpor tiga yang pertama, Procurement mengimpor vendor, dan Finance mengimpor anggaran.

Setelah pengguna diimpor, tentukan kepala divisi di **Organisasi > Divisi**. Tanpa kepala divisi, PR dari divisi itu ditolak saat diajukan.

### Pengguna dan peran

- **Organisasi > Pengguna** untuk menambah akun. Pengguna membuat kata sandinya lewat tautan di email yang berlaku 60 menit. Bila lewat, mereka memakai "Lupa kata sandi".
- **Reset 2FA** hanya setelah memastikan identitas pemohon. Pemilik akun diberi tahu lewat email.
- Pegawai yang berhenti dinonaktifkan, bukan dihapus, karena namanya tetap dibutuhkan di riwayat.
- **Organisasi > Peran dan izin** untuk membuat peran sendiri. Perubahan izin langsung berlaku.

Daftar peran ada di [awal panduan](#peran).

### Matriks persetujuan

- Aturan khusus divisi didahulukan, lalu aturan umum.
- "Di atas nominal" tidak termasuk nominal itu, sedangkan "Sampai nominal" termasuk.
- Dokumen yang sudah diajukan tetap memakai matriks saat diajukan. Perubahan hanya berlaku untuk pengajuan berikutnya.
- Bila tidak ada penyetuju yang cocok, pengajuan ditolak dengan pesan. Tidak ada persetujuan otomatis.
- Penyetuju yang cuti membuat **Delegasi persetujuan** sendiri sebelum tanggalnya.

### Konfigurasi lain

| Menu | Kegunaan |
|---|---|
| Field tambahan | Isian khusus perusahaan di PR, vendor, PO, dan kontrak |
| Kriteria kinerja | Bobot penilaian vendor. Totalnya harus 100% |
| Profil konfigurasi | Menyalin pengaturan ke instalasi lain. Kata sandi SMTP dan logo tidak ikut |
| Token API | Melihat dan mencabut akses sistem lain |
| Dokumentasi API | Alamat, contoh, dan berkas OpenAPI untuk pengembang sistem lain |

### Menghubungkan sistem lain lewat API

1. Buat akun khusus untuk integrasi, dengan peran sesempit mungkin. Finance dan Super Administrator boleh membuat token.
2. Masuk sebagai akun itu, buka **Token API > Buat token**, lalu pilih cakupan yang dibutuhkan saja.
3. Salin token saat tampil. Token tidak dapat dilihat lagi.
4. Berikan **Dokumentasi API** ke pengembangnya. Batas permintaan per menit ada di Pengaturan.

API dapat membaca vendor, PR, PO, kontrak, penerimaan, invoice, barang, dan anggaran, serta menulis barang, alokasi anggaran, dan pembayaran.

### Pengawasan rutin

| Kapan | Yang diperiksa |
|---|---|
| Setiap hari | **Pengawasan > Status backup**. Notifikasi juga dikirim bila ada masalah |
| Setiap minggu | **Persetujuan** yang lewat batas waktu |
| Setiap bulan | **Log login**, **Audit trail**, token yang tidak dipakai, dan akun yang seharusnya nonaktif |
| Awal tahun | **Hari libur** tahun baru, karena masa sanggah dihitung dalam hari kerja |

Audit trail tidak dapat diubah atau dihapus oleh siapa pun lewat aplikasi.
