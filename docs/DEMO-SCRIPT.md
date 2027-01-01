# Skenario peragaan 20 menit

Untuk presenter. Alur utamanya satu pembelian monitor, dari PR sampai lunas. Dua adegan terakhir memakai data yang sudah tersedia. Semua langkah pernah dijalankan lewat browser pada instalasi peragaan baru.

## Persiapan

**Sehari sebelumnya:** pasang [instalasi peragaan](DEPLOYMENT.md#instalasi-peragaan) dan jalankan seluruh skenario satu kali.

**Satu jam sebelumnya:**

1. Kembalikan data awal dengan `docker compose exec scheduler php artisan demo:reset --force`. Prosesnya 4 sampai 7 menit, dan selama itu halaman tidak dapat dibuka.
2. Siapkan satu PDF kecil untuk semua unggahan.
3. Buka tujuh profil Chrome dan masuk sebagai akun berikut. Kata sandi semuanya adalah nilai `DEMO_PASSWORD`.

| Jendela | Akun | Peran | Alamat |
|---|---|---|---|
| 1 | `manager@demo.test` | Procurement Manager | `/admin` |
| 2 | `requester@demo.test` | Requester, divisi Teknologi Informasi | `/admin` |
| 3 | `head@demo.test` | Division Head, divisi yang sama | `/admin` |
| 4 | `officer@demo.test` | Procurement Officer | `/admin` |
| 5 | `vendor02@demo.test` | PT Fiktif Solusi Komputer | `/vendor` |
| 6 | `warehouse@demo.test` | Warehouse | `/admin` |
| 7 | `finance@demo.test` | Finance | `/admin` |

Sesi berakhir setelah 2 jam tanpa aktivitas. Jangan memakai data ini setelah pukul 02.00 WIB, karena reset harian menghapus hasil latihan.

## Data alur utama

| Isian | Nilai |
|---|---|
| Judul PR | Monitor tim data |
| Tanggal dibutuhkan | Sekitar 4 minggu dari hari ini |
| Item rencana | Monitor dan periferal |
| Barang | Monitor 24 inci, 3 unit, estimasi Rp2.100.000 per unit |
| Penawaran | PT Fiktif Solusi Komputer, Rp6.000.000 |
| Harga di PO | Rp2.000.000 per unit, ditambah PPN |
| Total PO dan invoice | Rp6.660.000 |

Nilainya di bawah Rp10 juta, sehingga sistem memilih pembelian langsung. Nomor dokumen mengikuti tanggal reset, jadi cari dokumen lewat judulnya.

## Skenario

| Menit | Jendela | Lakukan | Sampaikan |
|---|---|---|---|
| 0-2 | 1 Manager | Buka **Dasbor**. Bila peragaan dilakukan di awal tahun, pilih tahun sebelumnya. Klik satu angka untuk membuka laporannya | Semua yang perlu ditindak ada di satu layar, dan setiap angka dapat ditelusuri |
| 2-4 | 2 Requester | **Purchase Requisition > buat baru**, isi sesuai tabel di atas, **Buat**, lalu **Ajukan** | Anggaran diperiksa saat pengajuan |
| 4-5 | 3 Head | **Persetujuan**, buka PR, **Setujui** | Penyetuju dipilih dari matriks. Pembuat tidak dapat menyetujui PR-nya sendiri |
| 5-8 | 4 Officer | Buka PR. **Catat penawaran** dan unggah PDF. **Buat PO**: pilih vendor, syarat bayar 14 hari, jadwal dan alamat kirim, PPN, harga Rp2.000.000. **Buat**, lalu **Ajukan** | Data PR tidak diketik ulang. Metode pembelian dipilih dari nilainya |
| 8-9 | 1 Manager, lalu 4 Officer | Manager: **Setujui**. Officer: **Kirim ke vendor** | Vendor baru melihat PO setelah disetujui dan dikirim |
| 9-10 | 5 Vendor | Buka PO, **Konfirmasi PO** | Vendor bekerja di portalnya sendiri dan hanya melihat datanya |
| 10-12 | 6 Warehouse | Buka PO, **Catat penerimaan** (jumlah sudah terisi, isi nomor surat jalan), **Buat**, **Catat pemeriksaan**, **Sahkan** | Hanya barang yang baik dan sudah disahkan yang dapat ditagih |
| 12-14 | 5 Vendor | Buka PO, **Buat invoice**. Isi nomor, tanggal, nomor faktur pajak, dan unggah kedua berkas. **Buat**, lalu **Ajukan** | Jumlah dan harga berasal dari PO dan penerimaan |
| 14-16 | 7 Finance | Buka invoice, **Mulai verifikasi**, **Ajukan persetujuan**, **Setujui**, **Catat pembayaran** dengan nomor referensi dan bukti | Invoice dicocokkan dengan PO dan penerimaan. Setelah lunas, PO tertutup sendiri |
| 16-18 | 4 Officer | Buka RFQ "Kertas dan tinta semester pertama", lalu RFQ "Monitor ruang operasi" dan pilih **Buka penawaran** | Pada RFQ pertama hanya jumlah penawaran yang terlihat. Harga baru muncul setelah batas waktu lewat dan penawaran dibuka |
| 18-19 | 7 Finance | Buka **Invoice**, pilih yang berstatus **Tidak cocok** dari CV Fiktif Mebel Rapi | Vendor menagih 10 unit, padahal yang dapat ditagih 8. Sistem menunjukkan selisihnya |
| 19-20 | 4 Officer | Buka PO monitor tadi, perlihatkan status **Ditutup** dan linimasanya | Satu pembelian terekam lengkap, dari PR sampai pembayaran |

## Bila waktu tersisa atau ada pertanyaan

| Pertanyaan | Tunjukkan |
|---|---|
| Bagaimana memilih pemenang? | Manager, RFQ "Switch jaringan gudang": nilai teknis dan harga, serta pemenang yang menunggu persetujuan |
| Apakah mendukung tender? | Officer, **Tender**. Ada contoh di setiap tahap |
| Bagaimana bila barang ditolak atau diretur? | Warehouse, **Penerimaan** |
| Siapa mengubah apa? | `auditor@demo.test`, **Audit trail** |
| Dapat disesuaikan untuk kami? | `admin@demo.test`, **Konfigurasi**: matriks persetujuan, modul, format nomor, dan identitas |

Super Administrator sengaja tidak dapat membuka transaksi pengadaan.

## Bila ada kendala

| Kendala | Lakukan |
|---|---|
| Satu langkah alur utama gagal | Lanjutkan dengan dokumen contoh pada tahap yang sama. Setiap daftar punya contohnya |
| "Buka penawaran" tidak ada | RFQ itu sudah dibuka saat latihan. Tunjukkan perbandingan harganya, atau lakukan reset sebelum acara |
| Penonton bertanya soal email | Email dimatikan di mode peragaan. Tunjukkan notifikasi di ikon lonceng |
| Aplikasi menampilkan pesan pemeliharaan | Reset sedang berjalan. Tunggu sampai selesai |

Tarif pajak, batas nominal, dan matriks persetujuan di peragaan hanya contoh. Jangan dijanjikan sebagai nilai final.
