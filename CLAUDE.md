# Aturan Proyek E-Procurement

Baca `docs/PRD.md` (ruang lingkup dan aturan bisnis) dan `docs/PROGRESS.md` (status terakhir) sebelum bekerja. Jawab dan tulis dokumentasi dalam bahasa Indonesia. Nama kelas, tabel, dan variabel dalam bahasa Inggris.

## Stack

| Bagian | Pilihan |
|---|---|
| Bahasa/framework | PHP 8.4 (minimal 8.3), Laravel 13 |
| UI | Filament 5, Livewire 4, Tailwind 4 |
| Database | MySQL 8.4 (InnoDB) untuk development, test, dan production |
| Antrean/cache | Redis di production, driver database boleh di lokal |
| Hak akses | spatie/laravel-permission + Laravel Policy |
| Audit | spatie/laravel-activitylog |
| API | Laravel Sanctum |
| PDF / Excel | barryvdh/laravel-dompdf / maatwebsite/excel atau exporter bawaan Filament |
| Test/kualitas | Pest, Larastan, Pint |
| Deploy | Docker Compose: nginx, php-fpm, worker, scheduler, mysql, redis |

- Periksa kompatibilitas dan versi stabil lewat Composer sebelum memasang. Jangan mengarang nama paket atau method; baca dokumentasi atau kode di `vendor/`.
- Kode sumber diserahkan ke klien: hanya pakai dependensi berlisensi permisif (MIT, BSD, Apache-2.0). Lisensi LGPL boleh untuk pustaka yang tidak dimodifikasi dan harus dicatat. Dilarang memakai template atau plugin berbayar. Catat semuanya di `docs/LICENSES.md`.

## Arsitektur

- Monolit modular: `app/Domain/<Modul>/{Models,Enums,Actions,Policies,Events}`. UI di `app/Filament/{Admin,Vendor}`.
- Dua panel: `/admin` untuk internal dan `/vendor` untuk vendor, dengan guard dan tabel akun terpisah.
- Logika bisnis ada di Action/Service, bukan di Resource Filament, controller, atau model observer tersembunyi. UI, API, dan seeder memakai Action yang sama.
- Status memakai PHP Enum dan hanya berubah lewat Action transisi.
- Operasi yang menyentuh anggaran, nomor dokumen, jumlah sisa, atau approval wajib memakai transaksi database dan `lockForUpdate`.
- Uang memakai DECIMAL dan BCMath atau pustaka uang. Dilarang memakai float.
- Beri foreign key, unique constraint, dan indeks untuk kolom filter.

## Produk untuk banyak klien

- Satu basis kode, satu instalasi dan database per klien. Jangan membuat multi-tenant.
- Ikuti PRD bagian 9. Nilai yang berbeda antar klien berasal dari pengaturan bertipe dengan default, bukan ditulis di kode.
- Dilarang menulis nama atau kondisi klien di kode inti. Kode khusus hanya di `app/Extensions/<Klien>`.
- Periksa status modul opsional di server (route, Action, API, jadwal), bukan hanya di menu.

## Keamanan

- Setiap model bisnis punya Policy. Menyembunyikan tombol bukan otorisasi.
- Query panel vendor selalu dibatasi ke vendor yang login.
- File bisnis ada di disk privat dan diunduh lewat route berotorisasi.
- Ikuti aturan penawaran tersegel di PRD 4.6 dan pemisahan wewenang di PRD 2.
- Rahasia hanya ada di `.env`. Jangan commit kredensial, dan sediakan `.env.example`.

## Kualitas

Perintah wajib lulus sebelum fase dinyatakan selesai:

```bash
php artisan migrate:fresh --seed   # hanya database lokal/test
php artisan test
vendor/bin/phpstan analyse
vendor/bin/pint --test
npm run build
composer audit
```

- Setiap aturan bisnis punya test, termasuk jalur gagal dan akses tanpa izin.
- Jangan menghapus, melewati, atau melemahkan test agar lulus. Perbaiki penyebabnya.
- Jangan meninggalkan TODO, tombol kosong, atau data palsu di layar lalu menyebut fitur selesai.
- Periksa N+1 di halaman daftar dan laporan.

## Tampilan

- Antarmuka bahasa Indonesia, rapi untuk pengguna kantor, dan responsif.
- Status memakai badge berwarna dengan teks. Halaman detail punya linimasa.
- Ada keadaan kosong, pesan galat yang jelas, dan konfirmasi untuk aksi penting.
- Nama perusahaan, logo, dan warna utama diatur dari menu pengaturan.

## Cara kerja

- Kerjakan mandiri di dalam satu fase. Untuk keraguan kecil, ikuti default PRD dan catat di `docs/DECISIONS.md`.
- Commit kecil per fitur dengan pesan jelas. Perbarui `docs/PROGRESS.md` di akhir setiap fitur.
- Berhenti dan tanya hanya bila: PRD saling bertentangan pada hal yang mengubah skema besar, perlu biaya/kredensial, atau aksi menyentuh server/data di luar proyek lokal.
- Jangan pernah menjalankan `migrate:fresh`, reset, atau penghapusan data pada database non-lokal. Jangan push atau deploy tanpa izin.
