#!/bin/sh
set -e

# Pengaturan server baru diketahui saat container berjalan, jadi cache dibuat di sini, bukan saat image dibangun.
php artisan optimize > /dev/null

exec "$@"
