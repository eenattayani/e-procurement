# E-Procurement

Produk e-procurement untuk perusahaan swasta. Satu basis kode, satu instalasi dan database per klien.

- Ruang lingkup: [docs/PRD.md](docs/PRD.md)
- Rancangan: [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md)
- Status: [docs/PROGRESS.md](docs/PROGRESS.md)
- Keputusan: [docs/DECISIONS.md](docs/DECISIONS.md)
- Panduan: [pemasangan server](docs/DEPLOYMENT.md), [backup dan restore](docs/BACKUP-RESTORE.md), [pengguna, vendor, dan administrator](docs/USER-GUIDE.md), [keamanan](docs/SECURITY.md)
- Klien baru dan peragaan: [checklist klien baru](docs/NEW-CLIENT.md), [skenario peragaan](docs/DEMO-SCRIPT.md)
- Kode khusus klien: [docs/EXTENSIONS.md](docs/EXTENSIONS.md)
- Perubahan tiap versi: [CHANGELOG.md](CHANGELOG.md)
- Lisensi dependensi: [docs/LICENSES.md](docs/LICENSES.md)

## Kebutuhan

- PHP 8.4 dengan ekstensi `bcmath, curl, exif, fileinfo, gd, intl, mbstring, openssl, pdo_mysql, sodium, zip`
- Composer 2, Node 22.12 atau lebih baru, MySQL 8.4

Bila binary log MySQL aktif, `log_bin_trust_function_creators=1` dibutuhkan saat migrasi karena audit dijaga oleh trigger.

## Menjalankan di lokal

```bash
composer install
npm install
cp .env.example .env        # isi DB_PASSWORD
php artisan key:generate
php artisan migrate --seed  # hanya data referensi, tanpa akun
npm run build
php artisan serve
php artisan queue:work --timeout=600   # terminal terpisah, untuk email, notifikasi, dan ekspor besar
```

Lalu buat admin pertama lewat wizard instalasi (bagian berikutnya) atau `php artisan app:create-admin`.

Panel internal ada di `/admin` dan portal vendor di `/vendor`. Super Administrator wajib mengaktifkan 2FA saat pertama masuk.

Selama `MAIL_MAILER=log`, email ditulis ke `storage/logs/laravel.log`.

## Instalasi klien baru

Di server, pakai Docker Compose sesuai [DEPLOYMENT.md](docs/DEPLOYMENT.md). Langkah berikut berlaku untuk pemasangan tanpa Docker.

1. Siapkan aplikasi seperti di atas dengan database kosong. Jangan jalankan DemoSeeder.
2. Isi `INSTALL_TOKEN` di `.env` dengan kode acak: `php -r "echo bin2hex(random_bytes(16));"`. Bila konfigurasi di-cache, jalankan `php artisan config:clear`.
3. Buka `/install`, masukkan kodenya, lalu isi identitas, divisi, modul, matriks persetujuan, email, dan admin pertama. Setelah selesai halaman ini terkunci permanen, dan `INSTALL_TOKEN` dapat dikosongkan.
4. Bila sudah punya profil konfigurasi dari instalasi lain, terapkan di **Konfigurasi > Profil konfigurasi** sebelum data mulai masuk.
5. Isi data awal di **Master data > Impor data awal**. Urutannya: divisi, pengguna, barang dan jasa, vendor, anggaran. Super Administrator mengimpor tiga yang pertama, Procurement vendor, dan Finance anggaran. Worker antrean harus berjalan.

Kode yang sudah ada dianggap baris gagal, sehingga impor tidak menimpa data. Baris gagal dapat diunduh, diperbaiki, lalu diunggah lagi. Undangan akun dikirim lewat email, jadi atur dan uji SMTP sebelum mengimpor pengguna.

## Memperbarui versi

Baca "Langkah pembaruan" di [CHANGELOG.md](CHANGELOG.md), lalu cadangkan database, folder `storage/app`, dan `.env`.

```bash
php artisan down
# pasang kode versi baru
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan optimize:clear
php artisan app:update   # migrasi dan data referensi baru
php artisan up
```

`app:update` mempertahankan data dan pengaturan klien, dan menolak kode yang lebih lama daripada database. Untuk kembali ke versi lama, pulihkan cadangannya.

## Data demo

Isi `DEMO_PASSWORD` di `.env` (minimal 12 karakter dengan huruf besar, huruf kecil, dan angka), lalu jalankan pada database lokal yang baru:

```bash
php artisan migrate:fresh --seed          # menghapus seluruh isi database lokal
php artisan db:seed --class=DemoSeeder
```

Akun internal: `admin`, `requester`, `head`, `requester2`, `head2`, `officer`, `manager`, `committee1`, `committee2`, `finance`, `warehouse`, `legal1`, `legal2`, `management`, `auditor`, semuanya `@demo.test`. Akun vendor: `vendor01@demo.test` sampai `vendor15@demo.test`. Kata sandinya sama dengan `DEMO_PASSWORD`.

`requester` dan `head` berada di divisi Teknologi Informasi, sedangkan `requester2` dan `head2` di divisi Operasional.

Seeder demo hanya untuk database yang masih kosong. Isinya mencakup RFQ, tender, PO, kontrak, penerimaan, dan invoice di setiap tahap yang tersedia. Tender aktif, kontrak yang hampir berakhir, penerimaan yang menunggu pengesahan, dan invoice yang tidak cocok dapat langsung dicoba. Riwayat 12 bulan mengisi dashboard, laporan, dan penilaian vendor. Seeder berjalan sekitar 2 sampai 5 menit.

### Instalasi peragaan

Dengan `DEMO_MODE=true`:

- Banner "Data Demo" tampil di semua halaman.
- Email tidak pernah dikirim, apa pun pengaturan SMTP-nya.
- Kata sandi dan 2FA akun `@demo.test` tidak dapat diubah.
- `php artisan demo:reset` berjalan setiap hari pukul 02.00 WIB. Perintah ini **menghapus semua data dan berkas**, lalu mengisinya lagi. Aplikasi dalam mode pemeliharaan selama proses itu.

Reset ditolak bila mode demo mati atau database berisi akun yang tidak dibuat DemoSeeder. Jangan menyalakan `DEMO_MODE` di instalasi klien.

## Jadwal

`php artisan schedule:work` menjalankan semua jadwal di lokal. Perintahnya juga dapat dijalankan sendiri:

| Perintah | Kegunaan |
|---|---|
| `vendors:remind-documents` | Mengingatkan dokumen vendor yang akan kedaluwarsa |
| `vendors:update-blacklists` | Memulai dan mengakhiri blacklist sesuai tanggalnya |
| `sourcing:close-due` | Menutup RFQ dan tender yang melewati batas waktu, setiap menit. Penawaran terlambat tetap ditolak walau jadwal ini mati |
| `tenders:complete-due` | Menyelesaikan tender yang masa sanggahnya habis dan semua sanggahannya terjawab, setiap 10 menit |
| `contracts:expire` | Menandai kontrak yang melewati tanggal akhir |
| `contracts:remind` | Mengingatkan kontrak yang akan berakhir, default 90, 30, dan 7 hari sebelumnya |
| `approvals:remind` | Mengingatkan persetujuan yang lewat batas waktu |
| `budget:reconcile` | Membandingkan saldo anggaran dengan mutasinya. Selisih dilaporkan, tidak diperbaiki otomatis |
| `reports:prune-exports` | Menghapus hasil ekspor yang melewati masa simpan, default 7 hari |
| `backup:check` | Memberi tahu administrator bila backup gagal, terlambat, atau hanya ada di server ini. Hanya di production |
| `sanctum:prune-expired` | Menghapus token API 30 hari setelah kedaluwarsa |
| `demo:reset` | Mengembalikan data demo. Hanya berjalan bila `DEMO_MODE=true` |

## Test

Test memakai database MySQL terpisah, `eprocurement_test`.

```bash
php artisan test
php artisan test --parallel --processes=4 --max-batch-size=10   # disarankan, sekitar 10 menit. Batasnya mencegah worker kehabisan memori
TEST_REUSE_SCHEMA=1 php artisan test   # lebih cepat, memakai ulang skema bila migrasi tidak berubah
vendor/bin/phpstan analyse --memory-limit=1G
vendor/bin/pint --test
```

### Uji kinerja

Mengukur setiap halaman daftar, laporan, dan API dengan 10.000 PO, serta mencari query berulang. Salin database demo ke database baru bernama `eprocurement_test_load`, misalnya dengan [skrip restore](docs/BACKUP-RESTORE.md), lalu:

```bash
DB_DATABASE=eprocurement_test_load php tests/Load/fill.php      # sekitar 2 menit
DB_DATABASE=eprocurement_test_load php tests/Load/measure.php   # sekitar 1 menit, gagal bila ada halaman di atas 2 detik
```

## Penting

`APP_KEY` mengenkripsi 2FA, kata sandi SMTP, dan penawaran tersegel. Cadangkan terpisah dari database. Data tersebut tidak dapat dibuka bila kunci hilang. Sebaliknya, pemegang akses server dan `APP_KEY` dapat membuka penawaran sebelum waktunya, jadi batasi aksesnya. Rinciannya ada di [ARCHITECTURE bagian 8](docs/ARCHITECTURE.md#8-penyegelan-penawaran).
