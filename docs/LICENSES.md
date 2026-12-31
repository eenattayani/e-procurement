# Lisensi dependensi

Diperiksa 01-01-2027 dari `composer.lock` (174 paket) dan `package-lock.json` (77 paket). Perbarui setiap kali dependensi berubah.

## Dependensi langsung

| Paket | Versi | Lisensi |
|---|---|---|
| bacon/bacon-qr-code | 3.1.1 | BSD-2-Clause |
| barryvdh/laravel-dompdf | 3.1.2 | MIT |
| filament/filament | 5.12.7 | MIT |
| laravel/framework | 13.50.0 | MIT |
| laravel/sanctum | 4.5.0 | MIT |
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

## Image server

Dijalankan sebagai program terpisah oleh Docker dan tidak menjadi bagian dari kode aplikasi.

| Image | Lisensi | Keterangan |
|---|---|---|
| php:8.4-fpm-bookworm, dengan ekstensi redis | PHP-3.01 | Permisif |
| nginx:1.28-alpine | BSD-2-Clause | |
| valkey/valkey:8-alpine | BSD-3-Clause | Pengganti Redis, lihat K-168 |
| mysql:8.4 | GPL-2.0 | Server database terpisah, tidak dimodifikasi dan tidak ditautkan ke aplikasi |
| rclone/rclone:1 | MIT | Hanya di container backup |
| composer:2, node:22 | MIT | Hanya saat build |

## Font

| Font | Lisensi | Dipakai di |
|---|---|---|
| Inter, bawaan Filament | OFL-1.1 | Antarmuka. Boleh dipakai dan disertakan, tetapi tidak boleh dijual sebagai font tersendiri (K-172) |
| DejaVu, bawaan dompdf | Bitstream Vera dan domain publik | PDF |

## Daftar lengkap

Dibuat dari berkas lock. Paket bertanda (dev) tidak ikut dalam image production.

### Composer

| Lisensi | Paket |
|---|---|
| Apache-2.0 | phpoption/phpoption 1.10.0 |
| BSD-2-Clause | bacon/bacon-qr-code 3.1.1, dasprid/enum 1.0.7 |
| BSD-3-Clause | hamcrest/hamcrest-php 3.0.0 (dev), league/commonmark 2.13.0, league/config 1.2.0, mockery/mockery 1.6.15 (dev), nikic/php-parser 5.10.0, phar-io/manifest 2.0.4 (dev), phar-io/version 3.2.1 (dev), phpunit/php-code-coverage 14.7.3 (dev), phpunit/php-file-iterator 7.0.2 (dev), phpunit/php-invoker 7.0.0 (dev), phpunit/php-text-template 6.0.1 (dev), phpunit/php-timer 9.0.0 (dev), phpunit/phpunit 13.4.7 (dev), scrivo/highlight.php 9.18.1.10, sebastian/cli-parser 5.0.1 (dev), sebastian/comparator 8.4.1 (dev), sebastian/complexity 6.0.1 (dev), sebastian/diff 9.0.2 (dev), sebastian/environment 9.3.3 (dev), sebastian/exporter 8.2.1 (dev), sebastian/file-filter 1.0.0 (dev), sebastian/git-state 1.1.0 (dev), sebastian/global-state 9.0.3 (dev), sebastian/lines-of-code 5.0.2 (dev), sebastian/object-enumerator 8.1.0 (dev), sebastian/object-reflector 6.1.0 (dev), sebastian/recursion-context 8.0.1 (dev), sebastian/type 7.0.2 (dev), sebastian/version 7.1.0 (dev), tijsverkoyen/css-to-inline-styles 2.4.0, vlucas/phpdotenv 5.8.1 |
| BSD-3-Clause atau GPL-2.0-only atau GPL-3.0-only | nette/php-generator 4.2.7, nette/schema 1.4.0, nette/utils 4.1.7 |
| LGPL-2.1 | dompdf/dompdf 3.1.6 |
| LGPL-2.1-or-later | dompdf/php-font-lib 1.0.2 |
| LGPL-3.0-or-later | dompdf/php-svg-lib 1.0.2 |
| MIT | anourvalar/eloquent-serialize 1.3.13, barryvdh/laravel-dompdf 3.1.2, blade-ui-kit/blade-heroicons 2.7.0, blade-ui-kit/blade-icons 1.11.0, brianium/paratest 7.29.0 (dev), brick/math 1.0.0, carbonphp/carbon-doctrine-types 3.2.1, chillerlan/php-settings-container 3.3.0, composer/class-map-generator 1.9.2, composer/pcre 3.4.0, danharrin/date-format-converter 0.3.1, danharrin/livewire-rate-limiting 2.3.0, dflydev/dot-access-data 3.0.3, doctrine/deprecations 1.2.0 (dev), doctrine/inflector 2.1.1, doctrine/lexer 3.0.3, dragonmantank/cron-expression 3.6.1, egulias/email-validator 4.0.7, fakerphp/faker 1.24.1 (dev), fidry/cpu-core-counter 1.5.0 (dev), filament/actions 5.12.7, filament/filament 5.12.7, filament/forms 5.12.7, filament/infolists 5.12.7, filament/notifications 5.12.7, filament/query-builder 5.12.7, filament/schemas 5.12.7, filament/support 5.12.7, filament/tables 5.12.7, filament/widgets 5.12.7, filp/whoops 2.19.5 (dev), fruitcake/php-cors 1.4.0, graham-campbell/result-type 1.2.0, guzzlehttp/guzzle 8.9.1, guzzlehttp/promises 3.3.0, guzzlehttp/psr7 3.8.0, guzzlehttp/uri-template 2.0.1, iamcal/sql-parser 0.7 (dev), jean85/pretty-package-versions 2.1.1 (dev), kirschbaum-development/eloquent-power-joins 4.4.1, larastan/larastan 3.16.0 (dev), laravel/framework 13.50.0, laravel/pint 1.33.0 (dev), laravel/prompts 0.3.29, laravel/sanctum 4.5.0, laravel/serializable-closure 2.2.0, laravel/tinker 3.2.0, league/csv 9.31.1, league/flysystem 3.36.0, league/flysystem-local 3.35.3, league/mime-type-detection 1.17.0, league/uri 7.10.1, league/uri-components 7.10.1, league/uri-interfaces 7.10.1, livewire/livewire 4.4.14, masterminds/html5 2.15.1, monolog/monolog 3.14.0, myclabs/deep-copy 1.14.0 (dev), nesbot/carbon 3.17.0, nunomaduro/collision 8.10.0 (dev), nunomaduro/termwind 2.4.1, openspout/openspout 4.33.3, paragonie/constant_time_encoding 3.1.5, pestphp/pest 5.5.0 (dev), pestphp/pest-plugin 5.0.0 (dev), pestphp/pest-plugin-arch 5.0.0 (dev), pestphp/pest-plugin-laravel 5.0.1 (dev), pestphp/pest-plugin-livewire 5.0.0 (dev), pestphp/pest-plugin-mutate 5.0.2 (dev), pestphp/pest-plugin-profanity 5.0.3 (dev), phpdocumentor/reflection-common 2.2.1 (dev), phpdocumentor/reflection-docblock 6.0.3 (dev), phpdocumentor/type-resolver 2.1.1 (dev), phpstan/phpdoc-parser 2.6.1 (dev), phpstan/phpstan 2.4.1 (dev), pragmarx/google2fa 9.1.0, pragmarx/google2fa-qrcode 4.0.0, psr/clock 1.0.0, psr/container 2.0.2, psr/event-dispatcher 1.0.0, psr/http-client 1.0.3, psr/http-factory 1.1.0, psr/http-message 2.0, psr/log 3.0.2, psr/simple-cache 3.0.0, psy/psysh 0.12.24, ramsey/collection 2.1.1, ramsey/uuid 4.10.0, ryangjchandler/blade-capture-directive 1.1.1, sabberworm/php-css-parser 9.5.0, spatie/invade 2.2.0, spatie/laravel-activitylog 5.1.9, spatie/laravel-package-tools 1.93.3, spatie/laravel-permission 8.6.7, spatie/shiki-php 2.4.0, staabm/side-effects-detector 1.0.6 (dev), symfony/clock 8.2.3, symfony/console 8.2.3, symfony/css-selector 8.2.3, symfony/deprecation-contracts 3.8.1, symfony/error-handler 8.2.3, symfony/event-dispatcher 8.2.1, symfony/event-dispatcher-contracts 3.8.1, symfony/finder 8.2.3, symfony/html-sanitizer 8.2.3, symfony/http-foundation 8.2.3, symfony/http-kernel 8.2.3, symfony/mailer 8.2.3, symfony/mime 8.2.3, symfony/polyfill-ctype 1.37.0, symfony/polyfill-deepclone 1.44.1, symfony/polyfill-intl-grapheme 1.44.1, symfony/polyfill-intl-idn 1.43.0, symfony/polyfill-intl-normalizer 1.43.0, symfony/polyfill-mbstring 1.44.1, symfony/polyfill-php80 1.43.0, symfony/polyfill-php82 1.43.0, symfony/polyfill-php84 1.43.0, symfony/polyfill-php85 1.44.0, symfony/polyfill-php86 1.44.1, symfony/polyfill-time 1.42.0, symfony/process 8.2.3, symfony/routing 8.2.3, symfony/service-contracts 3.8.1, symfony/string 8.2.3, symfony/translation 8.2.3, symfony/translation-contracts 3.8.1, symfony/uid 8.2.3, symfony/var-dumper 8.2.3, ta-tikoma/phpunit-architecture-test 0.8.7 (dev), ueberdosis/tiptap-php 2.2.1, voku/portable-ascii 2.1.2, webmozart/assert 2.6.0 (dev) |
| MIT atau Apache-2.0 | chillerlan/php-qrcode 5.0.5 |

### npm (hanya saat build)

| Lisensi | Paket |
|---|---|
| 0BSD | tslib 2.8.1 |
| Apache-2.0 | detect-libc 2.1.2 |
| BSD-3-Clause | source-map-js 1.3.0 |
| BlueOak-1.0.0 | graceful-fs 4.2.12 |
| ISC | picocolors 1.1.1 |
| MIT | @emnapi/core 1.11.3, @emnapi/runtime 1.11.3, @emnapi/wasi-threads 1.2.3, @jridgewell/gen-mapping 0.3.13, @jridgewell/remapping 2.3.5, @jridgewell/resolve-uri 3.1.3, @jridgewell/sourcemap-codec 1.6.0, @jridgewell/trace-mapping 0.3.31, @napi-rs/wasm-runtime 1.2.2, @oxc-project/types 0.164.0, @rolldown/binding-android-arm-eabi 1.6.0, @rolldown/binding-android-arm64 1.6.0, @rolldown/binding-darwin-arm64 1.6.0, @rolldown/binding-darwin-x64 1.6.0, @rolldown/binding-freebsd-x64 1.6.0, @rolldown/binding-linux-arm-gnueabihf 1.6.0, @rolldown/binding-linux-arm64-gnu 1.6.0, @rolldown/binding-linux-arm64-musl 1.6.0, @rolldown/binding-linux-ppc64-gnu 1.6.0, @rolldown/binding-linux-s390x-gnu 1.6.0, @rolldown/binding-linux-x64-gnu 1.6.0, @rolldown/binding-linux-x64-musl 1.6.0, @rolldown/binding-openharmony-arm64 1.6.0, @rolldown/binding-wasm32-wasi 1.6.0, @rolldown/binding-win32-arm64-msvc 1.6.0, @rolldown/binding-win32-x64-msvc 1.6.0, @rolldown/pluginutils 1.1.2, @tailwindcss/node 4.3.5, @tailwindcss/oxide 4.3.5, @tailwindcss/oxide-android-arm64 4.3.5, @tailwindcss/oxide-darwin-arm64 4.3.5, @tailwindcss/oxide-darwin-x64 4.3.5, @tailwindcss/oxide-freebsd-x64 4.3.5, @tailwindcss/oxide-linux-arm-gnueabihf 4.3.5, @tailwindcss/oxide-linux-arm64-gnu 4.3.5, @tailwindcss/oxide-linux-arm64-musl 4.3.5, @tailwindcss/oxide-linux-x64-gnu 4.3.5, @tailwindcss/oxide-linux-x64-musl 4.3.5, @tailwindcss/oxide-wasm32-wasi 4.3.5, @tailwindcss/oxide-win32-arm64-msvc 4.3.5, @tailwindcss/oxide-win32-x64-msvc 4.3.5, @tailwindcss/vite 4.3.5, @tybys/wasm-util 0.10.3, enhanced-resolve 5.27.3, fdir 6.5.0, fsevents 2.3.3, jiti 2.7.0, laravel-vite-plugin 3.2.2, magic-string 1.5.4, nanoid 3.3.20, napi-windows-process-start-time 0.1.0, picomatch 2.3.2, picomatch 4.0.7, postcss 8.5.35, rolldown 1.6.0, tailwindcss 4.3.5, tapable 2.3.6, tinyglobby 0.2.17, vite 8.4.6, vite-plugin-full-reload 1.2.0 |
| MPL-2.0 | lightningcss 1.33.0, lightningcss-android-arm64 1.33.0, lightningcss-darwin-arm64 1.33.0, lightningcss-darwin-x64 1.33.0, lightningcss-freebsd-x64 1.33.0, lightningcss-linux-arm-gnueabihf 1.33.0, lightningcss-linux-arm64-gnu 1.33.0, lightningcss-linux-arm64-musl 1.33.0, lightningcss-linux-x64-gnu 1.33.0, lightningcss-linux-x64-musl 1.33.0, lightningcss-win32-arm64-msvc 1.33.0, lightningcss-win32-x64-msvc 1.33.0 |
