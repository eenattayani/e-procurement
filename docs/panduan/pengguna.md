# Panduan pengguna internal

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

## Laporan

**Laporan > Semua laporan** menyediakan saringan periode, divisi, dan kategori, serta ekspor Excel dan PDF. Ekspor besar dibuat di latar belakang dan muncul di **Ekspor saya**. Hasilnya dihapus setelah 7 hari.

## Bila mengalami kendala

| Kendala | Lakukan |
|---|---|
| Akun terkunci | Tunggu 15 menit atau gunakan "Lupa kata sandi" |
| Kode 2FA ditolak | Samakan jam ponsel, atau pakai kode pemulihan. Bila keduanya gagal, minta administrator mereset 2FA |
| Tombol tidak tampil | Status dokumen atau peran Anda belum mengizinkan. Lihat linimasa di halaman dokumen |
| Email tidak datang | Periksa folder spam. Pemberitahuan yang sama ada di ikon lonceng |
