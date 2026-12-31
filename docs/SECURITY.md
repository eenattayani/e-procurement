# Panduan keamanan

Untuk administrator dan pengelola server.

## Yang harus dijaga

| Rahasia | Akibat bila bocor | Akibat bila hilang |
|---|---|---|
| `APP_KEY` | Bersama salinan database, semua data terenkripsi dapat dibuka | 2FA, nomor rekening, kata sandi SMTP, dan penawaran tersegel tidak dapat dibuka |
| `BACKUP_PASSPHRASE` | Cadangan dapat dibuka | Cadangan tidak dapat dibuka |
| Kata sandi database dan akses server | Semua data dapat dibaca dan diubah | Dapat dibuat ulang |
| Token API | Data sesuai cakupan token dapat dibaca atau ditulis | Buat token baru |

Simpan `APP_KEY` dan `BACKUP_PASSPHRASE` di pengelola kata sandi, terpisah dari server dan cadangannya.

## Batas teknis penawaran tersegel

Harga dan dokumen penawaran dienkripsi sampai waktu pembukaan. Tidak ada orang yang dapat membacanya lewat aplikasi, API, ekspor, log, atau notifikasi, termasuk Super Administrator.

**Orang yang memegang akses server sekaligus `APP_KEY` tetap dapat membukanya sebelum waktunya.** Aplikasi tidak dapat mencegah hal ini. Karena itu:

- Batasi akses server ke orang yang tidak ikut pengadaan, dan catat setiap aksesnya.
- Pisahkan pemegang `APP_KEY` dari pemegang cadangan database.
- Berkas yang sedang dipilih vendor di formulir, tetapi belum dikirim, tersimpan sementara tanpa enkripsi. Berkas itu dibersihkan otomatis setelah 24 jam.

## Yang sudah diterapkan

| Risiko OWASP | Perlindungan |
|---|---|
| Akses tidak sah | Setiap data diperiksa haknya di server. Panel internal dan vendor memakai akun terpisah. Data vendor lain menjawab 404 |
| Kegagalan kriptografi | HTTPS, sesi terenkripsi, kata sandi di-hash, nomor rekening dan 2FA terenkripsi |
| Injeksi | Isian selalu diperlakukan sebagai teks. Template tidak dapat menjalankan kode |
| Rancangan tidak aman | Pembuat dan penyunting tidak dapat menyetujui dokumennya sendiri, termasuk lewat delegasi. Penerima barang tidak dapat menyetujui invoicenya. Tender dibuka dua orang |
| Salah konfigurasi | Rincian galat disembunyikan, header keamanan dan Content-Security-Policy aktif, host lain ditolak |
| Komponen usang | `composer audit` dan `npm audit` dijalankan di setiap perubahan kode |
| Kegagalan autentikasi | 2FA wajib per peran, penguncian setelah percobaan gagal, sesi vendor dan internal terpisah |
| Kegagalan integritas | Berkas diperiksa dari isinya dan disimpan privat. Permintaan palsu dari situs lain ditolak |
| Pencatatan | Audit trail tidak dapat diubah atau dihapus, juga lewat database. Log login mencatat IP dan hasilnya |
| Permintaan dari server | Aplikasi tidak membuka alamat yang diberikan pengguna. Koneksi keluar hanya ke SMTP |

Content-Security-Policy masih mengizinkan skrip sebaris karena dibutuhkan Livewire dan Filament. Kebijakan ini mencegah kode dan data dikirim ke server lain, tetapi bukan satu-satunya pelindung terhadap skrip berbahaya.

Pengujian dilakukan tim pengembang lewat test otomatis. Uji penetrasi oleh pihak ketiga belum pernah dilakukan dan disarankan sebelum aplikasi dibuka ke internet.

## Pemeriksaan kredensial

Pada 01-01-2027 seluruh riwayat Git dipindai dengan gitleaks 8.28.0. Tidak ada kredensial sebenarnya yang tersimpan. Delapan temuan gitleaks adalah kata sandi dan kode contoh di berkas test. Nilai rahasia dari `.env` pengembangan juga dicari langsung dan tidak ditemukan.

Hanya `.env.example` yang boleh ada di repositori. `.env`, sertifikat, dan `rclone.conf` tidak boleh di-commit. Ulangi pemindaian sebelum kode diserahkan:

```bash
gitleaks git --redact --log-opts=--all .
```

Riwayat commit memuat nama dan email pengembang. Bila hal itu tidak diinginkan, serahkan arsip kode (`git archive`) tanpa riwayat.

## Yang dilakukan administrator

- Gunakan akun perorangan. Jangan berbagi akun, karena audit mencatat per akun.
- Pertahankan 2FA wajib untuk Super Administrator, Finance, dan para penyetuju.
- Nonaktifkan akun pada hari pegawai berhenti. Sesinya langsung terputus dan token APInya dicabut.
- Tinjau setiap bulan: **Log login**, **Audit trail**, **Peran dan izin**, dan **Token API** yang tidak lagi dipakai.
- Peran buatan sendiri dapat menggabungkan izin yang seharusnya terpisah. Larangan di dokumen yang sama tetap berlaku, tetapi pembagian tugas adalah keputusan perusahaan.

## Token API

- Token hanya dibuat pemilik akunnya, dengan memasukkan kata sandi. Token ditampilkan satu kali.
- Token bekerja dengan hak pemiliknya. Bila izin pemilik dikurangi, token ikut terbatas.
- Token selalu punya masa berlaku, paling lama sesuai pengaturan (awalnya 365 hari).
- **Mengganti kata sandi tidak mencabut token.** Ini disengaja agar integrasi tidak berhenti mendadak. Bila akun dicurigai bocor, cabut juga tokennya.
- Persetujuan dokumen dan penawaran vendor tidak tersedia lewat API.

## Bila terjadi insiden

1. Nonaktifkan akun yang dicurigai dan cabut tokennya. Bila perlu, hentikan akses dengan `php artisan down`.
2. Simpan bukti sebelum mengubah apa pun: ekspor audit trail dan log login, salin log container, dan buat satu cadangan.
3. Ganti kata sandi database, Redis, dan SMTP.
4. Bila `APP_KEY` bocor, buat kunci baru. Masukkan kunci lama ke `APP_PREVIOUS_KEYS` agar data lama tetap terbaca. Penawaran yang masih tersegel saat kebocoran harus dianggap terbuka, jadi pertimbangkan pengadaan ulang.
5. Bila data mungkin telah diubah, pulihkan cadangan dari sebelum kejadian dan bandingkan audit trail.
