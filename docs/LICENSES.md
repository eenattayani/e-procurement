# Lisensi dependensi

Diperiksa 31-12-2026 dari `composer.lock` (173 paket) dan `package-lock.json` (77 paket). Perbarui setiap kali dependensi berubah.

## Dependensi langsung

| Paket | Versi | Lisensi |
|---|---|---|
| bacon/bacon-qr-code | 3.1.1 | BSD-2-Clause |
| barryvdh/laravel-dompdf | 3.1.2 | MIT |
| filament/filament | 5.12.7 | MIT |
| laravel/framework | 13.50.0 | MIT |
| laravel/tinker | 3.2.0 | MIT |
| openspout/openspout | 4.33.3 | MIT |
| spatie/laravel-activitylog | 5.1.9 | MIT |
| spatie/laravel-permission | 8.6.7 | MIT |
| fakerphp/faker (dev) | 1.24.1 | MIT |
| larastan/larastan (dev) | 3.16.0 | MIT |
| laravel/pint (dev) | 1.33.0 | MIT |
| mockery/mockery (dev) | 1.6.15 | BSD-3-Clause |
| nunomaduro/collision (dev) | 8.10.0 | MIT |
| pestphp/pest (dev) | 5.5.0 | MIT |
| pestphp/pest-plugin-laravel (dev) | 5.0.1 | MIT |
| pestphp/pest-plugin-livewire (dev) | 5.0.0 | MIT |
| tailwindcss, @tailwindcss/vite (build) | 4.3.5 | MIT |
| vite (build) | 8.4.6 | MIT |
| laravel-vite-plugin (build) | 3.2.2 | MIT |

## Dependensi turunan

Paket Composer berlisensi MIT, BSD, atau Apache-2.0. Tiga paket menawarkan pilihan BSD-3-Clause atau GPL, dan yang dipakai adalah BSD-3-Clause.

Pengecualian Composer adalah pustaka PDF berlisensi LGPL. Ketiganya dipasang lewat Composer tanpa modifikasi, sehingga dapat diganti pengguna dengan versi lain:

| Paket | Versi | Lisensi |
|---|---|---|
| dompdf/dompdf | 3.1.6 | LGPL-2.1 |
| dompdf/php-font-lib | 1.0.2 | LGPL-2.1-or-later |
| dompdf/php-svg-lib | 1.0.2 | LGPL-3.0-or-later |

Paket npm hanya dipakai saat build dan tidak ikut dalam aplikasi yang berjalan. Pengecualian lisensinya:

| Paket | Lisensi | Keterangan |
|---|---|---|
| lightningcss 1.33.0 dan biner per platform | MPL-2.0 | Dependensi wajib Vite dan Tailwind. Tidak dimodifikasi. Lihat K-30 |
| graceful-fs 4.2.12 | BlueOak-1.0.0 | Permisif, setara MIT |

## Direncanakan

| Paket | Lisensi | Fase |
|---|---|---|
| laravel/sanctum, dedoc/scramble | MIT | 8 |
