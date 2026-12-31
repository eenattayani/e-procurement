# Audit terhadap PRD

Tanggal 1 Januari 2027, branch `fase-8`, versi 1.0.0. Pemeriksaan membaca seluruh `app/Domain`, API, berkas privat, modul, dan panel vendor, lalu menjalankan test. Klaim di PROGRESS.md tidak dipakai sebagai bukti.

## Ringkasan

- Ditemukan tiga masalah tingkat tinggi. Ketiganya sudah diperbaiki dan punya test yang gagal sebelum perbaikan.
- Tidak ditemukan kebocoran harga penawaran atau data antar vendor, dan pada uji akses bersamaan tidak ada pemakaian ganda.
- Tersisa satu masalah sedang dan dua rendah. Ketiganya belum diperbaiki.
- Docker, pengiriman backup ke luar server, 50 pengguna bersamaan, dan browser selain Chrome belum pernah dibuktikan.

## Temuan

Urut dari yang paling parah. Test ada di folder [tests/Feature/Audit](../tests/Feature/Audit).

| ID | Tingkat | Masalah | Status | Test |
|---|---|---|---|---|
| A-02 | Tinggi | Orang yang menyunting isi PO, kontrak, paket RFQ/tender, atau penilaian vendor dapat menyetujui dokumen itu, asalkan dibuka dan diajukan orang lain. Melanggar PRD 2 butir 1 | Diperbaiki | [ContributorTest](../tests/Feature/Audit/ContributorTest.php), [VendorEvaluationTest](../tests/Feature/Performance/VendorEvaluationTest.php) |
| A-03 | Tinggi | Penyunting PO dapat mencatat penerimaannya. Orang yang mengubah, memeriksa lalu dibuka ulang, atau membatalkan penerimaan dapat menyetujui invoicenya. Melanggar PRD 2 butir 2 dan 3 | Diperbaiki | [ContributorTest](../tests/Feature/Audit/ContributorTest.php) |
| A-01 | Tinggi | PO yang semua barangnya ditolak atau diretur tidak dapat ditutup, dibatalkan, maupun direvisi. Komitmen anggarannya tertahan selamanya | Diperbaiki | [StuckOrderTest](../tests/Feature/Audit/StuckOrderTest.php) |
| A-04 | Sedang | Bila PR baru dipesan sebagian dan sisanya tidak jadi dibeli, cadangan anggaran sisanya tidak dapat dilepas | Terbuka | [SpecialChecksTest](../tests/Feature/Audit/SpecialChecksTest.php) |
| A-05 | Rendah | Masa berlaku penawaran diperiksa dengan tanggal UTC. Antara pukul 00.00 dan 07.00 WIB, tanggal kemarin masih diterima. Isian jaminan memakai pola yang sama | Terbuka | [SpecialChecksTest](../tests/Feature/Audit/SpecialChecksTest.php) |
| A-06 | Rendah | Laporan rencana dan realisasi yang disaring dengan kategori induk tidak memuat kategori turunannya. Laporan lain memuatnya (K-138) | Terbuka | [SpecialChecksTest](../tests/Feature/Audit/SpecialChecksTest.php) |

Test untuk temuan terbuka mencatat perilaku sekarang, jadi test itu lulus. Test itu harus diganti saat masalahnya diperbaiki.

### Perbaikan

**A-02 dan A-03.** Tabel baru `document_contributors` mencatat setiap orang yang mengubah isi dokumen ([DocumentContributors](../app/Domain/Approval/DocumentContributors.php)). Mesin approval mengecualikan mereka, termasuk lewat delegasi. Untuk persetujuan, larangan berlaku pada versi yang disuntingnya. Untuk penerimaan dan invoice, larangan berlaku selama umur PO (K-170).

Dokumen yang sudah ada sebelum pembaruan tidak punya catatan penyunting lama. Riwayatnya tetap dapat dibaca di audit trail.

Test penilaian vendor yang lama ikut diubah, karena mengharapkan manajer menyetujui penilaian yang nilainya ia isi sendiri. Sekarang test itu menuntut penolakan.

**A-01.** PO terkonfirmasi dapat ditutup bila pernah ada penerimaan yang disahkan ([ClosePurchaseOrder](../app/Domain/Ordering/Actions/ClosePurchaseOrder.php)). PO tanpa penerimaan tetap diarahkan ke pembatalan (K-171).

### Catatan tanpa pelanggaran PRD

- Petugas dapat mengubah nama dan NPWP vendor aktif tanpa verifikasi ulang. PRD hanya mewajibkannya untuk rekening bank.
- Berkas penawaran yang diunggah tetapi belum dikirim berada di folder sementara Livewire di disk privat tanpa enkripsi, sampai dibersihkan. Aplikasi tidak menampilkannya, tetapi pemegang akses server dapat membacanya.
- Pengajuan PO mengunci PR sebelum kontrak, sedangkan Action lain mengunci kontrak lebih dulu. Secara teori bisa terjadi deadlock. Transaksi diulang tiga kali, dan masalahnya belum pernah muncul dalam test.

## Uji khusus

| Uji | Hasil | Bukti |
|---|---|---|
| Vendor mengakses data, file, dan API vendor lain | Aman. PO, penerimaan, invoice, kontrak, dan setiap berkas ditolak. API menolak akun vendor | [SpecialChecksTest](../tests/Feature/Audit/SpecialChecksTest.php), [IsolationTest](../tests/Feature/Vendor/IsolationTest.php), [VendorPortalTest](../tests/Feature/Sourcing/VendorPortalTest.php), [ApiAccessTest](../tests/Feature/Api/ApiAccessTest.php) |
| Harga terbaca sebelum batas waktu | Aman di layar, API, ekspor, log, notifikasi, email, dan audit, juga untuk Super Administrator | [SpecialChecksTest](../tests/Feature/Audit/SpecialChecksTest.php), [SealedBidTest](../tests/Feature/Sourcing/SealedBidTest.php), [TenderOpeningTest](../tests/Feature/Tendering/TenderOpeningTest.php), [ReportExportTest](../tests/Feature/Reporting/ReportExportTest.php), [ApiDataTest](../tests/Feature/Api/ApiDataTest.php) |
| Menyetujui dokumen sendiri, termasuk delegasi | Pembuat dan pengaju sudah ditolak sejak awal. Penyunting lolos (A-02, A-03), kini ditolak | [ContributorTest](../tests/Feature/Audit/ContributorTest.php), [SelfApprovalTest](../tests/Feature/Approval/SelfApprovalTest.php), [DelegationTest](../tests/Feature/Approval/DelegationTest.php) |
| Dua proses memakai anggaran, nomor, atau sisa PO yang sama | Aman, diuji dengan proses terpisah | [Concurrency](../tests/Concurrency) |
| Penerimaan parsial, retur, dan invoice bertahap | Jumlah, tagihan, dan saldo anggaran tetap cocok sampai PO ditutup | [FulfillmentTest](../tests/Feature/Audit/FulfillmentTest.php) |
| Perubahan PO setelah sebagian diterima | Revisi, pembatalan, dan penyuntingan ditolak. Yang tersedia hanya penutupan. PO yang semua barangnya kembali sempat macet (A-01), kini dapat ditutup | [FulfillmentTest](../tests/Feature/Audit/FulfillmentTest.php), [StuckOrderTest](../tests/Feature/Audit/StuckOrderTest.php) |
| Dua profil klien dan modul opsional dimatikan (PRD 9.4) | Berjalan benar, satu per satu maupun semua sekaligus | [TwoInstallationsTest](../tests/Feature/Installation/TwoInstallationsTest.php), [FlowWithoutModuleTest](../tests/Feature/Support/FlowWithoutModuleTest.php), [SpecialChecksTest](../tests/Feature/Audit/SpecialChecksTest.php) |
| Nama atau aturan klien di kode inti | Tidak ada. `app/Extensions` hanya berisi README | [ArchTest](../tests/Arch/ArchTest.php), pencarian teks |
| Kesamaan angka dashboard, laporan, dan ekspor | Sama, dan cocok dengan database. Perbedaan saringan kategori pada laporan rencana dicatat di A-06 | [SpecialChecksTest](../tests/Feature/Audit/SpecialChecksTest.php), [ReportNumbersTest](../tests/Feature/Reporting/ReportNumbersTest.php) |

Invoice yang totalnya melebihi penerimaan ditandai tidak cocok dan dapat disetujui dengan alasan serta persetujuan Procurement Manager. Ini sesuai PRD 4.7, jadi bukan temuan.

## Status fitur

"Lengkap" berarti kodenya ada dan test jalur berhasil, gagal, serta tanpa izin lulus. "Sebagian" berarti ada bagian yang kurang atau belum terbukti.

### Peran dan alur (PRD 2 dan 3)

| Fitur | Status | Kode | Test |
|---|---|---|---|
| Peran dan izin | Lengkap | [Administration](../app/Domain/Administration) | [UserManagementTest](../tests/Feature/Administration/UserManagementTest.php), [PanelAccessTest](../tests/Feature/Administration/PanelAccessTest.php) |
| Pemisahan wewenang butir 1 sampai 3 | Lengkap setelah A-02 dan A-03 | [SegregationOfDuties](../app/Domain/Approval/SegregationOfDuties.php) | [ContributorTest](../tests/Feature/Audit/ContributorTest.php), [SelfApprovalTest](../tests/Feature/Approval/SelfApprovalTest.php), [InvoiceMatchingTest](../tests/Feature/Invoicing/InvoiceMatchingTest.php), [ReceiptAccessTest](../tests/Feature/Receiving/ReceiptAccessTest.php) |
| Bebas konflik kepentingan evaluator | Lengkap | [DeclareConflict](../app/Domain/Evaluation/Actions/DeclareConflict.php) | [EvaluationTest](../tests/Feature/Evaluation/EvaluationTest.php), [TenderOpeningTest](../tests/Feature/Tendering/TenderOpeningTest.php) |
| Alur utama sampai pembayaran dan penilaian | Lengkap | [Requisition](../app/Domain/Requisition) sampai [Performance](../app/Domain/Performance) | [FlowWithoutModuleTest](../tests/Feature/Support/FlowWithoutModuleTest.php) |
| Pemilihan metode dan penggantiannya | Lengkap | [Requisition](../app/Domain/Requisition) | [MethodTest](../tests/Feature/Requisition/MethodTest.php) |
| Matriks approval | Lengkap | [Approval](../app/Domain/Approval) | [ApprovalEngineTest](../tests/Feature/Approval/ApprovalEngineTest.php) |

### Aturan lintas modul (PRD 4)

| Fitur | Status | Kode | Test |
|---|---|---|---|
| 4.1 Status dokumen dan transisi | Lengkap | Enum dan Action di tiap modul | [StuckOrderTest](../tests/Feature/Audit/StuckOrderTest.php) dan test tiap modul |
| 4.2 Approval, revisi, delegasi | Lengkap | [Approval](../app/Domain/Approval) | [ApprovalEngineTest](../tests/Feature/Approval/ApprovalEngineTest.php), [DelegationTest](../tests/Feature/Approval/DelegationTest.php) |
| 4.3 Anggaran | Sebagian. Sisa cadangan PR tidak dapat dilepas (A-04) | [Budget](../app/Domain/Budget) | [BudgetTest](../tests/Feature/Budget/BudgetTest.php), [BudgetConcurrencyTest](../tests/Concurrency/BudgetConcurrencyTest.php) |
| 4.4 Uang dan pajak | Lengkap | [Money](../app/Support/Money) | [MoneyTest](../tests/Unit/MoneyTest.php), [MasterDataTest](../tests/Feature/Master/MasterDataTest.php) |
| 4.5 Penomoran | Lengkap | [Numbering](../app/Support/Numbering) | [NumberingTest](../tests/Feature/Support/NumberingTest.php), [DocumentNumberConcurrencyTest](../tests/Concurrency/DocumentNumberConcurrencyTest.php) |
| 4.6 Penawaran tersegel | Lengkap | [Sourcing](../app/Domain/Sourcing), [Tendering](../app/Domain/Tendering) | [SealedBidTest](../tests/Feature/Sourcing/SealedBidTest.php), [TenderOpeningTest](../tests/Feature/Tendering/TenderOpeningTest.php) |
| 4.7 Three-way matching | Lengkap | [InvoiceMatching](../app/Domain/Invoicing/InvoiceMatching.php) | [InvoiceMatchingTest](../tests/Feature/Invoicing/InvoiceMatchingTest.php), [FulfillmentTest](../tests/Feature/Audit/FulfillmentTest.php) |
| 4.8 Dokumen dan audit | Lengkap | [Files](../app/Support/Files), [Audit](../app/Support/Audit) | [PrivateFilesTest](../tests/Feature/Support/PrivateFilesTest.php), [AuditTest](../tests/Feature/Support/AuditTest.php) |

### Modul (PRD 5)

| Modul | Status | Kode | Test |
|---|---|---|---|
| M01 Dashboard | Lengkap | [Widgets](../app/Filament/Admin/Widgets) | [ReportNumbersTest](../tests/Feature/Reporting/ReportNumbersTest.php), [ReportScreenTest](../tests/Feature/Reporting/ReportScreenTest.php) |
| M02 Planning | Lengkap | [Planning](../app/Domain/Planning) | [PlanTest](../tests/Feature/Planning/PlanTest.php), [PlanImportTest](../tests/Feature/Planning/PlanImportTest.php) |
| M03 Purchase Requisition | Lengkap | [Requisition](../app/Domain/Requisition) | [RequisitionTest](../tests/Feature/Requisition/RequisitionTest.php) |
| M04 Approval | Lengkap setelah A-02 | [Approval](../app/Domain/Approval) | [SelfApprovalTest](../tests/Feature/Approval/SelfApprovalTest.php), [DelegationTest](../tests/Feature/Approval/DelegationTest.php) |
| M05 Vendor | Lengkap | [Vendor](../app/Domain/Vendor) | [VerificationTest](../tests/Feature/Vendor/VerificationTest.php), [EligibilityTest](../tests/Feature/Vendor/EligibilityTest.php), [BlacklistTest](../tests/Feature/Vendor/BlacklistTest.php), [ProfileTest](../tests/Feature/Vendor/ProfileTest.php) |
| M06 Portal vendor | Lengkap | [Vendor](../app/Filament/Vendor) | [IsolationTest](../tests/Feature/Vendor/IsolationTest.php), [RegistrationTest](../tests/Feature/Vendor/RegistrationTest.php), [VendorPortalTest](../tests/Feature/Sourcing/VendorPortalTest.php) |
| M07 E-Sourcing dan RFQ | Lengkap. Tanggal masa berlaku tercatat di A-05 | [Sourcing](../app/Domain/Sourcing) | [PackageTest](../tests/Feature/Sourcing/PackageTest.php), [CommunicationTest](../tests/Feature/Sourcing/CommunicationTest.php), [PurchaseOrderTest](../tests/Feature/Ordering/PurchaseOrderTest.php) |
| M08 E-Tendering | Lengkap | [Tendering](../app/Domain/Tendering) | [TenderPreparationTest](../tests/Feature/Tendering/TenderPreparationTest.php), [TenderOpeningTest](../tests/Feature/Tendering/TenderOpeningTest.php), [TenderResultTest](../tests/Feature/Tendering/TenderResultTest.php) |
| M09 Evaluasi penawaran | Lengkap | [Evaluation](../app/Domain/Evaluation) | [EvaluationTest](../tests/Feature/Evaluation/EvaluationTest.php), [EvaluationCalculatorTest](../tests/Unit/EvaluationCalculatorTest.php) |
| M10 Purchase Order | Lengkap setelah A-01 | [Ordering](../app/Domain/Ordering) | [PurchaseOrderTest](../tests/Feature/Ordering/PurchaseOrderTest.php), [DirectPurchaseTest](../tests/Feature/Ordering/DirectPurchaseTest.php), [DocumentTest](../tests/Feature/Ordering/DocumentTest.php), [OrderConcurrencyTest](../tests/Concurrency/OrderConcurrencyTest.php) |
| M11 Kontrak | Lengkap | [Contract](../app/Domain/Contract) | [ContractTest](../tests/Feature/Contract/ContractTest.php), [ContractScreenTest](../tests/Feature/Contract/ContractScreenTest.php) |
| M12 Penerimaan | Lengkap | [Receiving](../app/Domain/Receiving) | [ReceiptTest](../tests/Feature/Receiving/ReceiptTest.php), [ReceiptAccessTest](../tests/Feature/Receiving/ReceiptAccessTest.php), [FulfillmentConcurrencyTest](../tests/Concurrency/FulfillmentConcurrencyTest.php) |
| M13 Invoice | Lengkap. Pembayaran yang salah catat belum dapat dibatalkan (K-132) | [Invoicing](../app/Domain/Invoicing) | [InvoiceSubmissionTest](../tests/Feature/Invoicing/InvoiceSubmissionTest.php), [InvoiceMatchingTest](../tests/Feature/Invoicing/InvoiceMatchingTest.php), [InvoicePaymentTest](../tests/Feature/Invoicing/InvoicePaymentTest.php) |
| M14 Kinerja vendor | Lengkap | [Performance](../app/Domain/Performance) | [VendorEvaluationTest](../tests/Feature/Performance/VendorEvaluationTest.php) |
| M15 Laporan | Sebagian. Saringan kategori di laporan rencana (A-06) | [Reporting](../app/Domain/Reporting) | [ReportNumbersTest](../tests/Feature/Reporting/ReportNumbersTest.php), [ReportExportTest](../tests/Feature/Reporting/ReportExportTest.php) |
| M16 Administrasi | Lengkap | [Administration](../app/Domain/Administration), [Master](../app/Domain/Master), [Support](../app/Support) | [UserManagementTest](../tests/Feature/Administration/UserManagementTest.php), [MasterDataTest](../tests/Feature/Master/MasterDataTest.php), [SettingsTest](../tests/Feature/Support/SettingsTest.php), [BackupTest](../tests/Feature/Support/BackupTest.php) |
| REST API v1 | Lengkap | [Integration](../app/Domain/Integration) | [ApiAccessTest](../tests/Feature/Api/ApiAccessTest.php), [ApiDataTest](../tests/Feature/Api/ApiDataTest.php), [ApiTokenTest](../tests/Feature/Api/ApiTokenTest.php) |

### Nonfungsional (PRD 6)

| Kebutuhan | Status | Bukti atau kekurangan |
|---|---|---|
| Kapasitas 50 pengguna bersamaan | Belum | Tidak ada uji beban dengan banyak pengguna |
| Halaman daftar di bawah 2 detik dengan 10.000 PO | Sebagian | Alat ukur ada di [Load](../tests/Load). Angka di PROGRESS.md diukur dengan satu pengguna dan tidak diulang dalam audit ini |
| Keamanan aplikasi | Lengkap | [OwaspTest](../tests/Feature/Security/OwaspTest.php), [LoginTest](../tests/Feature/Administration/LoginTest.php). Uji penetrasi pihak ketiga belum dilakukan |
| Bahasa dan format | Lengkap | [id](../lang/id), [MoneyTest](../tests/Unit/MoneyTest.php) |
| Browser dan layar 360 px | Sebagian | Tidak ada test browser. Firefox, Safari, dan Edge belum dicoba |
| Backup harian di luar server | Sebagian | Pemeriksaan status dan hasil restore diuji di [BackupTest](../tests/Feature/Support/BackupTest.php). Pengiriman lewat rclone belum pernah dicoba |
| Docker Compose (CLAUDE.md) | Sebagian | Berkasnya ada, tetapi image belum pernah dibangun atau dijalankan. CI juga belum pernah berjalan |

### Data demo dan produk untuk banyak klien (PRD 7 dan 9)

| Fitur | Status | Kode | Test |
|---|---|---|---|
| Data dan mode demo | Lengkap | [seeders](../database/seeders) | [DemoSeederTest](../tests/Feature/Demo/DemoSeederTest.php), [DemoModeTest](../tests/Feature/Demo/DemoModeTest.php) |
| 9.1 Pengaturan, template, dan field tambahan | Lengkap | [Support](../app/Support) | [SettingsTest](../tests/Feature/Support/SettingsTest.php), [TemplatesTest](../tests/Feature/Support/TemplatesTest.php), [CustomFieldsTest](../tests/Feature/Support/CustomFieldsTest.php) |
| 9.1 Modul opsional | Lengkap | [Modules](../app/Support/Modules) | [ModulesTest](../tests/Feature/Support/ModulesTest.php), [FlowWithoutModuleTest](../tests/Feature/Support/FlowWithoutModuleTest.php) |
| 9.2 Wizard, impor, dan profil konfigurasi | Lengkap | [Installation](../app/Domain/Installation) | [InstallWizardTest](../tests/Feature/Installation/InstallWizardTest.php), [DataImportTest](../tests/Feature/Installation/DataImportTest.php), [ConfigurationProfileTest](../tests/Feature/Installation/ConfigurationProfileTest.php) |
| 9.3 Extensions dan versi | Lengkap | [Extensions](../app/Extensions) | [ExtensionTest](../tests/Feature/Installation/ExtensionTest.php), [UpdateTest](../tests/Feature/Installation/UpdateTest.php) |
| 9.4 Kriteria terima | Lengkap | | [TwoInstallationsTest](../tests/Feature/Installation/TwoInstallationsTest.php), [FlowWithoutModuleTest](../tests/Feature/Support/FlowWithoutModuleTest.php), [CleanInstallationTest](../tests/Feature/Installation/CleanInstallationTest.php) |

## Hasil perintah kualitas

| Perintah | Hasil |
|---|---|
| `php artisan migrate:fresh --seed` | Lulus, pada database test lokal |
| `php artisan test` | Lulus. 1.020 test dan 10.073 assertion dalam 661 detik, dijalankan paralel dengan 4 proses. Test A-06 ditambahkan sesudahnya dan lulus saat dijalankan tersendiri |
| `vendor/bin/phpstan analyse` | Tidak ada galat |
| `vendor/bin/pint --test` | Lulus |
| `npm run build` | Berhasil |
| `composer audit` | Tidak ada celah yang dilaporkan |

Sebelum perubahan, 996 test yang ada juga lulus. Masalah A-01 sampai A-03 tidak terlihat karena belum ada test yang memeriksanya, dan satu test justru membenarkan perilaku A-02.

## Sisa pekerjaan

1. **A-04:** sediakan penutupan sisa PR yang melepas cadangannya. Perlu keputusan siapa yang berwenang dan status akhirnya.
2. **A-05 dan A-06:** samakan tanggal dengan zona waktu perusahaan, dan saringan kategori dengan laporan lain.
3. Bangun dan jalankan image Docker, lalu jalankan CI.
4. Coba pengiriman backup lewat rclone dan restore dari salinan di luar server.
5. Uji 50 pengguna bersamaan, serta Firefox, Safari, dan Edge.
6. Uji penetrasi pihak ketiga sebelum dipakai dengan data asli.
