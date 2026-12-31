# Memasang untuk klien baru

Checklist untuk tim pelaksana, dari kuesioner sampai setelah go-live. Salin berkas ini ke folder proyek klien dan centang di sana. Data klien tidak disimpan di repositori ini.

## 1. Kuesioner

Kirim ke klien dan minta jawaban tertulis.

| Pertanyaan | Dipakai di |
|---|---|
| Nama perusahaan, alamat, logo, warna, zona waktu | Wizard, Pengaturan |
| Daftar divisi dan kepala divisinya | Impor divisi dan pengguna |
| Daftar pengguna, email, dan perannya | Impor pengguna |
| Siapa menyetujui apa, sampai nominal berapa, dan adakah divisi yang berbeda | Matriks persetujuan |
| Batas nilai pembelian langsung, RFQ, dan tender | Pengaturan |
| Toleransi selisih invoice, kebijakan melebihi anggaran, dan masa sanggah | Pengaturan |
| Tarif PPN dan PPh, dikonfirmasi Finance | Master pajak |
| Contoh PR, PO, BAST, berita acara, kop surat, dan format nomor | Format nomor, template |
| Dokumen yang wajib dimiliki vendor | Jenis dokumen vendor |
| Isian tambahan yang wajib ada di PR, vendor, PO, atau kontrak | Field tambahan |
| Modul yang dipakai: Planning, E-Tendering, Kontrak, Kinerja Vendor, REST API | Modul |
| Jumlah pengguna, vendor, dan dokumen per tahun | Spesifikasi server |
| Sistem lain yang perlu terhubung (ERP, akuntansi, SSO) | REST API atau Extension |
| Server, domain, SMTP, dan tujuan backup, serta siapa pengelolanya | Instalasi |
| Batas "penyesuaian minor", masa garansi, dan dukungan | Kontrak kerja |

SSO belum tersedia. Tarif pajak, batas nominal, dan matriks bawaan hanya contoh dan harus dikonfirmasi klien.

- [ ] Semua jawaban diterima dan disetujui penanggung jawab klien
- [ ] Kebutuhan di luar pengaturan ditulis terpisah, dengan biaya dan jadwalnya

## 2. Kebutuhan khusus

- [ ] Coba dulu pengaturan, matriks, field tambahan, template, dan modul
- [ ] Sisanya dibuat di `app/Extensions/<Klien>` sesuai [EXTENSIONS.md](EXTENSIONS.md). Kode inti tidak diubah
- [ ] Semua perintah kualitas di [README](../README.md#test) lulus

## 3. Server

- [ ] Server sesuai [spesifikasi](DEPLOYMENT.md#spesifikasi-server), waktunya tersinkron, dan firewall aktif
- [ ] Domain mengarah ke server, dan sertifikat HTTPS siap
- [ ] Akses server hanya untuk orang yang tidak ikut pengadaan
- [ ] Akun SMTP klien dan tujuan backup sudah tersedia

## 4. Instalasi

- [ ] Ikuti [DEPLOYMENT.md](DEPLOYMENT.md#instalasi) dengan `DEMO_MODE=false`
- [ ] `APP_KEY` dan `BACKUP_PASSPHRASE` disimpan di pengelola kata sandi klien
- [ ] Wizard selesai. Kata sandi admin pertama dimasukkan sendiri oleh pemiliknya
- [ ] Jumlah pengguna setelah wizard adalah 1, dan `INSTALL_TOKEN` sudah dikosongkan
- [ ] Admin pertama mengaktifkan 2FA dan menyimpan kode pemulihannya

## 5. Konfigurasi

- [ ] Terapkan profil konfigurasi dari instalasi lain bila ada, sebelum data masuk
- [ ] Ikuti [Setelah instalasi](USER-GUIDE.md#setelah-instalasi) di panduan administrator
- [ ] Email "Lupa kata sandi" diterima
- [ ] Matriks persetujuan dan pajak diperiksa klien langsung di layar

## 6. Data awal

Uji SMTP lebih dulu, karena undangan akun dikirim lewat email. Impor harus berurutan:

- [ ] Divisi (Super Administrator)
- [ ] Pengguna (Super Administrator), lalu tentukan kepala setiap divisi
- [ ] Barang dan jasa (Super Administrator)
- [ ] Vendor (Procurement)
- [ ] Anggaran (Finance), lalu cocokkan totalnya dengan catatan klien
- [ ] Baris gagal sudah diperbaiki dan diimpor ulang

## 7. Uji terima (UAT)

Lakukan bersama pengguna klien di **instalasi uji terpisah** dengan konfigurasi yang sama, karena transaksi dan audit trail tidak dapat dihapus dari instalasi sebenarnya. Salin konfigurasinya lewat **Konfigurasi > Profil konfigurasi**.

- [ ] Satu pembelian langsung dari PR sampai pembayaran
- [ ] Satu RFQ dengan minimal dua vendor
- [ ] Satu tender dan satu kontrak, bila modulnya dipakai
- [ ] Penerimaan sebagian, retur, dan invoice yang tidak cocok
- [ ] Penolakan, permintaan revisi, dan delegasi
- [ ] PR yang melebihi anggaran
- [ ] PDF, format nomor, dan email sesuai contoh klien
- [ ] Setiap peran hanya melihat menu yang semestinya
- [ ] Berita acara UAT ditandatangani

## 8. Siap go-live

- [ ] Backup ke luar server berhasil, dan [uji restore](BACKUP-RESTORE.md#uji-restore-berkala) lulus serta dicatat
- [ ] [SECURITY.md](SECURITY.md) dibaca administrator dan pengelola server klien
- [ ] Uji penetrasi pihak ketiga dilakukan, atau risikonya diterima klien secara tertulis
- [ ] Pelatihan per peran selesai, dan [panduan pengguna](USER-GUIDE.md) dibagikan
- [ ] Perlakuan dokumen yang masih berjalan di cara lama sudah disepakati
- [ ] Tanggal go-live, penanggung jawab, dan cara melapor diumumkan

## 9. Hari go-live

- [ ] Buat backup, lalu periksa semua container
- [ ] Vendor diundang atau diberi alamat pendaftaran
- [ ] PR pertama dipantau sampai disetujui
- [ ] `docker compose logs worker scheduler` tidak berisi galat

## 10. Setelah go-live

- [ ] Minggu pertama: periksa Status backup, persetujuan yang tertahan, dan log setiap hari
- [ ] Bulan pertama: tinjau hak akses, matriks, dan pertumbuhan disk
- [ ] Serahkan kode sumber, dokumentasi, [daftar lisensi](LICENSES.md), dan semua akses. Klien mengganti kata sandi yang pernah diketahui tim pelaksana
- [ ] Jadwalkan uji restore setiap 3 bulan dan pembaruan versi
