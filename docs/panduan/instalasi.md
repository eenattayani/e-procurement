# Panduan instalasi dan operasional server

Untuk pengelola server. Setiap klien memakai satu instalasi dan satu database.

## Kebutuhan

| Bagian | Minimal |
|---|---|
| Server | Linux 64-bit, 4 CPU, 8 GB RAM, 100 GB disk untuk 200 pengguna internal dan 1.000 vendor |
| Perangkat lunak | Docker Engine 24 atau lebih baru dengan plugin Compose |
| Jaringan | Nama domain, port 80 dan 443 (atau proxy HTTPS yang sudah ada), akses keluar ke SMTP |
| Penyimpanan luar | Folder jaringan, SFTP, atau penyimpanan S3 untuk cadangan |

Hanya container `web` yang membuka port. Database dan Redis tidak dapat dihubungi dari luar.

## Memasang

Semua perintah dijalankan dari folder `deploy/docker`.

1. Salin dan isi pengaturan.

   ```bash
   cp .env.example .env
   chmod 600 .env
   ```

   Isi `APP_URL`, `SERVER_NAME`, dan semua kata sandi. Contoh membuat kata sandi acak: `openssl rand -hex 24`.

2. Pilih cara HTTPS.

   | `WEB_MODE` | Kapan dipakai | Yang diisi |
   |---|---|---|
   | `https` | Server ini langsung menerima pengunjung | `certs/fullchain.pem` dan `certs/privkey.pem` |
   | `proxy` | Sudah ada proxy atau load balancer HTTPS | `TRUSTED_PROXIES` dengan alamat IP proxy, `HTTP_PORT=127.0.0.1:8080`, `HTTPS_PORT=127.0.0.1:8443` |

   Proxy harus meneruskan header `Host`, `X-Forwarded-For`, dan `X-Forwarded-Proto`. Bila proxy ada di mesin lain, ganti `127.0.0.1` dengan alamat jaringan dalam server ini.

3. Bangun image dan buat kunci enkripsi.

   ```bash
   docker compose build
   docker compose run --rm --no-deps app php artisan key:generate --show
   ```

   Salin hasilnya ke `APP_KEY` di `.env`, dan simpan juga di pengelola kata sandi di luar server ini. **Bila kunci ini hilang, 2FA, nomor rekening, kata sandi SMTP, dan penawaran tersegel tidak dapat dibuka lagi.**

4. Isi `INSTALL_TOKEN` dengan kode acak, siapkan database, lalu jalankan semuanya.

   ```bash
   docker compose run --rm app php artisan app:update
   docker compose up -d
   docker compose ps      # semua harus "running", dan "healthy" bila punya pemeriksaan
   ```

5. Buka `https://<domain>/install`, masukkan kodenya, lalu ikuti wizard. Setelah selesai, wizard terkunci permanen. Kosongkan `INSTALL_TOKEN` dan jalankan `docker compose up -d`.
6. Atur [backup](#backup), lalu lakukan uji restore sebelum data sebenarnya masuk.
7. Lanjutkan ke [panduan administrator](admin.md).

Beberapa instalasi di satu server memerlukan salinan folder kode, `INSTANCE`, dan port yang berbeda.

### Tanpa Docker

Pasang PHP 8.4, MySQL 8.4, Redis, nginx, Node 22, dan Composer sesuai [README](../../README.md). Yang harus sama dengan versi Docker:

- Jadikan `deploy/docker/nginx/app.conf` dan `deploy/docker/php/app.ini` sebagai acuan. Akar web adalah folder `public`, bukan folder proyek.
- `.env` memakai `APP_ENV=production`, `APP_DEBUG=false`, dan `SESSION_SECURE_COOKIE=true`.
- Worker dijaga tetap hidup oleh systemd atau Supervisor: `php -d memory_limit=1G artisan queue:work --timeout=600 --max-time=3600 --memory=768`.
- Cron setiap menit: `php artisan schedule:run`. Cron harian: `deploy/backup/backup.sh`.
- MySQL memakai `log_bin_trust_function_creators=1` bila binary log aktif.

## Backup

Container `backup` berjalan setiap hari pada `BACKUP_AT` (UTC). Isinya database dan seluruh berkas, dienkripsi dengan AES-256, dibuka ulang untuk memastikan utuh, lalu disalin ke luar server. Cadangan yang lebih lama dari `BACKUP_KEEP_DAYS` (30 hari) dihapus di kedua tempat, dan hanya setelah cadangan baru terbukti utuh.

| Variabel | Isi |
|---|---|
| `BACKUP_PASSPHRASE` | Minimal 20 karakter. Simpan di luar server. Tanpa ini cadangan tidak dapat dibuka |
| `BACKUP_REMOTE` | `/offsite` untuk folder jaringan, atau tujuan rclone seperti `kantor:backup-eprocurement` |
| `BACKUP_OFFSITE_DIR` | Lokasi mount folder jaringan di server, misalnya `/mnt/nas/eprocurement` |
| `BACKUP_AT`, `BACKUP_KEEP_DAYS` | Jam dalam UTC dan lama simpan |

**Folder jaringan.** Buat berkas kosong `.tujuan-backup` di dalamnya, satu kali. Bila folder jaringan terlepas, berkas itu ikut hilang dan backup dilaporkan gagal, bukan diam-diam tersimpan di server yang sama.

**S3, SFTP, atau lainnya.** Buat konfigurasinya dengan `docker compose run --rm backup rclone config`.

Coba sekarang:

```bash
docker compose exec backup /opt/backup/backup.sh
```

Hasilnya tampil di **Pengawasan > Status backup**. Setiap pukul 09.00 WIB aplikasi memberi tahu administrator bila backup terakhir gagal, lebih lama dari 26 jam, atau hanya ada di server ini.

`APP_KEY`, `BACKUP_PASSPHRASE`, dan `.env` sengaja tidak ikut cadangan. Simpan ketiganya di tempat terpisah.

## Restore

Restore hanya dilakukan di server, tidak ada tombolnya di aplikasi.

Di server baru, pasang sampai langkah 3 dengan `APP_KEY` dan `BACKUP_PASSPHRASE` yang **lama**, dan versi aplikasi yang sama atau lebih baru dari `manifest.txt` di folder cadangan.

```bash
docker compose up -d mysql redis backup
docker compose exec backup ls /backup                                  # atau /offsite
docker compose exec backup /opt/backup/restore.sh /backup/<folder>
docker compose run --rm app php artisan app:update                     # bila versi aplikasinya lebih baru
docker compose run --rm app php artisan backup:verify-restore
docker compose up -d
```

Cadangan di rclone diunduh dulu: `docker compose exec backup rclone copy <tujuan>/<folder> /backup/<folder>`.

Untuk menimpa instalasi yang berjalan:

```bash
docker compose exec app php artisan down
docker compose stop worker scheduler
docker compose exec backup /opt/backup/restore.sh --replace /backup/<folder>
docker compose run --rm app php artisan backup:verify-restore
docker compose exec redis sh -c 'REDISCLI_AUTH=$REDIS_PASSWORD valkey-cli flushall'
docker compose up -d
docker compose exec app php artisan up
```

Isi lama tidak langsung dibuang. Database lama disimpan di `/backup/sebelum-restore-*.sql.gz.enc` dan berkas lama di folder `.sebelum-restore-*`. Hapus manual setelah hasilnya diterima. `flushall` mengosongkan cache dan antrean lama, sehingga semua pengguna perlu masuk lagi.

`backup:verify-restore` tidak mengubah data. Yang diperiksa: struktur database, trigger pelindung audit dan anggaran, kecocokan `APP_KEY`, keutuhan setiap berkas, saldo anggaran, dan waktu data terakhir. Pemulihan baru boleh dipakai bila semuanya lulus.

### Uji restore

Lakukan setelah instalasi, lalu minimal setiap 3 bulan, di komputer atau server lain. Catat hasilnya.

| Tanggal | Cadangan | Lama proses | Hasil `backup:verify-restore` | Pelaksana |
|---|---|---|---|---|
| 31-12-2026 | Data demo, 47 PO dan 404 berkas, 117 MB | 17 detik | Lulus semua, setelah migrasi versi baru | Tim pengembang, tanpa Docker (Windows, MySQL 8.4) |

Uji yang sama juga memastikan kata sandi salah, cadangan rusak, dan tujuan yang tidak kosong ditolak sebelum ada data yang berubah.

## Memperbarui versi

Baca "Langkah pembaruan" di [CHANGELOG](../../CHANGELOG.md) lebih dulu.

```bash
docker compose exec backup /opt/backup/backup.sh   # harus berakhir dengan "Selesai"
# pasang kode versi baru, lalu:
docker compose build
docker compose exec app php artisan down
docker compose run --rm app php artisan app:update
docker compose up -d
docker compose exec app php artisan up
```

Kembali ke versi lama berarti memasang kode lama dan memulihkan cadangan. `app:update` menolak kode yang lebih lama daripada database.

## Pemeriksaan rutin dan masalah umum

| Gejala | Periksa |
|---|---|
| Halaman tidak terbuka | `docker compose ps`, lalu `docker compose logs --tail=100 web app` |
| Jawaban 400 | Alamat yang dibuka tidak sama dengan `APP_URL` |
| Koneksi langsung ditutup | `SERVER_NAME` tidak sama dengan domain yang dibuka |
| Email atau ekspor besar tidak selesai | `docker compose logs worker`, lalu `docker compose exec app php artisan queue:failed`. Coba lagi dengan `queue:retry all` |
| RFQ tidak tertutup, pengingat tidak datang | `docker compose logs scheduler`. Penawaran terlambat tetap ditolak walau jadwal mati |
| Alamat IP di log login selalu sama | `TRUSTED_PROXIES` belum berisi alamat proxy |
| Tidak dapat masuk terus-menerus lewat proxy | Proxy tidak meneruskan `X-Forwarded-Proto: https` |
| Unggahan ditolak | Batas di **Konfigurasi > Pengaturan** paling besar 20 MB, sesuai `php/app.ini` |

Perintah lain: `php artisan budget:reconcile` membandingkan saldo anggaran dengan mutasinya. Bila ada selisih, hubungi pengembang dan jangan memperbaiki database langsung.
