# Backup dan restore

Untuk pengelola server. Semua perintah dijalankan dari folder `deploy/docker`. Pemasangan ada di [DEPLOYMENT.md](DEPLOYMENT.md).

## Yang dicadangkan

Container `backup` berjalan setiap hari pada `BACKUP_AT` (UTC). Setiap cadangan berisi database dan seluruh berkas, dienkripsi dengan AES-256, dan dibuka ulang untuk memastikan utuh sebelum disalin ke luar server. Cadangan yang lebih lama dari `BACKUP_KEEP_DAYS` dihapus di kedua tempat, dan hanya setelah cadangan baru terbukti utuh.

**Yang tidak ikut dicadangkan** dan harus disimpan di pengelola kata sandi, di luar server:

- `.env`, terutama `APP_KEY` dan `BACKUP_PASSPHRASE`. Tanpa keduanya cadangan tidak berguna
- `rclone/rclone.conf` bila memakai rclone
- Sertifikat HTTPS

## Mengatur tujuan luar

| Variabel | Isi |
|---|---|
| `BACKUP_PASSPHRASE` | Minimal 20 karakter |
| `BACKUP_REMOTE` | `/offsite` untuk folder jaringan, atau tujuan rclone seperti `kantor:backup-eprocurement` |
| `BACKUP_OFFSITE_DIR` | Lokasi mount folder jaringan di server, misalnya `/mnt/nas/eprocurement` |
| `BACKUP_AT`, `BACKUP_KEEP_DAYS` | Jam dalam UTC dan lama simpan dalam hari |

**Folder jaringan.** Buat berkas kosong `.tujuan-backup` di dalamnya, satu kali. Bila folder jaringan terlepas, berkas itu ikut hilang dan backup dilaporkan gagal, bukan diam-diam tersimpan di server yang sama.

**S3, SFTP, atau lainnya.** Buat konfigurasi dan foldernya:

```bash
docker compose run --rm backup rclone config
docker compose run --rm backup rclone mkdir kantor:backup-eprocurement
```

Setelah mengubah `.env`, jalankan `docker compose up -d`, lalu coba:

```bash
docker compose exec backup /opt/backup/backup.sh
```

Hasilnya harus berakhir dengan "Selesai" dan tampil di **Pengawasan > Status backup**. Setiap pukul 09.00 WIB administrator diberi tahu bila backup terakhir gagal, lebih lama dari 26 jam, atau hanya ada di server ini.

## Restore ke server baru

Restore hanya dilakukan di server, tidak ada tombolnya di aplikasi.

1. Ikuti [DEPLOYMENT.md](DEPLOYMENT.md#instalasi) langkah 1 sampai 3, dengan `APP_KEY` dan `BACKUP_PASSPHRASE` yang **lama**. Kata sandi database boleh baru. Versi aplikasi harus sama atau lebih baru daripada yang tertulis di `manifest.txt`.
2. Bila memakai rclone, letakkan kembali `rclone/rclone.conf`.
3. Nyalakan layanan data dan ambil cadangannya:

   ```bash
   docker compose up -d --wait mysql redis backup
   docker compose exec backup rclone lsd kantor:backup-eprocurement
   docker compose exec backup rclone copy kantor:backup-eprocurement/<folder> /backup/<folder>
   ```

   Untuk folder jaringan, lewati `rclone` dan pakai `/offsite/<folder>` di langkah berikutnya.

4. Pulihkan, periksa, lalu jalankan:

   ```bash
   docker compose exec backup /opt/backup/restore.sh /backup/<folder>
   docker compose run --rm app php artisan app:update
   docker compose run --rm app php artisan backup:verify-restore
   docker compose up -d
   ```

Aplikasi baru boleh dipakai bila semua pemeriksaan lulus. Wizard tidak perlu dijalankan lagi.

## Menimpa instalasi yang berjalan

Data yang masuk setelah cadangan dibuat akan hilang.

```bash
docker compose exec app php artisan down
docker compose stop web app worker scheduler
docker compose exec backup /opt/backup/restore.sh --replace /backup/<folder>
docker compose run --rm app php artisan backup:verify-restore
docker compose exec redis sh -c 'REDISCLI_AUTH=$REDIS_PASSWORD valkey-cli flushall'
docker compose up -d
```

`flushall` mengosongkan cache dan antrean lama, mengakhiri mode pemeliharaan, dan membuat semua pengguna perlu masuk lagi.

Isi lama tidak langsung dibuang. Database lama disimpan di `/backup/sebelum-restore-*.sql.gz.enc`, dan berkas lama di folder `.sebelum-restore-*`. Hapus manual setelah hasilnya diterima.

## Pemeriksaan hasil

`backup:verify-restore` tidak mengubah data. Yang diperiksa:

- struktur database dan trigger pelindung audit serta anggaran
- kecocokan `APP_KEY` dengan data terenkripsi
- keutuhan setiap berkas
- saldo anggaran terhadap mutasinya
- waktu data terakhir

Lalu masuk ke aplikasi, buka satu PO, dan unduh satu berkas.

## Uji restore berkala

Lakukan setelah instalasi, lalu minimal setiap 3 bulan, di komputer atau server lain. Catat hasilnya di tabel ini.

| Tanggal | Cadangan | Lama | Hasil | Pelaksana |
|---|---|---|---|---|
| 31-12-2026 | Data demo, 47 PO, 404 berkas | 17 detik | Lulus semua | Tim pengembang, tanpa Docker |
| 01-01-2027 | Data demo, 48 PO, 409 berkas, 41 MB, diambil dari penyimpanan S3 | 130 detik, termasuk menyalakan container | Lulus semua | Tim pengembang, Docker lokal, instalasi kosong |
| 01-01-2027 | Rollback versi tiruan 1.0.1 ke 1.0.0 | 106 detik | Lulus semua | Tim pengembang, Docker lokal |

Jalur gagal yang juga dicoba:

| Keadaan | Hasil |
|---|---|
| Tujuan luar tidak terjangkau | Tercatat gagal |
| Folder jaringan terlepas (`.tujuan-backup` tidak ada) | Tercatat gagal |
| `BACKUP_REMOTE` kosong | Cadangan dibuat, statusnya "hanya di server ini" |
| Kata sandi salah, cadangan rusak, atau tujuan tidak kosong | Restore ditolak sebelum ada data yang berubah |

Penyimpanan S3 dalam uji ini adalah server lokal, bukan layanan cloud. Uji ulang dengan tujuan yang sebenarnya dipakai klien.
