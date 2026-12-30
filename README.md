# E-Procurement

Produk e-procurement untuk perusahaan swasta. Satu basis kode, satu instalasi dan database per klien.

- Ruang lingkup: [docs/PRD.md](docs/PRD.md)
- Rancangan: [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md)
- Status: [docs/PROGRESS.md](docs/PROGRESS.md)
- Keputusan: [docs/DECISIONS.md](docs/DECISIONS.md)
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
php artisan app:create-admin
npm run build
php artisan serve
php artisan queue:work      # terminal terpisah, untuk email dan notifikasi
```

Panel internal ada di `/admin` dan portal vendor di `/vendor`. Super Administrator wajib mengaktifkan 2FA saat pertama masuk.

Selama `MAIL_MAILER=log`, email ditulis ke `storage/logs/laravel.log`.

## Test

Test memakai database MySQL terpisah, `eprocurement_test`.

```bash
php artisan test
php artisan test --parallel --processes=4
vendor/bin/phpstan analyse --memory-limit=1G
vendor/bin/pint --test
```

## Penting

`APP_KEY` mengenkripsi 2FA, kata sandi SMTP, dan nantinya penawaran tersegel. Cadangkan terpisah dari database. Data tersebut tidak dapat dibuka bila kunci hilang.
