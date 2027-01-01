# Pemasangan dan operasional server

Untuk pengelola server. Setiap klien memakai satu instalasi dan satu database. Urutan kerja dari kuesioner sampai go-live ada di [NEW-CLIENT.md](NEW-CLIENT.md).

## Spesifikasi server

| Bagian | Kebutuhan |
|---|---|
| Sistem operasi | Linux 64-bit yang masih mendapat pembaruan keamanan, misalnya Ubuntu 24.04 LTS |
| CPU dan RAM | 4 CPU dan 8 GB untuk 200 pengguna internal dan 1.000 vendor. Minimal 2 CPU dan 4 GB untuk peragaan |
| Disk | 100 GB SSD. Pantau pertumbuhannya, karena penggunaan terbesar adalah unggahan dan cadangan |
| Perangkat lunak | Docker Engine 24 atau lebih baru dengan plugin Compose |
| Jaringan masuk | Port 80 dan 443. Port 22 hanya dari alamat pengelola |
| Jaringan keluar | SMTP, tujuan backup, dan Docker Hub saat membangun image |
| Lainnya | Nama domain yang mengarah ke server, dan jam server yang tersinkron (NTP) |

Jam server menentukan batas waktu penawaran, jadi NTP wajib aktif. Kapasitas di atas adalah perkiraan. Uji dengan 50 pengguna bersamaan belum dilakukan.

Yang berjalan setelah dipasang:

| Container | Tugas |
|---|---|
| `web` | nginx, satu-satunya yang membuka port |
| `app` | Aplikasi (php-fpm) |
| `worker` | Email, notifikasi, impor, dan ekspor besar |
| `scheduler` | Penutupan RFQ, pengingat, dan pemeriksaan harian |
| `mysql`, `redis` | Database, serta cache, sesi, dan antrean. Tidak dapat dihubungi dari luar |
| `backup` | Backup harian terenkripsi |

## Instalasi

Pasang Docker Engine sesuai [petunjuk resminya](https://docs.docker.com/engine/install/), lalu letakkan kode aplikasi di server, misalnya di `/opt/eprocurement`. Semua perintah berikut dijalankan dari folder `deploy/docker` sebagai pengguna yang boleh memakai Docker.

### 1. Isi pengaturan

```bash
cp .env.example .env
chmod 600 .env
```

| Variabel | Isi |
|---|---|
| `APP_URL`, `SERVER_NAME` | Alamat yang dibuka pengguna, dengan dan tanpa `https://`. Keduanya harus memakai domain yang sama |
| `APP_VERSION` | Versi yang dipasang, sama dengan versi teratas di [CHANGELOG](../CHANGELOG.md). Dibutuhkan untuk [rollback](#rollback) |
| `DB_PASSWORD`, `MYSQL_ROOT_PASSWORD`, `REDIS_PASSWORD`, `BACKUP_PASSPHRASE`, `INSTALL_TOKEN` | Nilai acak yang berbeda. Buat dengan `openssl rand -hex 24` |
| `MYSQL_BUFFER_POOL` | Sekitar seperempat RAM server |
| `DEMO_MODE` | Tetap `false`, kecuali untuk [instalasi peragaan](#instalasi-peragaan) |

### 2. Siapkan HTTPS

Pilih satu cara di bagian [HTTPS](#https). Dengan `WEB_MODE=https`, sertifikat harus sudah ada sebelum langkah 4.

### 3. Bangun image dan buat kunci enkripsi

```bash
docker compose build
docker compose run --rm --no-deps app php artisan key:generate --show
```

Pembangunan pertama memerlukan 10 sampai 20 menit karena ekstensi PHP dikompilasi.

Salin hasil perintah kedua (`base64:...`) ke `APP_KEY` di `.env`. Simpan `APP_KEY` dan `BACKUP_PASSPHRASE` di pengelola kata sandi di luar server ini. **Bila `APP_KEY` hilang, 2FA, nomor rekening, kata sandi SMTP, dan penawaran tersegel tidak dapat dibuka lagi.**

### 4. Siapkan database dan jalankan

```bash
docker compose run --rm app php artisan app:update
docker compose up -d
docker compose ps
```

Semua container harus `running`. `web`, `app`, `mysql`, dan `redis` juga harus `healthy` dalam sekitar satu menit.

### 5. Jalankan wizard

1. Buka `https://<domain>/install` dan masukkan `INSTALL_TOKEN`.
2. Isi identitas, admin pertama, divisi, modul, matriks persetujuan, dan SMTP. Kata sandi admin Anda tentukan sendiri.
3. Setelah selesai, wizard terkunci permanen. Kosongkan `INSTALL_TOKEN` di `.env`, lalu jalankan `docker compose up -d`.

Instalasi baru hanya berisi peran, izin, dan pengaturan awal. Tidak ada akun selain admin yang baru dibuat. Periksa di **Organisasi > Pengguna**: daftarnya harus berisi satu orang.

### 6. Selesaikan pemasangan

- Atur [backup](BACKUP-RESTORE.md) dan lakukan uji restore sebelum data sebenarnya masuk.
- Uji [SMTP](#smtp).
- Lanjutkan ke [panduan administrator](USER-GUIDE.md#panduan-administrator).

Beberapa instalasi di satu server memerlukan salinan folder kode, `INSTANCE`, dan port yang berbeda.

## HTTPS

| `WEB_MODE` | Kapan dipakai | Yang diisi |
|---|---|---|
| `https` | Server ini langsung menerima pengunjung | `certs/fullchain.pem` dan `certs/privkey.pem` |
| `proxy` | Sudah ada proxy atau load balancer HTTPS | `TRUSTED_PROXIES` dengan alamat IP proxy, `HTTP_PORT=127.0.0.1:8080`, `HTTPS_PORT=127.0.0.1:8443` |

**Sertifikat dari penyedia.** Letakkan sertifikat beserta rantainya sebagai `certs/fullchain.pem` dan kuncinya sebagai `certs/privkey.pem`, lalu `chmod 600 certs/privkey.pem`.

**Let's Encrypt.** Pasang `certbot` di server. Karena port 80 dipakai container `web`, container itu dihentikan sebentar saat sertifikat dibuat dan diperbarui:

```bash
certbot certonly --standalone -d pengadaan.klien.co.id \
  --pre-hook  "docker compose -f /opt/eprocurement/deploy/docker/compose.yml stop web" \
  --post-hook "docker compose -f /opt/eprocurement/deploy/docker/compose.yml start web" \
  --deploy-hook 'cp -L "$RENEWED_LINEAGE"/fullchain.pem "$RENEWED_LINEAGE"/privkey.pem /opt/eprocurement/deploy/docker/certs/'
```

Certbot menyimpan ketiga perintah itu dan memakainya lagi di setiap perpanjangan. Periksa dengan `certbot renew --dry-run`. Cara ini belum pernah dicoba tim pengembang, karena memerlukan domain publik.

Setelah mengganti sertifikat secara manual, jalankan `docker compose restart web`.

**Di belakang proxy.** Proxy harus meneruskan header `Host`, `X-Forwarded-For`, dan `X-Forwarded-Proto`.

- **Proxy di server yang sama:** isi `TRUSTED_PROXIES` dengan alamat gateway jaringan Docker, bukan `127.0.0.1`. Alamat itu tersedia setelah langkah 4: `docker network inspect <INSTANCE>_outbound -f '{{(index .IPAM.Config 0).Gateway}}'`. Isi, lalu jalankan `docker compose up -d` lagi. Periksa ulang bila jaringan Docker pernah dibuat ulang.
- **Proxy di mesin lain:** isi `TRUSTED_PROXIES` dengan alamat mesin itu, ganti `127.0.0.1` pada kedua port dengan alamat jaringan dalam server ini, dan pastikan port itu tidak terbuka ke internet.

## SMTP

SMTP diisi di wizard atau **Konfigurasi > Pengaturan**, bukan di `.env`. Kata sandinya disimpan terenkripsi.

| Isian | Contoh |
|---|---|
| Server SMTP | `smtp.klien.co.id` |
| Port dan keamanan koneksi | 587 dengan STARTTLS, atau 465 dengan SSL/TLS |
| Alamat pengirim | Alamat di domain klien, dengan SPF dan DKIM yang sudah diatur |

Uji dengan **Lupa kata sandi** untuk akun Anda sendiri. Bila email tidak datang, periksa `docker compose logs worker`. Selama SMTP belum diisi, email hanya ditulis ke log.

## Worker

Container `worker` memproses antrean dan hidup lagi sendiri bila berhenti. Tanpa worker, email, impor, dan ekspor besar tertahan, tetapi tidak hilang.

```bash
docker compose logs --tail=50 worker
docker compose exec app php artisan queue:failed      # pekerjaan yang gagal
docker compose exec app php artisan queue:retry all   # coba lagi
```

Penghentian worker dapat memakan waktu sampai 11 menit karena menunggu pekerjaan yang sedang berjalan.

## Scheduler

Container `scheduler` menjalankan semua jadwal, jadi cron di server tidak diperlukan. Daftarnya ada di [README](../README.md#jadwal), dan dapat dilihat dengan:

```bash
docker compose exec app php artisan schedule:list
```

Penawaran yang terlambat tetap ditolak walau scheduler mati.

## Pembaruan

Baca "Langkah pembaruan" di [CHANGELOG](../CHANGELOG.md) lebih dulu, dan lakukan di luar jam kerja.

```bash
docker compose exec backup /opt/backup/backup.sh     # harus berakhir dengan "Selesai", catat nama foldernya
cp .env .env.sebelum-pembaruan
# pasang kode versi baru, lalu ubah APP_VERSION di .env ke versi itu
docker compose build                                 # aplikasi lama masih berjalan
docker compose exec app php artisan down
docker compose stop worker scheduler
docker compose run --rm app php artisan app:update
docker compose up -d
docker compose exec app php artisan up
```

Lalu masuk ke aplikasi, buka satu PO dan satu berkas, dan periksa `docker compose logs --tail=50 app worker`.

## Rollback

Image versi lama tetap ada di server karena namanya memakai `APP_VERSION`. Database harus ikut dikembalikan, karena versi baru mungkin sudah mengubah strukturnya. **Data yang masuk setelah pembaruan akan hilang**, jadi putuskan rollback sebelum pengguna mulai bekerja lagi.

```bash
docker compose exec app php artisan down
cp .env.sebelum-pembaruan .env                       # APP_VERSION kembali ke versi lama
# pasang kembali folder kode versi lama
docker compose stop web app worker scheduler
docker compose exec backup /opt/backup/restore.sh --replace /backup/<folder sebelum pembaruan>
docker compose run --rm app php artisan backup:verify-restore
docker compose exec redis sh -c 'REDISCLI_AUTH=$REDIS_PASSWORD valkey-cli flushall'
docker compose up -d
```

Semua pemeriksaan harus lulus. `flushall` mengakhiri mode pemeliharaan dan membuat semua pengguna perlu masuk lagi. Kode lama tanpa pemulihan database ditolak oleh `app:update`.

Dalam uji lokal dengan data demo, pembaruan memakan waktu 114 detik dan rollback 106 detik, di luar pembangunan image.

## Instalasi peragaan

Jangan pernah menyalakan mode ini di instalasi klien.

Peragaan memakai salinan folder kode sendiri, misalnya `/opt/demo`. Ikuti [Instalasi](#instalasi) langkah 1 sampai 4 dengan perbedaan berikut di `.env`:

| Variabel | Isi |
|---|---|
| `INSTANCE` | `demo` |
| `APP_URL`, `SERVER_NAME` | Alamat khusus peragaan. Bila port HTTPS bukan 443, tulis portnya di `APP_URL`, misalnya `https://demo.contoh.test:8443` |
| `HTTP_PORT`, `HTTPS_PORT` | Port lain bila server ini juga menjalankan instalasi lain, misalnya `8080` dan `8443` |
| `DEMO_MODE` | `true` |
| `DEMO_PASSWORD` | Minimal 12 karakter dengan huruf besar, huruf kecil, dan angka |
| `INSTALL_TOKEN` | Kosong. Wizard tidak dipakai |

Lalu isi datanya:

```bash
docker compose exec scheduler php artisan demo:reset --force
```

Proses ini 4 sampai 7 menit di laptop pengembang, dan halaman menjawab 503 selama itu. Reset yang sama berjalan setiap hari pukul 02.00 WIB. Akun dan skenarionya ada di [DEMO-SCRIPT.md](DEMO-SCRIPT.md).

Email tidak pernah dikirim, dan kata sandi serta 2FA akun demo tidak dapat diubah. Reset ditolak bila `DEMO_MODE` mati atau database berisi akun yang bukan akun demo.

## Tanpa Docker

Pasang PHP 8.4, MySQL 8.4, Redis, nginx, Node 22, dan Composer sesuai [README](../README.md). Yang harus sama dengan versi Docker:

- Jadikan `deploy/docker/nginx/app.conf` dan `deploy/docker/php/app.ini` sebagai acuan. Akar web adalah folder `public`, bukan folder proyek.
- `.env` memakai `APP_ENV=production`, `APP_DEBUG=false`, dan `SESSION_SECURE_COOKIE=true`.
- Worker dijaga tetap hidup oleh systemd atau Supervisor: `php -d memory_limit=1G artisan queue:work --timeout=600 --max-time=3600 --memory=768`.
- Cron setiap menit: `php artisan schedule:run`. Cron harian: `deploy/backup/backup.sh`.
- MySQL memakai `log_bin_trust_function_creators=1` bila binary log aktif.

## Masalah umum

| Gejala | Periksa |
|---|---|
| Halaman tidak terbuka | `docker compose ps`, lalu `docker compose logs --tail=100 web app` |
| Jawaban 400 | Alamat yang dibuka tidak sama dengan `APP_URL` |
| Koneksi langsung ditutup | `SERVER_NAME` tidak sama dengan domain yang dibuka |
| Email atau ekspor besar tidak selesai | [Worker](#worker) |
| RFQ tidak tertutup, pengingat tidak datang | `docker compose logs scheduler` |
| Alamat IP di log login selalu sama | `TRUSTED_PROXIES` belum berisi alamat proxy |
| Tidak dapat masuk terus-menerus lewat proxy | Proxy tidak meneruskan `X-Forwarded-Proto: https` |
| Unggahan ditolak | Batas di **Konfigurasi > Pengaturan** paling besar 20 MB, sesuai `php/app.ini` |
| Perubahan di `.env` tidak berpengaruh | Jalankan `docker compose up -d`. `restart` tidak membaca `.env` lagi |

`docker compose exec app php artisan budget:reconcile` membandingkan saldo anggaran dengan mutasinya. Bila ada selisih, hubungi pengembang dan jangan memperbaiki database langsung.
