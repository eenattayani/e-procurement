# Keputusan, asumsi, dan pertentangan

Status:

- **DISETUJUI**: diputuskan pemilik produk.
- **DEFAULT**: dipakai kecuali ada keberatan.
- **PERLU KONFIRMASI**: sudah berjalan, tetapi menyimpang dari aturan tertulis.

Butir **[ASUMSI]** di PRD tetap memakai nilai tertulis di sana dan dikonfirmasi per klien (PRD 8).

## A. Keputusan pemilik produk

### K-01 MySQL 8.4 belum tersedia di komputer ini

- **Temuan:** port 3306 dipakai MariaDB 10.4.28 milik XAMPP. Laragon memuat MySQL 8.0.30. Tidak ada MySQL 8.4 maupun Docker.
- **Usulan:** unduh MySQL 8.4 portabel ke `D:\mysql-8.4` di port 3307, tanpa mengubah XAMPP atau Laragon.
- **Alternatif:** MySQL 8.0.30 Laragon (berbeda dari aturan proyek), atau Docker Desktop (perlu instalasi dan memori lebih besar).
- **Status:** DISETUJUI sesuai usulan (30-12-2026)

### K-02 Versi minimal PHP

- **Pertentangan:** CLAUDE.md mengizinkan PHP 8.3, tetapi Pest 5 dan activitylog 5 membutuhkan PHP 8.4. Di PHP 8.3, activitylog turun ke versi 4 yang skemanya berbeda.
- **Usulan:** wajibkan PHP 8.4 di semua instalasi.
- **Akibat:** server klien yang hanya memiliki PHP 8.3 harus memakai Docker atau meningkatkan PHP.
- **Status:** DISETUJUI sesuai usulan (30-12-2026)

### K-04 Kontrak tanpa PO

- **Pertentangan:** PRD 3 menulis "PO dan/atau Kontrak" dan PRD 4.7 mengizinkan invoice termin dari kontrak. Namun PRD 4.3 hanya membebankan committed lewat PO, dan pemisahan wewenang PRD 2 juga merujuk ke PO.
- **Usulan:** setiap pengeluaran memiliki PO. Kontrak menjadi payung bagi satu atau beberapa PO, dan invoice termin merujuk PO serta terminnya. Untuk kontrak jasa, PO dapat dibuat otomatis sebagai draft dari kontrak.
- **Alternatif:** kontrak dapat ditagih langsung. Ini membutuhkan jalur kedua untuk anggaran, matching, wewenang, dan laporan.
- **Status:** DISETUJUI sesuai usulan (30-12-2026)

### K-05 Dasar nilai anggaran: termasuk atau sebelum pajak

- **Celah:** PRD 4.3 menyebut "nilai PO" tanpa menjelaskan pajak. PRD M15 menghitung penghematan dari nilai PO sebelum pajak.
- **Usulan:** anggaran, batas metode, dan matriks approval memakai nilai **termasuk** pajak penambah. PR menyimpan estimasi sebelum pajak dan estimasi pajaknya, sehingga penghematan tetap membandingkan nilai sebelum pajak dengan sebelum pajak.
- **Alternatif:** sebelum pajak, cocok bila PPN klien selalu dapat dikreditkan.
- **Akibat:** mengubahnya setelah ada transaksi membutuhkan penghitungan ulang ledger.
- **Status:** DISETUJUI sesuai usulan (30-12-2026)

### K-06 Satu akun per peran bertentangan dengan pemisahan wewenang

- **Pertentangan:** PRD 7 meminta satu akun per peran. Namun pembukaan tender membutuhkan dua panitia, dan kontrak yang dibuat Legal tidak boleh disetujui oleh Legal yang sama.
- **Usulan:** data demo berisi **minimal** satu akun per peran, dengan dua akun untuk Legal dan Tender Committee. Kontrak boleh juga disusun Procurement Officer, sehingga klien dengan satu staf Legal tetap dapat berjalan.
- **Status:** DISETUJUI sesuai usulan (30-12-2026)

## B. Pertentangan dan celah yang diselesaikan dengan default

| Kode | Temuan | Default | Status |
|---|---|---|---|
| K-03 | CLAUDE.md memberi pilihan maatwebsite/excel atau exporter Filament | Exporter Filament dan openspout, karena sudah terbawa dan hemat memori. Impor `.xlsx` ditulis dengan openspout | DEFAULT |
| K-07 | RFQ dan tender adalah dokumen berbeda, tetapi berbagi penawaran, segel, dan evaluasi | Satu tabel `sourcing_packages` dengan kolom `type`. Status dan aturan tetap terpisah per jenis | DEFAULT |
| K-08 | PRD 4.2 memiliki aksi tolak dan revisi, tetapi status PO dan kontrak tidak memuat `rejected` atau `revision` | Kembali ke `draft`. Hasil dan alasannya tersimpan di riwayat approval. Untuk pemenang, kembali ke `evaluation`. Untuk invoice, revisi kembali ke `draft` | DEFAULT |
| K-09 | Tidak diatur apakah satu orang boleh menyetujui dua tingkat | Tidak boleh, dapat diatur untuk perusahaan kecil | DEFAULT |
| K-10 | Kepala divisi yang membuat PR sendiri tidak memiliki penyetuju tingkat pertama | Pengajuan ditolak dengan pesan jelas sesuai PRD 4.2. Solusinya aturan khusus divisi. Delegasi tidak berlaku | DEFAULT |
| K-11 | Kriteria M07 mensyaratkan pemenang dari Bid Evaluation, tetapi pembelian langsung tidak melalui evaluasi | Syarat itu berlaku untuk RFQ dan tender. Pembelian langsung membutuhkan minimal satu penawaran tercatat dan approval PO | DEFAULT |
| K-12 | Status tender hanya memiliki satu `opened`, padahal dua sampul dibuka dua kali | `opened` berarti sampul pertama. Pembukaan harga dicatat per sampul selama `evaluation` dan juga membutuhkan dua panitia | DEFAULT |
| K-13 | M08 meminta pengumuman, tetapi PRD 4.6 melarang vendor melihat identitas pesaing | Pengumuman hanya memuat nama pemenang. Nilai pemenang dan peserta lain tidak ditampilkan. Peserta melihat hasilnya sendiri | DEFAULT |
| K-14 | "Yang terlihat hanya jumlah penawaran masuk" | Nama vendor yang sudah mengirim juga disembunyikan sampai pembukaan | DEFAULT |
| K-15 | Masa sanggah memakai hari kerja, tetapi master hari libur tidak ada | Tambah master hari libur. Sabtu dan Minggu selalu libur | DEFAULT |
| K-16 | Blacklist membutuhkan persetujuan (Fase 1), sedangkan mesin approval baru ada di Fase 2 | Usulan dibuat di Fase 1. Sejak Fase 2 usulan berlaku setelah disetujui Procurement Manager | DEFAULT |
| K-17 | PO dapat menggabungkan PR dari beberapa divisi, padahal matriks approval per divisi | Anggaran dibebankan per baris PR. PO lintas divisi memakai aturan umum | DEFAULT |
| K-18 | Saat nomor diberikan tidak ditentukan | Saat dokumen pertama kali disimpan. Nomor draft yang dibatalkan tidak dipakai ulang | DEFAULT |
| K-19 | Audit tidak boleh diubah "dari aplikasi" | Dijaga di model dan trigger MySQL. Server dengan binary log membutuhkan `log_bin_trust_function_creators=1` saat migrasi | DEFAULT |
| K-20 | Retur setelah invoice disetujui tidak diatur | Retur dicatat dan mengurangi jumlah yang dapat ditagih berikutnya. Nota kredit tidak termasuk versi 1 | DEFAULT |
| K-21 | PO lintas tahun anggaran tidak diatur | Tetap membebani anggaran tahun asal | DEFAULT |
| K-22 | PRD 9.1 mematikan Kontrak, tetapi termin berada di kontrak | Tanpa modul Kontrak, jasa bertahap memakai penerimaan parsial pada PO | DEFAULT |
| K-23 | Pembulatan pajak per dokumen dapat berselisih pada tagihan parsial | Invoice terakhir atas PO menyerap selisih pembulatan | DEFAULT |
| K-24 | Dasar harga evaluasi tidak dijelaskan | Harga setelah diskon, sebelum pajak. Untuk pemenang per item, nilai harga dihitung per item | DEFAULT |
| K-25 | Harga hasil negosiasi dapat mengubah peringkat | Putaran negosiasi tersegel. Nilai harga dihitung ulang dari penawaran terakhir yang sah | DEFAULT |
| K-26 | Vendor menjadi tidak layak setelah mengirim penawaran | Kelayakan diperiksa lagi saat penetapan pemenang dan persetujuan PO | DEFAULT |
| K-27 | Masa blacklist habis | Vendor kembali ke `inactive`, dan pengaktifan membutuhkan pemeriksaan | DEFAULT |
| K-28 | PRD M16 meminta status backup, sedangkan backup berjalan di server | Skrip backup menulis hasilnya, dan aplikasi hanya menampilkan | DEFAULT |
| K-29 | Wizard baru ada di Fase 7, tetapi admin dibutuhkan sejak Fase 0 | Perintah artisan interaktif, tanpa kata sandi bawaan | DEFAULT |
| K-30 | `lightningcss` (MPL-2.0) adalah dependensi wajib Vite dan Tailwind, tetapi MPL tidak ada di daftar lisensi CLAUDE.md | Dipakai tanpa modifikasi dan hanya saat build. Tidak ikut dalam aplikasi yang berjalan | PERLU KONFIRMASI |
| K-31 | Batas login bawaan Filament 5 kali per menit per IP akan mengunci kantor yang berbagi IP | Dibatasi per akun dan IP (default 5 kali, 15 menit), per akun dari semua IP (5 kali lipatnya), dan 60 kali per menit per IP | DEFAULT |
| K-32 | Peran "berwenang" yang wajib 2FA tidak disebutkan | Super Administrator, Division Head, Procurement Manager, Finance, Legal, Management. Vendor tidak wajib. Dapat diatur | DEFAULT |
| K-33 | Perubahan periode reset dapat menghasilkan nomor yang pernah terbit | Semua nomor terbit dicatat di `issued_document_numbers` dan dilewati | DEFAULT |
| K-34 | Kebijakan kata sandi tidak disebutkan | Minimal 12 karakter dengan huruf besar, huruf kecil, dan angka | DEFAULT |
| K-35 | Logo tampil di halaman masuk, sedangkan berkas bisnis harus privat | Logo dan favicon menjadi satu-satunya berkas publik, lewat route khusus. Hanya PNG dan JPG | DEFAULT |
| K-36 | Penyedia Git belum ditentukan | CI memakai GitHub Actions | DEFAULT |
| K-37 | Pengaturan aturan bisnis (batas metode, toleransi, bobot, pengingat) | Didaftarkan bersama modul pemakainya, agar tidak ada pengaturan yang belum berfungsi | DEFAULT |
| K-38 | Template PDF | Mesin template sudah ada. Template PDF ditambahkan bersama dokumennya mulai Fase 3 | DEFAULT |
| K-39 | Vendor dapat dibuat petugas, tetapi pemeriksanya tidak diatur | Pengunggah tidak boleh memverifikasi berkas atau rekening yang diunggahnya, dan pengaju tidak boleh mengaktifkan vendor yang diajukannya | DEFAULT |
| K-40 | Faktor DPP 11/12 tidak dapat ditulis tepat sebagai desimal | Disimpan sebagai pembilang dan penyebut, bukan satu angka `base_factor`. Pembulatan hanya sekali di akhir | DEFAULT |
| K-41 | Syarat aktivasi vendor tidak disebutkan | Semua dokumen wajib terverifikasi dan berlaku, serta satu rekening terverifikasi Finance | DEFAULT |
| K-42 | Vendor aktif dapat mengubah identitas hukum yang sudah diperiksa | Nama, NPWP, NIB, dan bidang usaha hanya dapat diubah petugas setelah vendor pernah disetujui. Semua data terkunci selama verifikasi | DEFAULT |
| K-43 | PRD hanya menyebut dokumen wajib yang kedaluwarsa | Dokumen wajib yang tidak ada juga membuat vendor tidak layak. Akibatnya, menambah jenis dokumen wajib membuat vendor lama tidak layak sampai melengkapinya | DEFAULT |
| K-44 | Siapa yang boleh melihat nomor rekening lengkap | Finance, Auditor, dan vendor itu sendiri. Pengguna lain melihat empat angka terakhir | DEFAULT |
| K-45 | Penerima pengingat dokumen | Akun pemilik dari vendor aktif. Ambang yang terlewat karena server mati dikirim pada kesempatan berikutnya, sekali saja | DEFAULT |
| K-46 | Jenis dokumen wajib awal | NPWP, NIB, dan akta. Diisi hanya bila tabelnya masih kosong, sehingga perubahan klien tidak tertimpa | DEFAULT |
| K-47 | Email akun portal | Tidak dapat diubah setelah dibuat. Tautan reset kata sandi membuktikan kepemilikan email akun yang dibuatkan orang lain | DEFAULT |
| K-48 | Siapa yang boleh melihat dan mengubah master data | Semua peran internal melihat. Hanya Super Administrator yang mengubah. Dapat diatur lewat izin `master.manage` | DEFAULT |
| K-49 | Tidak semua klien menerima pendaftaran terbuka | Pendaftaran mandiri dapat ditutup dari pengaturan | DEFAULT |
| K-50 | 2FA wajib menghambat peragaan | Data demo mematikan kewajiban 2FA. Instalasi biasa tetap mewajibkannya | DEFAULT |
| K-51 | Tahun anggaran sebuah PR tidak disebutkan | Tahun dari tanggal dibutuhkan. PR yang diajukan akhir tahun untuk tahun depan memakai anggaran tahun depan | DEFAULT |
| K-52 | Satuan batas waktu persetujuan (PRD: 2 hari) tidak jelas | Hari kalender, dapat diatur per tingkat. Pengingat dikirim setiap hari setelah lewat batas | DEFAULT |
| K-53 | Siapa yang boleh membuat delegasi | Hanya pemilik wewenang. Administrator tidak dapat mendelegasikan atas nama orang lain. Masa delegasi seseorang tidak boleh bertumpuk | DEFAULT |
| K-54 | Pembuat dan pengaju dapat berbeda orang | Keduanya dikecualikan dari semua tingkat, dan dicatat saat pengajuan | DEFAULT |
| K-55 | Setiap tingkat punya penyetuju, tetapi orangnya sama | Pengajuan ditolak bila tingkat-tingkatnya tidak dapat diisi orang yang berbeda. Perusahaan kecil dapat mengizinkannya lewat pengaturan | DEFAULT |
| K-56 | Aksi revisi untuk blacklist dan penggantian metode | Tidak tersedia. Keduanya usulan singkat, sehingga cukup ditolak lalu diusulkan ulang | DEFAULT |
| K-57 | Penyetuju rencana tahunan tidak ada di matriks PRD | Default kepala divisi, lewat mesin approval yang sama. Penolakan dan revisi mengembalikannya ke draft (K-08) | DEFAULT |
| K-58 | Item rencana yang sudah dipakai PR dapat hilang saat rencana direvisi | Item tersebut wajib tetap ada di revisi, dan nilainya tetap ditelusuri antar revisi | DEFAULT |
| K-59 | Bentuk alokasi dari rencana | Finance mengalokasikan satu pos per kategori dan sumber anggaran. Anggaran di luar rencana dapat dibuat langsung | DEFAULT |
| K-60 | Pajak pada estimasi PR | Satu pajak per PR, dibulatkan sekali, lalu dibagi ke baris agar jumlahnya tepat. Nilai termasuk pajak menjadi dasar anggaran, approval, dan metode | DEFAULT |
| K-61 | Kapan metode ditentukan dan boleh diganti | Ditentukan saat pengajuan. Diganti setelah PR disetujui, diusulkan tim pengadaan, dan disetujui Procurement Manager lain dari pengusul | DEFAULT |
| K-62 | Batas dengan metode tender saat modul E-Tendering mati | Memakai RFQ | DEFAULT |
| K-63 | Letak tingkat Finance pada mode peringatan anggaran | Ditambahkan di akhir, hanya bila PR melebihi sisa saat diajukan | DEFAULT |
| K-64 | Anggaran cukup saat diajukan tetapi habis saat disetujui | Persetujuan terakhir dibatalkan dengan pesan, dan PR tetap menunggu. Pada mode peringatan, PR harus diminta revisi agar melewati Finance | DEFAULT |
| K-65 | Siapa yang boleh membatalkan PR | Draft dan revisi: pemohon. PR disetujui: pemohon atau tim pengadaan, dengan alasan. PR yang sedang berjalan tidak dapat dibatalkan pemohon, tetapi dapat ditolak atau diminta revisi | DEFAULT |
| K-66 | Realisasi pada laporan rencana | Dihitung dari PR yang disetujui, pada bulan tanggal dibutuhkan. Nilai PO dan invoice yang disetujui ditampilkan sebagai pembanding pada bulan yang sama | DEFAULT |
| K-67 | Pencabutan blacklist sebelum waktunya | Membutuhkan izin `vendors.lift_blacklist` (default Procurement Manager) dan alasan. Vendor menjadi `inactive` (K-27) | DEFAULT |
| K-68 | Alasan blacklist di email vendor | Tidak disertakan. Vendor diminta menghubungi perusahaan | DEFAULT |
| K-69 | Penggabungan item dari beberapa PR | Barang katalog dengan satuan dan spesifikasi yang sama digabung otomatis. Seluruh sisa item PR ikut masuk paket dan ditahan sejak draft, sehingga satu item tidak masuk dua RFQ | DEFAULT |
| K-70 | Vendor mana yang cocok dengan kategori paket | Vendor layak (AVL) yang bidang usahanya sama dengan kategori item atau induknya | DEFAULT |
| K-71 | PR tender saat modul E-Tendering mati | Boleh masuk RFQ (lanjutan K-62). PR yang masih punya usulan penggantian metode ditolak | DEFAULT |
| K-72 | Audit pengiriman dan penarikan penawaran dapat membocorkan siapa yang sudah menawar | Riwayatnya baru ditulis ke audit saat pembukaan, dengan waktu kirim aslinya. Unduhan berkas tersegel oleh pemiliknya sebelum pembukaan tidak dicatat | DEFAULT |
| K-73 | Pembukaan RFQ | Oleh satu petugas pengadaan setelah batas waktu, tanpa berita acara. Dua panitia dan berita acara berlaku untuk tender (Fase 4) | DEFAULT |
| K-74 | Anonimitas tanya jawab | Penanya tidak disebut kepada peserta lain maupun di notifikasi. Petugas dapat menyunting kalimat yang diterbitkan. Audit internal tetap mencatat penanya | DEFAULT |
| K-75 | Wewenang akun staf vendor | Semua akun aktif vendor boleh menawar, bertanya, dan mengonfirmasi PO, serta menerima notifikasinya | DEFAULT |
| K-76 | Vendor dinonaktifkan setelah diundang | Tidak dapat mengirim penawaran, diusulkan menang, atau menerima PO. Kelayakan diperiksa ulang di setiap langkah | DEFAULT |
| K-77 | Harga pada putaran negosiasi | Tersegel seperti penawaran awal dan tidak boleh lebih tinggi dari penawaran sebelumnya. Peserta yang tidak mengirim memakai harga terakhirnya | DEFAULT |
| K-78 | Evaluasi administrasi berbeda antar evaluator | Satu tanda gugur menggugurkan peserta, dan alasannya wajib | DEFAULT |
| K-79 | Pembulatan dan nilai seri | Nilai disimpan 4 desimal dan ditampilkan 2 desimal. Bila tetap seri setelah nilai teknis dan harga, peringkatnya sama | DEFAULT |
| K-80 | Kapan nilai evaluator lain terlihat | Setelah hasil evaluasi dikunci, agar penilaian tidak saling memengaruhi | DEFAULT |
| K-81 | Kapan aturan evaluasi dikunci | Bobot, kriteria, item, dan dokumen terkunci saat publikasi. Total bobot 100% diperiksa saat publikasi, sehingga draft boleh belum lengkap. Evaluator yang belum menilai dapat diganti sampai evaluasi dikunci | DEFAULT |
| K-82 | Tempat menyimpan nilai evaluasi | Melekat pada peserta, bukan versi penawaran, sehingga nilai teknis tetap berlaku setelah negosiasi harga | DEFAULT |
| K-83 | Nominal approval pemenang dan PO | Pemenang memakai nilai sebelum pajak (K-24), PO memakai total termasuk pajak. Paket lintas divisi memakai aturan umum (K-17) | DEFAULT |
| K-84 | Item yang tidak punya peserta lulus | Tidak ada pemenang untuk item itu, dan jumlahnya kembali ke PR | DEFAULT |
| K-85 | Asal RFQ ulang | Dari paket gagal, batal, atau yang pemenangnya sudah ditetapkan. Untuk yang terakhir hanya jumlah yang belum dipesan | DEFAULT |
| K-86 | Cara menghitung sisa PR | Semua PO yang tidak batal ikut dihitung, termasuk draft. Jumlah dipesan pada PR baru bertambah saat PO disetujui | DEFAULT |
| K-87 | Harga PO dari pemenang | Terkunci sesuai penawaran. Boleh dipesan sebagian. Diskon dibagi menurut jumlah, dan pesanan terakhir mengambil sisanya | DEFAULT |
| K-88 | Bentuk pembelian langsung | Satu PO untuk satu PR. Penawaran dengan bukti dicatat lebih dulu, termasuk dari vendor yang dipilih. Total PO langsung per PR tidak boleh melewati batas metode, kecuali metodenya sudah diganti dengan persetujuan | DEFAULT |
| K-89 | PO melebihi anggaran | Mode blokir menolak saat diajukan. Mode peringatan menambahkan tingkat Finance di akhir | DEFAULT |
| K-90 | Revisi PO | Komitmen anggaran dan jumlah dipesan dikembalikan, lalu dibukukan lagi saat versi baru disetujui. Vendor tidak dapat diganti. Vendor tetap melihat versi terakhir yang dikirim dengan tanda sedang direvisi | DEFAULT |
| K-91 | PPh pada PO | Dicatat dan dicetak, tetapi tidak mengubah total maupun komitmen anggaran | DEFAULT |
| K-92 | Hasil yang dilihat vendor | Hanya hasilnya sendiri: terpilih atau belum terpilih. Tahap persetujuan internal tampil sebagai evaluasi | DEFAULT |
| K-93 | Isi halaman verifikasi QR | Publik dan hanya memuat nomor, versi, vendor, tanggal disetujui, total, dan status. Item tidak ditampilkan | DEFAULT |
| K-94 | Yang dapat diubah pada PDF PO | Kop dan warna dari identitas, judul dan teks penutup dari template. Tata letak tetap | DEFAULT |
| K-95 | Akses Super Administrator ke RFQ dan PO | Tidak punya izin melihatnya. Bila diberi peran lain, tetap hanya melihat jumlah penawaran sebelum pembukaan | DEFAULT |
| K-96 | Tempat jadwal tender | Batas pendaftaran, aanwijzing, pembukaan, dan rencana pengumuman ada di `tender_schedules`. Batas penawaran hanya disimpan di paket agar tidak ada dua nilai | DEFAULT |
| K-97 | Siapa yang harus mendaftar | Semua peserta, termasuk undangan tender terbatas. Bertanya dan menawar baru boleh setelah terdaftar, dan pendaftaran ditutup pada batasnya | DEFAULT |
| K-98 | Siapa yang melihat tender terbuka | Vendor aktif yang bidang usahanya cocok dengan minimal satu item. Kelayakan penuh diperiksa saat mendaftar | DEFAULT |
| K-99 | Minimal undangan tender terbatas | Memakai pengaturan yang sama dengan RFQ | DEFAULT |
| K-100 | Isi tiap sampul | Teknis: waktu kirim, penjelasan, berkas teknis. Harga: harga item, masa berlaku, berkas harga. Negosiasi pada dua sampul hanya memuat sampul harga | DEFAULT |
| K-101 | Susunan panitia | Minimal dua orang dengan satu ketua. Anggota yang sudah menilai atau mengonfirmasi pembukaan tidak dapat dihapus. Evaluasi tidak dapat dikunci bila yang bebas konflik kurang dari dua, karena pembukaan berikutnya akan buntu | DEFAULT |
| K-102 | Konfirmasi dari anggota yang kemudian berkonflik | Tidak dihitung. Pembukaan menunggu anggota lain | DEFAULT |
| K-103 | Kapan hasil akhir dua sampul terkunci | Otomatis saat sampul harga dibuka, karena nilai teknis sudah terkunci | DEFAULT |
| K-104 | Siapa yang menjalankan aanwijzing | Petugas atau panitia yang ditugaskan. Addendum dan perpanjangan hanya petugas | DEFAULT |
| K-105 | Isi berita acara aanwijzing | Dibagikan ke semua peserta tanpa daftar hadir dan nama penanya. Daftar hadir hanya terlihat di panel internal. Koreksi memakai addendum | DEFAULT |
| K-106 | Kapan peserta mengetahui pemenang | Saat diumumkan, bukan saat disetujui. Pengumuman hanya memuat nama pemenang (K-13) | DEFAULT |
| K-107 | Hitungan masa sanggah | Berakhir pada akhir hari kerja ke-n setelah pengumuman menurut zona waktu perusahaan, melewati akhir pekan dan hari libur di master. Nol berarti tanpa masa sanggah. Default diatur di pengaturan dan dapat diganti per tender | DEFAULT |
| K-108 | Siapa yang boleh menyanggah | Peserta yang mengirim penawaran dan bukan pemenang, satu kali untuk setiap pengumuman | DEFAULT |
| K-109 | Akibat sanggahan diterima | Penetapan dicabut dan tender kembali ke evaluasi dengan nilai tetap terkunci. Petugas mengusulkan pemenang dengan alasan, atau menyatakan gagal lalu mengulang | DEFAULT |
| K-110 | Kapan item tanpa pemenang kembali ke PR | Setelah tender selesai, karena sanggahan masih dapat mengubah hasil | DEFAULT |
| K-111 | Kapan jaminan boleh dicatat | Jaminan penawaran setelah pembukaan, karena catatan lebih awal menunjukkan siapa yang menawar. Jaminan pelaksanaan untuk pemenang yang sudah disetujui | DEFAULT |
| K-112 | Tender berjalan saat modul dimatikan | Hilang dari semua layar, unduhan, Action, dan jadwal, tetapi datanya utuh dan pulih saat diaktifkan. PO yang sudah dibuat tetap berjalan | DEFAULT |
| K-113 | Nilai kontrak | Termasuk pajak, sehingga dapat dibandingkan langsung dengan total PO | DEFAULT |
| K-114 | PO yang mengurangi nilai kontrak | Semua PO yang tidak batal, termasuk draft. PO yang ditutup hanya dihitung sebesar yang sudah ditagih | DEFAULT |
| K-115 | Jumlah kontrak per pemenang | Satu yang berlaku. PO dari kontrak hasil tender harus berasal dari pemenang yang sama. Kontrak tanpa pemenang (payung) boleh | DEFAULT |
| K-116 | Draft kontrak yang tidak jadi | Dibatalkan dengan status `cancelled`, bukan dihapus | DEFAULT |
| K-117 | Bentuk addendum | Langsung diajukan beserta dokumennya, tanpa draft. Penyetujunya ditentukan dari nilai kontrak setelah addendum | DEFAULT |
| K-118 | Penghentian kontrak | Hanya Legal, wajib beralasan. PO yang sudah berjalan tidak ikut batal | DEFAULT |
| K-119 | Penerima pengingat kontrak | Pihak internal. Vendor tidak dikirimi pengingat | DEFAULT |
| K-120 | Cara menerima PO | Per termin atau per jumlah, tidak dicampur pada satu PO. Bila modul Kontrak dimatikan, sisanya diterima per jumlah | DEFAULT |
| K-121 | Penerimaan per termin | Jumlahnya dihitung dari persentase termin, dan termin terakhir mengambil sisanya. Diterima penuh dan tidak dapat diretur, tetapi dapat dibatalkan selama belum ditagih | DEFAULT |
| K-122 | Barang yang datang melebihi pesanan | Tetap dicatat sesuai yang datang, dan kelebihannya wajib ditolak saat pemeriksaan | DEFAULT |
| K-123 | Penerimaan yang dilihat vendor | Hanya yang sudah disahkan | DEFAULT |
| K-124 | Vendor menagih jumlah atau harga yang berbeda | Boleh sampai jumlah pesanan. Selisihnya tidak menolak pengajuan, tetapi terlihat Finance saat pencocokan (PRD 4.7) | DEFAULT |
| K-125 | Beberapa invoice berebut jumlah yang sama | Yang lebih dulu diajukan didahulukan saat menghitung jumlah yang dapat ditagih | DEFAULT |
| K-126 | Finance memeriksa sekaligus menyetujui | Boleh, karena pembuat invoice adalah vendor. Yang dilarang adalah siapa pun yang mencatat, memeriksa, mengesahkan, meretur, atau membatalkan penerimaan PO itu, termasuk lewat delegasi. Klien yang ingin dua orang dapat menambah tingkat di matriks | DEFAULT |
| K-127 | Arah sebaliknya dari larangan itu | Penyetuju invoice juga tidak boleh mencatat penerimaan PO yang sama setelahnya | DEFAULT |
| K-128 | Hasil pencocokan di portal vendor | Tidak ditampilkan. Vendor hanya melihat bahwa invoicenya sedang diperiksa, dan alasan bila dikembalikan atau ditolak | DEFAULT |
| K-129 | Nomor invoice yang ditolak | Tetap terpakai. Vendor membuat invoice baru dengan nomor lain. Draft yang belum pernah diajukan boleh dihapus | DEFAULT |
| K-130 | Awal hitungan jatuh tempo | Sejak invoice terakhir diajukan lengkap. Dapat diganti menjadi tanggal invoice di pengaturan | DEFAULT |
| K-131 | Penetapan PPh | Oleh Finance saat mengajukan persetujuan. PPh yang sama dengan PO memakai tarif PO | DEFAULT |
| K-132 | Koreksi pembayaran | Belum ada pembatalan pembayaran. Pembayaran hanya ke rekening vendor yang terverifikasi, dan bukti bayarnya hanya terlihat di panel internal | DEFAULT |
| K-133 | Kapan PO ditutup | Otomatis saat diterima penuh dan lunas, atau oleh petugas dengan alasan. Jumlah yang tidak dikirim tidak kembali ke PR. Barang pengganti sesudahnya memerlukan PO baru | DEFAULT |
| K-134 | Periode dan grade kinerja | Penilaian per triwulan, dapat diganti semester atau tahun. Grade A mulai 85, B 70, C 55, di bawahnya D. Semuanya diatur dari pengaturan. Hanya periode yang sudah berakhir yang dapat dinilai | DEFAULT |
| K-135 | Usulan nilai otomatis | Kualitas = rata-rata bagian yang diterima baik per baris penerimaan, dan retur dihitung tidak sesuai. Ketepatan waktu = penerimaan sampai jadwal kirim dibagi semua penerimaan. PO yang lewat jadwal tanpa pengiriman dihitung satu kali terlambat. Nilai yang berbeda dari usulan wajib beralasan | DEFAULT |
| K-136 | Persetujuan penilaian | Penilaian final setelah disetujui Procurement Manager. Penilai tidak dapat menyetujui penilaiannya sendiri. Hasilnya tidak tampil di portal vendor. Kriteria dan bobot diatur Super Administrator | DEFAULT |
| K-137 | Tanggal acuan laporan | PR, paket, dan PO memakai tanggal dibuat. Umur proses memakai tanggal pertama diajukan. Invoice memakai tanggal invoice, pembayaran memakai tanggal bayar, anggaran memakai tahun, dan kontrak dihitung bila masa berlakunya mengenai periode. Batas hari mengikuti zona waktu perusahaan | DEFAULT |
| K-138 | Nominal saat disaring | Bila laporan disaring per divisi atau kategori, hanya bagian yang cocok yang dijumlah. Kategori induk mencakup turunannya. Nilai kontrak tidak dibagi | DEFAULT |
| K-139 | Penghematan dan umur proses | Penghematan membandingkan estimasi PR dan nilai PO, keduanya sebelum pajak, dan hanya untuk PO yang sudah disetujui. Umur proses dihitung dalam hari kalender dari pengajuan pertama sampai PO pertama disetujui. Revisi PR tidak mengulang hitungan | DEFAULT |
| K-140 | Angka saat ini di dashboard | Tender aktif, kontrak akan berakhir, vendor aktif, dan daftar "Perlu ditindak" mengabaikan saringan tahun. "Akan berakhir" memakai pengingat kontrak terjauh | DEFAULT |
| K-141 | Ekspor lewat antrean | Excel di atas 1.000 baris (dapat diatur) dan PDF di atas 100 baris dibuat di latar belakang. PDF dibatasi 1.000 baris karena memori, sedangkan Excel tidak. Maksimal tiga ekspor antrean per pengguna | DEFAULT |
| K-142 | Akses hasil ekspor | Hanya pemohon yang dapat mengunduh, dan hanya selama masih berhak atas laporannya. Berkas dihapus setelah 7 hari (dapat diatur). Jejak ekspor tetap ada di audit | DEFAULT |
| K-143 | Kredensial akun demo | Selama DEMO_MODE menyala, kata sandi dan 2FA akun `@demo.test` terkunci karena dipakai bersama. Akun yang dibuat pengunjung tidak dibatasi | DEFAULT |
| K-144 | Reset demo | Setiap hari pukul 02.00 WIB, menghapus semua data dan berkas lalu menjalankan seeder. Ditolak bila DEMO_MODE mati di lingkungan mana pun, atau bila database berisi akun yang tidak dibuat DemoSeeder | DEFAULT |
| K-145 | Siapa yang boleh membuka wizard instalasi | Hanya pemegang `INSTALL_TOKEN` di `.env` (minimal 16 karakter). Lima kali salah mengunci alamat IP selama 15 menit. Tanpa kode ini, orang pertama yang menemukan alamat server dapat mengambil alih instalasi | DEFAULT |
| K-146 | Kapan wizard terkunci | Sejak ada akun atau catatan di `installations`, dan `/install` menjawab 404. Instalasi yang sudah berjalan sebelum versi 0.7 langsung terkunci. `app:create-admin` tetap tersedia sebagai jalan lain | DEFAULT |
| K-147 | Data impor yang kodenya sudah ada | Menjadi baris gagal, tidak menimpa. Impor hanya untuk menambah data awal | DEFAULT |
| K-148 | Vendor hasil impor | Masuk sebagai pendaftar dan tetap harus melengkapi dokumen serta diverifikasi. Impor tidak melewati verifikasi vendor | DEFAULT |
| K-149 | Batas baris impor | 500 untuk pengguna dan vendor karena setiap akun memerlukan hash kata sandi, 1.000 untuk jenis lain. Data yang lebih besar dibagi ke beberapa berkas | DEFAULT |
| K-150 | Cara kerja pratinjau | Menjalankan Action yang sama lalu membatalkan transaksinya, sehingga hasilnya sama dengan impor sebenarnya. Saat impor, setiap baris memakai transaksi sendiri. Baris yang gagal tidak membatalkan yang lain, dan impor yang terhenti dilanjutkan dari baris berikutnya | DEFAULT |
| K-151 | Hak impor | Sama dengan hak membuat datanya satu per satu, dan diperiksa lagi saat antrean berjalan. Super Administrator mengimpor divisi, pengguna, dan barang, Procurement vendor, Finance anggaran | DEFAULT |
| K-152 | Bagian profil yang diterapkan | Identitas dan server email tidak dipilih dari awal karena milik satu perusahaan. Logo dan kata sandi SMTP tidak pernah ikut | DEFAULT |
| K-153 | Data yang sudah ada saat profil diterapkan | Kode yang sama diperbarui dan yang tidak disebut dibiarkan. Matriks persetujuan dan kriteria kinerja diganti seluruhnya, karena campuran dua matriks atau dua susunan bobot tidak bermakna | DEFAULT |
| K-154 | Penyetuju perorangan di profil | Ditulis dengan alamat email. Profil ditolak bila email itu tidak ada di instalasi tujuan. Karena itu berkas profil dapat memuat email pegawai | DEFAULT |
| K-155 | Penomoran versi | Versi semantik. Sebelum 1.0, kenaikan angka kedua boleh mengubah kontrak Extensions, dan Extension yang tidak cocok menghentikan aplikasi dengan pesan jelas. Rilis serah terima menjadi 1.0.0 | DEFAULT |
| K-156 | Kembali ke versi lama | `app:update` menolak kode yang lebih lama daripada database. Jalan kembalinya adalah memulihkan cadangan | DEFAULT |
| K-157 | Data referensi saat pembaruan | Hanya ditambah, tidak menimpa. Jenis dokumen yang semua aturan matriksnya dihapus mendapat aturan bawaan lagi, karena tanpa aturan dokumennya tidak dapat diajukan | DEFAULT |
| K-158 | Siapa yang membuat token API | Hanya pemilik akunnya, dengan memasukkan kata sandi. Administrator dapat melihat dan mencabut, tetapi tidak dapat membuat token atas nama orang lain | DEFAULT |
| K-159 | Hak dan masa berlaku token | Cakupan token dan izin pemilik sama-sama diperiksa. Bawaannya hanya Super Administrator dan Finance yang boleh membuat token. Masa berlaku wajib, paling lama 365 hari (dapat diatur), dan maksimal 10 token aktif per akun. Mengganti kata sandi tidak mencabut token agar integrasi tidak berhenti mendadak | DEFAULT |
| K-160 | Isi API | Ditambah baca barang dan anggaran, karena sistem lain memerlukan ID-nya untuk menulis. Nominal dan jumlah dikirim sebagai teks agar tidak dibulatkan. Data di luar hak menjawab 404 | DEFAULT |
| K-161 | Pembuatan dokumen OpenAPI | Dibuat dari definisi field yang sama dengan jawabannya, sehingga keduanya tidak dapat berbeda. dedoc/scramble tidak jadi dipakai | DEFAULT |
| K-162 | Persetujuan dan penawaran lewat API | Tidak tersedia. Pemisahan wewenang (PRD 2) dan segel penawaran (PRD 4.6) hanya punya satu jalan masuk | DEFAULT |
| K-163 | Pembayaran lewat API | Bukti bayar wajib diunggah, sama seperti di layar | DEFAULT |
| K-164 | Bentuk backup | Dienkripsi dengan kata sandi tersendiri, dibuka ulang setelah dibuat, lalu disalin ke luar server. Cadangan yang hanya ada di server dianggap bermasalah. `APP_KEY` tidak ikut cadangan | DEFAULT |
| K-165 | Pemberitahuan backup | `backup:check` berjalan setiap hari hanya di production dan bukan mode demo. Administrator diberi tahu bila cadangan gagal, lebih dari 26 jam, atau tidak ada di luar server | DEFAULT |
| K-166 | Content-Security-Policy | Skrip dan koneksi ke server lain dilarang. Skrip sebaris dan eval tetap diizinkan karena dibutuhkan Livewire dan Alpine | DEFAULT |
| K-167 | Data uji kinerja | Data demo digandakan dengan SQL di database `eprocurement_test_*`, bukan lewat Action, karena 10.000 PO lewat Action memerlukan beberapa jam. Database itu hanya untuk mengukur waktu | DEFAULT |
| K-168 | Image Redis | Memakai Valkey 8 (BSD). Redis versi terbaru tidak lagi berlisensi permisif, sedangkan protokolnya sama | DEFAULT |
| K-169 | Migrasi di Docker | Dijalankan pengelola lewat `app:update`, tidak otomatis saat container menyala, agar cadangan dapat dibuat lebih dulu | DEFAULT |
| K-170 | Arti "pembuat dokumen" (PRD 2) | Semua yang mengubah isinya, bukan hanya yang pertama membuka. Mereka tidak dapat menyetujui versi yang disuntingnya. Penyunting PO tidak dapat mencatat penerimaannya, dan siapa pun yang menyentuh penerimaan tidak dapat menyetujui invoicenya, selama umur PO. Dokumen sebelum pembaruan tidak diisi mundur | DEFAULT |
| K-171 | PO yang semua barangnya ditolak atau diretur | Statusnya kembali dikonfirmasi vendor, sehingga penggantinya dapat dikirim. Bila tidak dilanjutkan, PO ditutup dan komitmennya dilepas. Pembatalan tetap dilarang karena sudah ada penerimaan (M10) | DEFAULT |
| K-172 | Font Inter bawaan Filament berlisensi OFL-1.1, di luar daftar lisensi CLAUDE.md | Diterima. Lisensinya mengizinkan pemakaian komersial dan penyertaan, dan font tidak diubah. Dicatat di LICENSES.md | DEFAULT |
| K-173 | Sisa PR yang tidak jadi dipesan (PRD 4.3) | Petugas pengadaan dan Procurement Manager menutupnya dengan alasan wajib. PR yang sudah dipesan sebagian menjadi dipesan, dan PR yang belum dipesan sama sekali setelah pemenang ditetapkan menjadi dibatalkan. Ditolak selama masih ada PO yang belum disetujui, pengadaan yang berjalan, atau kontrak yang belum selesai. Penutupan tidak dapat dibuka lagi. Pemakaian rencana ikut berkurang, sedangkan estimasi di laporan PR tetap nilai awal | DISETUJUI (01-01-2027) untuk wewenang dan alasan wajib, rincian lainnya DEFAULT |
| K-174 | MariaDB untuk uji coba | MySQL 8.4 tetap satu-satunya database yang didukung untuk production. Karena shared hosting umumnya memakai MariaDB, koneksi `mysql` mematikan `innodb_snapshot_isolation` di MariaDB 11.6.2 ke atas agar penguncian baris sama dengan MySQL. Diuji di MariaDB 11.8. CI hanya menguji MySQL |

## C. Risiko

| Risiko | Dampak | Penanganan |
|---|---|---|
| Selisih anggaran karena akses bersamaan, revisi PO, atau pembulatan | Tinggi | Ledger hanya tambah, kunci baris, kunci idempoten, uji proses paralel di MySQL asli, rekonsiliasi |
| Kebocoran harga sebelum pembukaan | Tinggi | Satu pintu baca, enkripsi, uji kebocoran di tiap jalur keluar |
| `APP_KEY` hilang | Tinggi | Prosedur cadangan kunci terpisah, dicek saat uji restore |
| Kombinasi modul dan pengaturan melebar | Tinggi | Uji alur penuh per modul yang dimatikan dijalankan sejak modulnya jadi, bukan menunggu Fase 7 |
| Asumsi PRD ditolak klien pertama | Sedang | Nilai dapat diatur. Konfirmasi matriks, pajak, dan format dokumen sebelum Fase 3 |
| Kode sumber di tangan klien membuat versi bercabang | Sedang | Extensions, versi semantik, CHANGELOG |
| dompdf terbatas untuk tata letak rumit | Sedang | Uji contoh kop dan PO klien pada awal Fase 3 |
