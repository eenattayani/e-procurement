# Arsitektur E-Procurement

Status: **disetujui 30-12-2026**. Aturan bisnis mengikuti [PRD.md](PRD.md). Kode `K-xx` merujuk ke [DECISIONS.md](DECISIONS.md).

## 1. Lingkungan dan paket

### 1.1 Hasil pemeriksaan komputer (30-12-2026)

| Alat | Ditemukan | Kebutuhan | Kesimpulan |
|---|---|---|---|
| PHP | 8.4.29 ZTS di `C:\xampp\php`, **tanpa `php.ini`** | 8.4 | Versi cocok. Ekstensi `openssl, curl, mbstring, fileinfo, intl, zip, gd, pdo_mysql, sodium, exif` tersedia dan berhasil dimuat, tetapi belum diaktifkan |
| Composer | 2.6.5 (2023) | versi 2 terbaru | Memunculkan peringatan deprecation di PHP 8.4. Uji resolusi memakai 2.11.4 |
| Node / npm | 22.20.0 / 10.9.3 | Vite 8 butuh Node 20.19+ atau 22.12+ | Cocok |
| MySQL | Port 3306 dipakai **MariaDB 10.4.28** (XAMPP). Laragon memuat MySQL 8.0.30 | MySQL 8.4 | **Belum tersedia** (K-01) |
| Git | 2.42.0 | - | Cocok |
| Docker | Tidak terpasang. WSL 2 ada | Docker Compose | Belum tersedia, sehingga berkas Docker baru diperiksa secara statis |
| Disk | C: sisa 12 GB (92% terpakai), D: sisa 121 GB | - | Simpan data dan alat di D: |

### 1.2 Kompatibilitas paket

Diuji dengan menyelesaikan seluruh dependensi sekaligus lewat Composer (tanpa instalasi). Hasil: tidak ada konflik, dan tidak ada advisory keamanan.

| Paket | Versi di PHP 8.4 | Lisensi | Catatan |
|---|---|---|---|
| laravel/framework | 13.50.0 | MIT | PHP 8.3+ |
| filament/filament | 5.12.7 | MIT | 2FA TOTP dan kode pemulihan sudah bawaan |
| livewire/livewire | 4.4.14 | MIT | |
| spatie/laravel-permission | 8.6.7 | MIT | |
| spatie/laravel-activitylog | 5.1.9 | MIT | **PHP 8.4+**. Di PHP 8.3 turun ke 4.12.3 yang skemanya berbeda |
| laravel/sanctum | 4.5.0 | MIT | |
| barryvdh/laravel-dompdf | 3.1.2 | MIT | Membawa `dompdf` (LGPL-2.1), `php-font-lib` (LGPL-2.1+), `php-svg-lib` (LGPL-3.0+) |
| openspout/openspout | 4.33.3 | MIT | Dependensi langsung sejak Fase 2, untuk impor dan ekspor Excel |
| brick/money | 0.15.2 | MIT | Belum versi 1.0 |
| bacon/bacon-qr-code | 3.1.1 | BSD-2-Clause | QR pada PDF |
| pestphp/pest | 5.5.0 (dev) | MIT | **PHP 8.4+**. Di PHP 8.3 turun ke 4.7.8 |
| larastan/larastan | 3.16.0 (dev) | MIT | |
| laravel/pint | 1.33.0 (dev) | MIT | |
| tailwindcss / vite | 4.3.5 / 8.4.6 | MIT | |

Hanya tiga paket turunan dompdf yang berlisensi di luar MIT/BSD/Apache/ISC. Ketiganya LGPL dan dipakai tanpa modifikasi, sesuai aturan proyek.

`maatwebsite/excel` 4.0.8 juga kompatibel, tetapi tidak dipakai (K-03).

## 2. Struktur aplikasi

```
app/
  Domain/<Modul>/{Models,Enums,Actions,Policies,Events}
  Support/{Money,Files,Settings,Numbering,Modules,CustomFields,Audit,Imports,Extensions}
  Filament/{Admin,Vendor,Install}
  Http/Controllers/{Api/V1,Files}
  Extensions/<Klien>/
```

Modul domain: `Administration, Master, Vendor, Planning, Budget, Approval, Requisition, Sourcing, Evaluation, Ordering, Contract, Receiving, Invoicing, Performance, Reporting, Installation`.

```mermaid
flowchart LR
  A[Panel /admin<br/>guard web] --> P
  V[Panel /vendor<br/>guard vendor] --> P
  R[REST API v1<br/>Sanctum] --> P
  S[Seeder, impor, jadwal] --> P
  P[Policy + pemeriksaan modul] --> X[Action domain]
  X --> D[(MySQL)]
  X --> F[(Disk privat)]
  X --> E[Event setelah commit]
  E --> N[Notifikasi lewat antrean]
  E --> Y[Extensions klien]
```

Aturan inti:

1. **Action adalah satu-satunya pintu tulis.** Urutannya: periksa modul aktif, periksa izin, buka transaksi, kunci baris, periksa status asal dan aturan, tulis, catat audit, commit, lalu kirim event.
2. **Transisi status** hanya lewat Action. Setiap enum memiliki `allowedTransitions()`, dan kolom status tidak masuk `$fillable`.
3. **Urutan kunci** selalu sama untuk mencegah deadlock: dokumen induk, dokumen turunan, baris item (urut id), anggaran (urut id), lalu nomor dokumen. Transaksi diulang maksimal 3 kali bila terjadi deadlock.
4. **Notifikasi dan email** dikirim setelah commit.

## 3. ERD

Kolom umum (`id`, `created_at`, `updated_at`) dan sebagian FK ke `users` tidak digambar agar terbaca.

### 3.1 Fondasi, master, dan vendor

```mermaid
erDiagram
  divisions ||--o{ users : "anggota"
  users }o--o{ roles : "memiliki"
  roles }o--o{ permissions : "memuat"
  categories ||--o{ categories : "induk"
  categories ||--o{ items : "mengelompokkan"
  units ||--o{ items : "satuan"
  vendors ||--|{ vendor_users : "akun"
  vendors ||--o{ vendor_contacts : "kontak"
  vendors ||--o{ vendor_bank_accounts : "rekening"
  vendors ||--o{ vendor_documents : "legalitas"
  vendor_document_types ||--o{ vendor_documents : "jenis"
  vendors }o--o{ categories : "bidang usaha"
  vendors ||--o{ vendor_blacklists : "riwayat"
  private_files ||--o{ vendor_documents : "berkas"
  custom_field_definitions ||--o{ custom_field_values : "nilai"
  document_number_formats ||--o{ document_sequences : "penghitung"
```

### 3.2 Perencanaan, anggaran, PR, dan approval

```mermaid
erDiagram
  divisions ||--o{ procurement_plans : "menyusun"
  procurement_plans ||--|{ procurement_plan_items : "memuat"
  budgets ||--o{ procurement_plan_items : "mendanai"
  budgets ||--|{ budget_entries : "mutasi"
  divisions ||--o{ budgets : "memiliki"
  divisions ||--o{ purchase_requisitions : "mengajukan"
  purchase_requisitions ||--|{ purchase_requisition_items : "memuat"
  procurement_plan_items |o--o{ purchase_requisition_items : "dirujuk"
  budgets ||--o{ purchase_requisition_items : "dibebani"
  approval_rules ||--|{ approval_rule_steps : "tingkat"
  approval_requests ||--|{ approval_steps : "salinan tingkat"
  purchase_requisitions ||--o{ approval_requests : "polimorfik"
  users ||--o{ approval_delegations : "mendelegasikan"
```

### 3.3 Sourcing, penawaran, dan evaluasi

```mermaid
erDiagram
  sourcing_packages ||--|{ sourcing_items : "memuat"
  sourcing_items ||--|{ sourcing_item_sources : "gabungan"
  purchase_requisition_items ||--o{ sourcing_item_sources : "sumber"
  sourcing_packages ||--o| tender_details : "khusus tender"
  sourcing_packages ||--o{ sourcing_participants : "peserta"
  vendors ||--o{ sourcing_participants : "ikut"
  sourcing_packages ||--|{ sourcing_rounds : "putaran"
  sourcing_rounds ||--o{ bids : "penawaran"
  sourcing_participants ||--o{ bids : "mengirim"
  bids ||--|{ bid_envelopes : "sampul tersegel"
  bid_envelopes ||--o{ bid_item_prices : "hasil pembukaan"
  sourcing_items ||--o{ bid_item_prices : "harga"
  sourcing_rounds ||--o{ bid_openings : "pembukaan"
  bid_openings ||--o{ bid_opening_confirmations : "dua panitia"
  sourcing_packages ||--o{ committee_members : "panitia"
  sourcing_packages ||--o{ evaluation_criteria : "kriteria"
  committee_members ||--o{ evaluation_scores : "menilai"
  evaluation_criteria ||--o{ evaluation_scores : "nilai"
  sourcing_participants ||--o{ evaluation_scores : "dinilai"
  sourcing_participants ||--o{ evaluation_results : "hasil"
  sourcing_participants ||--o{ bid_clarifications : "klarifikasi"
  sourcing_packages ||--o{ awards : "pemenang"
  awards ||--|{ award_items : "item"
  sourcing_packages ||--o{ tender_objections : "sanggah"
```

### 3.4 PO sampai penilaian vendor

```mermaid
erDiagram
  vendors ||--o{ purchase_orders : "menerima"
  awards |o--o{ purchase_orders : "dasar"
  contracts |o--o{ purchase_orders : "payung"
  purchase_orders ||--|{ purchase_order_items : "memuat"
  purchase_orders ||--o{ purchase_order_versions : "revisi"
  purchase_order_items ||--|{ purchase_order_item_allocations : "alokasi"
  purchase_requisition_items ||--o{ purchase_order_item_allocations : "sumber"
  contracts ||--o{ contract_terms : "termin"
  contracts ||--o{ contract_amendments : "addendum"
  contracts ||--o{ guarantees : "jaminan"
  purchase_orders ||--o{ receipts : "diterima"
  receipts ||--|{ receipt_items : "memuat"
  purchase_order_items ||--o{ receipt_items : "realisasi"
  contract_terms |o--o{ receipts : "progres"
  receipt_items ||--o{ receipt_returns : "retur"
  purchase_orders ||--o{ invoices : "ditagih"
  invoices ||--|{ invoice_items : "memuat"
  purchase_order_items ||--o{ invoice_items : "tagihan"
  invoices ||--o{ document_taxes : "salinan tarif"
  purchase_orders ||--o{ document_taxes : "salinan tarif"
  invoices ||--o{ invoice_match_results : "selisih"
  invoices ||--o{ invoice_payments : "pembayaran"
  vendors ||--o{ vendor_evaluations : "dinilai"
  vendor_evaluations ||--|{ vendor_evaluation_scores : "kriteria"
```

## 4. Daftar tabel

Konvensi:

- Uang `DECIMAL(18,2)`, kuantitas `DECIMAL(15,4)`, persen `DECIMAL(7,4)`. Dihitung dengan BCMath atau brick/money.
- FK transaksi memakai `RESTRICT`. `CASCADE` hanya untuk baris milik dokumen draft.
- `UQ` = unik, `IX` = indeks, `CK` = check constraint.
- Waktu disimpan UTC, lalu ditampilkan sesuai zona waktu pengaturan.
- Kolom `status` dan `lock_version` ada di setiap dokumen transaksi.

### 4.1 Fondasi (Fase 0)

| Tabel | Kolom penting | Constraint |
|---|---|---|
| `users` | name, email, password, division_id, is_active, app_authentication_secret (terenkripsi), app_authentication_recovery_codes (terenkripsi), last_login_at | UQ email; IX division_id, is_active |
| `vendor_users` | vendor_id, name, email, password, role (owner/staff), email_verified_at, kolom 2FA, is_active | UQ email; FK vendor_id |
| `roles`, `permissions`, pivot | bawaan spatie, guard `web` | UQ (name, guard_name) |
| `activity_log` | bawaan activitylog 5 (`attribute_changes`, `properties`) ditambah ip_address, user_agent, on_behalf_of_id | IX subject, causer, event, created_at; trigger menolak UPDATE dan DELETE (K-19) |
| `login_logs` | guard, authenticatable, email, result, ip_address, user_agent, occurred_at | IX (email, occurred_at), IX occurred_at |
| `settings` | key, value (JSON), is_encrypted, updated_by | UQ key |
| `module_states` | module, is_enabled, changed_by, changed_at | UQ module |
| `custom_field_definitions` | entity (pr/vendor/po/contract), key, label, type, options, is_required, show_in_export, sort, is_active | UQ (entity, key) |
| `custom_field_values` | definition_id, entity morph, value_text, value_number, value_date, value_boolean | UQ (definition_id, entity_type, entity_id) |
| `document_number_formats` | document_type, pattern, reset_period, padding | UQ document_type |
| `document_sequences` | document_type, period_key, last_number | UQ (document_type, period_key) |
| `issued_document_numbers` | document_type, number, issued_at | UQ (document_type, number); nomor terbit tidak pernah dipakai ulang (K-33) |
| `private_files` | uuid, disk, path, original_name, mime, size, sha256, collection, owner morph, sealed_package_id, is_content_encrypted, uploader morph | UQ uuid; UQ path; IX owner |
| `installations` (Fase 7) | singleton, version, completed_at | UQ singleton, sehingga hanya ada satu baris |
| `personal_access_tokens` (Fase 8) | tokenable morph, name, token (SHA-256), abilities, last_used_at, expires_at | UQ token; IX expires_at |
| `document_templates` | code, channel (pdf/email), subject, body, version, is_active | UQ (code, channel, version) |
| `notifications`, `jobs`, `failed_jobs`, `cache`, `sessions` | bawaan Laravel | bawaan |

### 4.2 Master dan vendor (Fase 1)

| Tabel | Kolom penting | Constraint |
|---|---|---|
| `divisions` | code, name, head_user_id, is_active | UQ code. Dibuat di Fase 0 karena dirujuk `users` |
| `categories` | parent_id, code, name, type (goods/service) | UQ code |
| `units` | code, name, decimal_places | UQ code |
| `items` | code, name, category_id, unit_id, type, specification, reference_price | UQ code; IX category_id |
| `taxes` | code, name, rate, base_numerator, base_denominator (K-40), kind (addition/withholding), valid_from, valid_until | UQ (code, valid_from); CK rate >= 0 |
| `payment_terms` | code, name, due_days | UQ code |
| `holidays` | date, name | UQ date (K-15) |
| `vendor_document_types` | code, name, is_required, has_expiry | UQ code |
| `vendors` | number, name, npwp, nib, address, status, is_avl, avl_since | UQ number, npwp, nib; IX status, name |
| `vendor_contacts` | vendor_id, name, position, email, phone | FK |
| `vendor_bank_accounts` | vendor_id, bank_name, account_number (terenkripsi), account_holder, status (pending/verified/rejected/replaced), verified_by, verified_at, open_key | FK; UQ open_key: maksimal satu menunggu dan satu terverifikasi per vendor; rekening lama tetap berlaku sampai yang baru diverifikasi |
| `category_vendor` | vendor_id, category_id | PK gabungan |
| `vendor_documents` | vendor_id, type_id, number, issued_at, expires_at, status, verified_by, note, open_key | IX (vendor_id, type_id, status), IX expires_at; UQ open_key: maksimal satu menunggu dan satu terverifikasi per jenis. Berkas dirujuk lewat owner morph `private_files` |
| `vendor_blacklists` | vendor_id, reason, starts_at, ends_at, status, proposed_by, approved_by, lifted_at | IX (vendor_id, status) |
| `vendor_reminders` | subject morph, days_before, sent_at | UQ (subject, days_before), pengingat tidak ganda |

### 4.3 Perencanaan, anggaran, approval, PR (Fase 2)

| Tabel | Kolom penting | Constraint |
|---|---|---|
| `budgets` | fiscal_year, division_id, category_id, code, name, funding_source, allocated, reserved, committed, realized | UQ (fiscal_year, code); IX (fiscal_year, division_id); CK keempat saldo >= 0 |
| `budget_entries` | budget_id, type, delta_allocated, delta_reserved, delta_committed, delta_realized, source morph, source_line_id, idempotency_key, reason, causer_id | UQ idempotency_key; IX (budget_id, id), IX source; hanya tambah |
| `procurement_plans` | number, fiscal_year, division_id, revision, status, revision_reason, created_by, open_key | UQ (fiscal_year, division_id, revision); UQ open_key: satu revisi terbuka per divisi dan tahun |
| `procurement_plan_items` | plan_id, lineage (tetap sama antar revisi), category_id, budget_id, name, funding_source, estimated_amount, planned_month | UQ (plan_id, lineage); CK planned_month 1-12, estimated_amount > 0 |
| `import_batches`, `import_failures` | type, target morph (kosong untuk impor data awal), status, total, success, failed, processed_row, error, created_by, started_by, completed_at; row_number, payload, errors. Berkas lewat owner morph `private_files` | IX (batch_id, row_number), IX (type, status) |
| `approval_rules` | document_type, division_id, min_amount (eksklusif), max_amount (inklusif), is_active | IX (document_type, division_id, is_active); tumpang tindih rentang ditolak Action |
| `approval_rule_steps` | rule_id, sequence, approver_type (division_head/role/user), role_id, user_id, sla_days | UQ (rule_id, sequence) |
| `approval_requests` | document_type, approvable morph, cycle, subject, amount, division_id, status, rule_snapshot, excluded_user_ids, submitted_by, active_key (kolom generated) | UQ (approvable, cycle); UQ active_key |
| `approval_steps` | request_id, sequence, approver_type, role_id, user_id, status, acted_by, on_behalf_of_id, acted_at, sla_days, due_at, reminded_at, note | UQ (request_id, sequence); IX (status, due_at) |
| `approval_delegations` | delegator_id, delegate_id, starts_at, ends_at, document_type, reason, revoked_at | CK delegator <> delegate; IX (delegate_id, starts_at, ends_at) |
| `document_contributors` | document_type, document_id, user_id, cycle, created_at | UQ (document_type, document_id, user_id, cycle). Penyusun isi dokumen yang tidak boleh menyetujuinya (K-170) |
| `purchase_requisitions` | number, division_id, requester_id, title, priority, needed_at, is_unplanned, unplanned_reason, salinan pajak, estimated_subtotal, estimated_tax, estimated_total, is_over_budget, method, method_override_reason, copied_from_id, lock_version, status | UQ number; IX (status, created_at), IX (division_id, status) |
| `purchase_requisition_items` | requisition_id, sequence, plan_item_id, budget_id, item_id, category_id, description, specification, unit_id, quantity, estimated_price, estimated_subtotal, estimated_tax, estimated_total (dasar anggaran, K-05), sourced_quantity, ordered_quantity, closed_quantity dan closed_amount (sisa yang ditutup, K-173) | CK quantity > 0; CK ordered_quantity <= quantity |
| `procurement_method_changes` | requisition_id, from_method, to_method, reason, status, requested_by, open_key | UQ open_key: satu usulan terbuka per PR |

### 4.4 Sourcing, tender, evaluasi (Fase 3 dan 4)

| Tabel | Kolom penting | Constraint |
|---|---|---|
| `sourcing_packages` | number, type (rfq/tender), title, submission_deadline, evaluation_method, technical_weight, price_weight, technical_minimum, award_mode (package/item), status, close_reason, published_at, evaluation_locked_at, parent_package_id, lock_version. Tender: access (open/limited), envelope_mode (single/two), technical_locked_at | UQ number; CK bobot berjumlah 100; IX (type, status), IX (status, submission_deadline) |
| `tender_details` | package_id, objection_days, announced_at, objection_ends_at, completed_at | UQ package_id |
| `tender_schedules` | package_id, stage (registration/aanwijzing/opening/announcement), scheduled_at, place. Batas penawaran tetap di paket | UQ (package_id, stage) |
| `tender_addenda` | package_id, number, title, content, published_by; berkas lewat `private_files` | UQ (package_id, number) |
| `aanwijzing_records`, `aanwijzing_attendees` | held_at, place, summary, recorded_by; peserta hadir (hanya internal) | UQ package_id |
| `sourcing_items`, `sourcing_item_sources` | package_id, uraian, kuantitas; pr_item_id, quantity, released_quantity (dikembalikan ke PR) | UQ (sourcing_item_id, pr_item_id); CK released <= quantity |
| `sourcing_participants` | package_id, vendor_id, invited_at, status (invited/registered), registered_at, registered_by | UQ (package_id, vendor_id) |
| `sourcing_questions` | package_id, participant_id, question, published_question, answer, published_at | Vendor lain melihat isi tanpa identitas penanya |
| `deadline_extensions` | package_id, old_deadline, new_deadline, reason, extended_by | CK new_deadline > old_deadline |
| `sourcing_rounds`, `sourcing_round_participants` | package_id, sequence, type (initial/negotiation), deadline, opened_at, opened_by; peserta yang diundang ke putaran | UQ (package_id, sequence) |
| `bids` | round_id, participant_id, version, status (submitted/superseded/withdrawn), submitted_at, receipt_code | UQ (round_id, participant_id, version); UQ active_key: satu penawaran berlaku per peserta dan putaran |
| `bid_envelopes` | bid_id, kind (single/technical/price), ciphertext, ciphertext_sha256, opened_at, delivery_days, valid_until, note | UQ (bid_id, kind); kolom terakhir diisi saat pembukaan |
| `bid_item_prices` | envelope_id, sourcing_item_id, unit_price, quantity, discount, total | UQ (envelope_id, sourcing_item_id); hanya diisi saat pembukaan |
| `bid_clarifications` | package_id, participant_id, question, answer | Setelah pembukaan, tidak mengubah harga |
| `bid_openings` | package_id, round_id, envelope_kind, status, opened_at; berita acara lewat `private_files` | UQ (round_id, envelope_kind) |
| `bid_opening_confirmations` | opening_id, user_id, confirmed_at, ip_address | UQ (opening_id, user_id) |
| `committee_members` | package_id, user_id, conflict_declared_at, has_conflict, conflict_note, role (chair/member) | UQ (package_id, user_id) |
| `evaluation_criteria` | package_id, stage (administrative/technical), name, weight | Total bobot teknis 100 diperiksa saat publikasi |
| `evaluation_scores` | criterion_id, participant_id, member_id, score, passed, note, locked_at | UQ (criterion_id, participant_id, member_id); CK score 0-100 |
| `evaluation_results` | package_id, participant_id, sourcing_item_id, administrative_passed, technical_score, price, price_score, final_score, rank | UQ (package_id, participant_id, scope_key) |
| `awards`, `award_items` | package_id, vendor_id, proposal (urutan usulan), total, reason_not_first, status; sourcing_item_id, quantity, unit_price, discount, total, rank | UQ (package_id, vendor_id, proposal); UQ (award_id, sourcing_item_id) |
| `tender_objections` | package_id, participant_id, content, response, status, submitted_at, responded_at | IX (package_id, status) |
| `guarantees` | package_id, contract_id, owner morph (peserta, pemenang, atau kontrak), type (bid/performance), issuer, number, amount, valid_until, status | IX valid_until |

### 4.5 PO sampai kinerja vendor (Fase 3, 5, 6)

| Tabel | Kolom penting | Constraint |
|---|---|---|
| `direct_quotes` | requisition_id, vendor_id, amount, quoted_at, recorded_by. Bukti disimpan sebagai berkas privat | CK amount > 0; jumlah minimal diperiksa Action |
| `purchase_orders` | number, version, vendor_id, source (award/direct), award_id atau requisition_id, subtotal, discount, tax_base, tax_total, total, payment_term_id, delivery_at, is_over_budget, verification_token, status, created_by, contract_id | UQ number, verification_token; CK sumber sesuai source; IX (status, created_at), IX (vendor_id, status) |
| `purchase_order_versions` | purchase_order_id, version, snapshot (JSON), reason, approved_at, sent_at | UQ (purchase_order_id, version). Vendor dan PDF membaca snapshot |
| `purchase_order_items` | purchase_order_id, award_item_id, item_id, description, unit_id, quantity, unit_price, discount, line_total, tax_amount, received_quantity, invoiced_quantity | CK quantity > 0 |
| `purchase_order_item_allocations` | po_item_id, pr_item_id, budget_id, quantity, amount, committed_amount, released_reserve_amount, invoiced_quantity, realized_amount | UQ (po_item_id, pr_item_id) |
| `document_taxes` | document morph (PO/invoice), tax_id, code, name, rate, base_numerator, base_denominator, kind, base_amount, tax_amount | UQ (document, tax_id); salinan tarif |
| `contracts` | number, vendor_id, award_id, title, value, current_value, starts_at, ends_at, status | UQ number; IX (status, ends_at); CK ends_at >= starts_at |
| `contract_terms` | contract_id, sequence, name, percentage, amount, status | UQ (contract_id, sequence); total 100% diperiksa Action |
| `contract_amendments` | contract_id, number, value_change, new_ends_at, previous_value, previous_ends_at, reason, status, open_key (kolom generated) | UQ (contract_id, number); UQ open_key, satu addendum terbuka per kontrak |
| `contract_obligations`, `contract_reminders` | sequence, description, due_at, completed_at, completed_by; ends_at, days_before, sent_at | UQ (contract_id, sequence); UQ (contract_id, ends_at, days_before) |
| `receipts` | number, purchase_order_id, contract_term_id, type (goods/service), delivery_note_number, received_at, inspected_by, posted_by, status, created_by, active_term_key (kolom generated) | UQ number; UQ active_term_key, satu penerimaan berlaku per termin; IX (purchase_order_id, status) |
| `receipt_items` | receipt_id, po_item_id, quantity_received, quantity_accepted, quantity_rejected, quantity_returned, nonconformity | UQ (receipt_id, po_item_id); CK accepted + rejected = received |
| `receipt_returns` | receipt_item_id, quantity, reason, returned_at | CK quantity > 0 |
| `invoices` | number (internal, saat diajukan), vendor_invoice_number, vendor_id, purchase_order_id, contract_term_id, invoice_date, tax_invoice_number, due_at, tax_base, tax_total, total, withholding_total, payable, paid_total, mismatch_reason, return_reason, status, active_term_key (kolom generated) | UQ number; UQ (vendor_id, vendor_invoice_number); UQ active_term_key; IX (status, due_at); CK paid_total <= payable |
| `invoice_items` | invoice_id, po_item_id, quantity, unit_price, discount, line_total, tax_amount | UQ (invoice_id, po_item_id) |
| `invoice_match_results` | invoice_item_id, quantity_billable, quantity_variance, price_variance, is_matched, checked_at | UQ invoice_item_id. Hanya hasil terakhir, riwayatnya di audit |
| `invoice_payments` | invoice_id, amount, paid_at, reference, bank_account_id, recorded_by. Bukti disimpan sebagai berkas privat | UQ (invoice_id, reference); CK amount > 0 |
| `performance_criteria` | name, weight, source (quality/timeliness/manual), sequence, is_active | UQ name; total bobot 100 diperiksa Action |
| `vendor_evaluations`, `vendor_evaluation_scores` | vendor_id, period, period_start, period_end, status, total_score, grade, recommendation; criterion_id, salinan nama dan bobot, suggested_score, suggestion_basis, score, note | UQ (vendor_id, period); UQ (evaluation_id, criterion_id) |
| `report_exports` | user_id, report, format, filters, status (queued/completed/failed), row_count, error, completed_at. Hasilnya berkas privat | IX (user_id, status), IX created_at |
| `demo_markers` | created_at. Hanya terisi di instalasi peragaan | - |

## 5. Diagram status

Transisi yang tidak digambar ditolak. Untuk dokumen yang tidak punya status `revision` atau `rejected` di PRD, hasil approval mengikuti K-08.

### 5.1 PR

```mermaid
stateDiagram-v2
  [*] --> draft
  draft --> submitted : ajukan
  submitted --> revision : minta revisi
  revision --> submitted : ajukan ulang
  submitted --> rejected : tolak
  submitted --> approved : tingkat akhir setuju, reserved bertambah
  approved --> in_sourcing : masuk RFQ atau tender, atau ada draft PO
  approved --> partially_ordered : pembelian langsung sebagian
  approved --> ordered : pembelian langsung penuh
  in_sourcing --> approved : paket atau draft PO gagal atau batal
  in_sourcing --> partially_ordered : PO sebagian
  in_sourcing --> ordered : PO penuh
  partially_ordered --> ordered : sisa dipesan atau ditutup
  ordered --> partially_ordered : PO dibatalkan atau direvisi
  ordered --> in_sourcing : PO direvisi atau dibatalkan
  partially_ordered --> in_sourcing : PO direvisi atau dibatalkan
  ordered --> approved : semua PO dibatalkan
  partially_ordered --> approved : semua PO dibatalkan
  draft --> cancelled
  revision --> cancelled
  approved --> cancelled : reserved dilepas
  rejected --> [*]
  ordered --> [*]
  cancelled --> [*]
```

### 5.2 RFQ

```mermaid
stateDiagram-v2
  [*] --> draft
  draft --> published
  published --> closed : batas waktu server
  closed --> evaluation : harga dibuka
  evaluation --> award_approval : usulkan pemenang
  award_approval --> evaluation : tolak atau revisi
  award_approval --> awarded : disetujui
  closed --> failed : penawaran tidak cukup
  evaluation --> failed : tidak ada yang lulus
  draft --> cancelled
  published --> cancelled
  closed --> cancelled
  evaluation --> cancelled
  failed --> [*] : RFQ ulang memakai paket baru
  awarded --> [*]
  cancelled --> [*]
```

Putaran negosiasi berlangsung di dalam status `evaluation`, dengan batas waktu dan segel tersendiri.

### 5.3 Tender

```mermaid
stateDiagram-v2
  [*] --> draft
  draft --> published
  published --> submission_closed : batas waktu server
  submission_closed --> opened : dua panitia mengonfirmasi
  opened --> evaluation
  evaluation --> award_approval : harga sudah dibuka dan dinilai
  award_approval --> evaluation : tolak atau revisi
  award_approval --> awarded : disetujui
  awarded --> objection : diumumkan, masa sanggah aktif
  awarded --> completed : diumumkan tanpa masa sanggah
  objection --> completed : masa habis dan sanggahan terjawab
  objection --> evaluation : sanggahan diterima
  submission_closed --> failed
  evaluation --> failed
  draft --> cancelled
  published --> cancelled
  submission_closed --> cancelled
  opened --> cancelled
  evaluation --> cancelled
  completed --> [*]
  failed --> [*]
  cancelled --> [*]
```

PO atau kontrak baru dapat dibuat setelah tender `completed`. Selama `awarded`, peserta masih melihat tahap evaluasi sampai pemenang diumumkan.

Pada dua sampul, langkah di dalam `evaluation` adalah: nilai teknis lengkap, `technical_locked_at` terisi, dua panitia membuka sampul harga peserta yang lulus, lalu `evaluation_locked_at` dan peringkat terisi otomatis.

### 5.4 PO

```mermaid
stateDiagram-v2
  [*] --> draft
  draft --> pending_approval : ajukan
  pending_approval --> draft : tolak atau revisi
  pending_approval --> approved : committed bertambah
  approved --> sent : kirim ke vendor
  sent --> acknowledged : vendor konfirmasi
  acknowledged --> partially_received
  acknowledged --> received
  partially_received --> received
  received --> partially_received : retur
  partially_received --> acknowledged : semua penerimaan dibatalkan
  received --> acknowledged : semua penerimaan dibatalkan
  approved --> draft : revisi versi baru
  sent --> draft : revisi versi baru
  acknowledged --> draft : revisi versi baru
  partially_received --> closed : tutup, sisa committed dilepas
  received --> closed : lunas, atau ditutup petugas
  draft --> cancelled
  approved --> cancelled
  sent --> cancelled
  acknowledged --> cancelled : belum ada penerimaan
  acknowledged --> closed : semua barang ditolak atau diretur
  closed --> [*]
  cancelled --> [*]
```

### 5.5 Kontrak

```mermaid
stateDiagram-v2
  [*] --> draft
  draft --> pending_approval
  draft --> cancelled
  pending_approval --> draft : tolak atau revisi
  pending_approval --> active : Legal lalu Management setuju
  active --> expired : lewat tanggal akhir
  expired --> active : addendum perpanjangan disetujui
  active --> terminated : penghentian
  expired --> terminated : penghentian
  active --> completed : semua termin selesai
  expired --> completed
  terminated --> [*]
  completed --> [*]
```

### 5.6 Penerimaan

```mermaid
stateDiagram-v2
  [*] --> draft
  draft --> inspected : pemeriksaan kualitas
  inspected --> draft : koreksi
  inspected --> posted : jumlah diterima bertambah
  draft --> cancelled
  inspected --> cancelled
  posted --> cancelled : hanya bila belum ditagih
  posted --> [*]
  cancelled --> [*]
```

### 5.7 Invoice

```mermaid
stateDiagram-v2
  [*] --> draft
  draft --> submitted
  submitted --> verification : Finance mulai memeriksa
  submitted --> mismatch : matching gagal
  submitted --> draft : dikembalikan
  submitted --> rejected
  verification --> mismatch : dicocokkan ulang
  mismatch --> verification : dicocokkan ulang
  verification --> approved : cocok dan disetujui
  mismatch --> approved : disetujui khusus dengan alasan
  verification --> draft : minta revisi
  mismatch --> draft : minta revisi
  verification --> rejected
  mismatch --> rejected
  approved --> partially_paid
  approved --> paid
  partially_paid --> paid
  paid --> [*]
  rejected --> [*]
```

Finance memulai verifikasi dan pencocokan dalam satu langkah. Pencocokan diulang di dalam transaksi persetujuan terakhir. Bila penerimaan berubah sehingga hasilnya memburuk, persetujuan ditolak sampai dicocokkan ulang.

### 5.8 Vendor

```mermaid
stateDiagram-v2
  [*] --> registered : daftar dan verifikasi email
  registered --> verification : lengkap dan diajukan
  verification --> revision : berkas kurang
  revision --> verification
  verification --> active : disetujui
  active --> inactive
  inactive --> active
  active --> blacklisted : usulan disetujui
  inactive --> blacklisted : usulan disetujui
  blacklisted --> inactive : masa habis atau dicabut
```

### 5.9 Penilaian vendor

```mermaid
stateDiagram-v2
  [*] --> draft : dibuat dengan usulan sistem
  draft --> submitted : semua kriteria dinilai
  submitted --> draft : ditolak atau diminta revisi
  submitted --> final : disetujui
  final --> [*]
```

## 6. Mesin approval

Satu mesin untuk semua dokumen, lewat kontrak berikut:

```php
interface Approvable
{
    public function approvalDocumentType(): ApprovalDocumentType;
    public function approvalSubject(): string;
    public function approvalAmount(): string;
    public function approvalDivisionId(): ?int;
    public function approvalCreatorIds(): array;
    public function approvalDetails(): array;
    public function approvalLines(): array;
    public function lockForApproval(): static;
    public function onApproved(ApprovalRequest $request): void;
    public function onRejected(ApprovalRequest $request): void;
    public function onRevisionRequested(ApprovalRequest $request): void;
}
```

`onApproved` dan pasangannya memanggil Action transisi modul terkait **di dalam transaksi yang sama**. Bila anggaran tidak cukup, persetujuan terakhir ikut batal.

```mermaid
sequenceDiagram
  actor U as Pembuat
  participant S as SubmitForApproval
  participant R as RuleResolver
  participant DB as MySQL
  actor A as Penyetuju
  participant D as DecideApproval
  U->>S: ajukan dokumen
  S->>DB: kunci dokumen
  S->>R: cari aturan (jenis, divisi, nominal)
  R-->>S: aturan dan tingkat
  S->>S: pastikan tiap tingkat punya penyetuju sah
  alt tidak ada penyetuju
    S-->>U: ditolak dengan pesan jelas
  else ada
    S->>DB: simpan salinan aturan dan tingkat
    A->>D: setujui, tolak, atau revisi
    D->>DB: kunci request dan tingkat aktif
    D->>D: periksa wewenang, delegasi, pembuat bukan penyetuju
    D->>DB: simpan keputusan dan transisi dokumen
  end
```

- **Pencarian aturan:** aturan khusus divisi didahulukan, lalu aturan umum. Rentang bersifat `min < nominal <= max`, sehingga tepat Rp10.000.000 masuk tingkat pertama.
- **Salinan aturan:** yang disalin adalah tingkat, peran, dan batas waktu. Orangnya dicari saat keputusan dibuat, sehingga pergantian pejabat tidak membuat dokumen macet.
- **Pembuat bukan penyetuju:** ditolak bila pelaku adalah pembuat, atau bila pelaku bertindak atas nama pembuat.
- **Satu orang satu tingkat** dalam satu putaran (K-09).
- **Delegasi:** `acted_by` menyimpan penerima delegasi, dan `on_behalf_of_id` menyimpan penyetuju asli. Delegasi tidak berantai.
- **Revisi:** menutup request lama dan membuat `cycle` baru dari tingkat pertama.
- **Klik ganda:** `active_key` mencegah dua request aktif, dan kunci baris mencegah dua keputusan pada satu tingkat.
- **Dikecualikan:** `excluded_user_ids` menyimpan pembuat dan pengaju, sehingga larangan tetap berlaku walau dokumen berpindah tangan. Untuk invoice isinya adalah semua pencatat penerimaan PO tersebut, dan daftar itu bertambah bila ada penerimaan baru saat persetujuan berjalan (PRD 2 butir 2).
- **Tingkat tambahan:** modul dapat menambah tingkat setelah matriks. PO yang melewati anggaran menambah Finance, dan invoice yang tidak cocok menambah Procurement Manager.
- **Hak baca:** penyetuju dapat membaca dokumen dan lampirannya lewat halaman persetujuan walau tidak memiliki izin modulnya.
- **Pengingat:** jadwal harian memeriksa `due_at`. Pengingat hanya mengirim notifikasi dan tidak mengubah keputusan.

## 7. Ledger anggaran

Saldo di `budgets` adalah ringkasan, dan `budget_entries` adalah sumber kebenaran. Keduanya ditulis dalam satu transaksi oleh `PostBudgetEntry`.

| Peristiwa | allocated | reserved | committed | realized |
|---|---|---|---|---|
| Alokasi atau revisi alokasi | +/- | | | |
| PR disetujui | | + estimasi | | |
| PR dibatalkan | | - sisa | | |
| Sisa PR ditutup | | - sisa | | |
| PO disetujui | | - estimasi bagian terkait | + nilai PO | |
| PO dibatalkan | | + estimasi bagian terkait | - nilai PO | |
| PO direvisi | | dikembalikan, lalu dihitung ulang | dikembalikan, lalu dihitung ulang | |
| Invoice disetujui | | | - nilai invoice | + nilai invoice |
| PO ditutup | | | - sisa | |

Aturan:

1. `tersedia = allocated - reserved - committed - realized`, dibaca setelah `lockForUpdate`.
2. Bila harga PO di atas estimasi, kelebihannya diperiksa terhadap saldo tersedia. Bila di bawah, selisihnya otomatis kembali tersedia.
3. Pelepasan reserved proporsional terhadap kuantitas. Pemesanan terakhir mengambil seluruh sisa sehingga tidak ada selisih pembulatan.
4. `idempotency_key` berpola `<peristiwa>:<dokumen>:<versi>:<baris>`. Job atau klik yang terulang tidak membukukan dua kali.
5. Koreksi dilakukan dengan mutasi pembalik, bukan mengubah mutasi lama.
6. Pada mode peringatan, kelebihan anggaran menambahkan tingkat approval Finance.
7. Perintah `budget:reconcile` membandingkan saldo dengan jumlah mutasi dan melaporkan selisih tanpa memperbaiki diam-diam.
8. Nilai yang dibukukan sudah termasuk pajak penambah (K-05). PPh pemotong tidak mengurangi realisasi.

9. Invoice memindahkan komitmen menurut jumlah yang ditagih. Bila harganya di atas PO, kelebihannya diperiksa terhadap saldo tersedia seperti butir 2.

Contoh uji: alokasi 100 juta. PR 40 juta disetujui, tersedia 60. PO 36 juta untuk seluruh PR, tersedia 64. Invoice 20 juta disetujui, tersedia tetap 64. PO ditutup dengan sisa 16 juta, tersedia 80.

## 8. Penyegelan penawaran

```mermaid
sequenceDiagram
  actor V as Vendor
  participant A as SubmitBid
  participant DB as MySQL dan disk privat
  actor P as Dua panitia
  participant O as Pembukaan
  V->>A: kirim penawaran
  A->>DB: kunci putaran, periksa batas waktu server
  alt lewat batas waktu
    A-->>V: ditolak
  else masih dibuka
    A->>DB: simpan versi baru terenkripsi
    A-->>V: kode tanda terima
  end
  P->>O: konfirmasi pembukaan
  O->>DB: kunci, periksa waktu dan dua orang berbeda
  O->>DB: dekripsi, isi bid_item_prices, buat berita acara
```

1. **Isi:** harga dan jawaban disimpan sebagai satu `ciphertext` per sampul (enkripsi Laravel dengan `APP_KEY`). Isi berkas penawaran juga dienkripsi, dan nama aslinya ikut tersegel.
2. **Satu pintu baca:** hanya `SealedBidReader` yang boleh mendekripsi. Syaratnya vendor pemilik, atau sampul dengan `opened_at` terisi. Uji arsitektur Pest melarang kelas lain memanggilnya langsung.
3. **Acuan waktu:** pemeriksaan memakai waktu server terhadap `deadline`, bukan status. Jadwal yang mati tidak memperpanjang pengiriman maupun membuka segel.
4. **Sisi internal sebelum pembukaan:** hanya jumlah penawaran masuk. Tidak ada nama pengirim, nominal, nama berkas, atau ukuran berkas.
5. **Sidik jari:** hash dihitung dari ciphertext. Hash dari harga asli tidak disimpan karena nominal mudah ditebak.
6. **Log dan notifikasi:** `ciphertext` dan payload penawaran dikecualikan dari audit, log galat, dan isi job. Notifikasi hanya memuat nomor paket dan waktu.
7. **Dua sampul:** sampul harga baru dapat dibuka setelah evaluasi teknis dikunci, dan hanya untuk peserta yang lulus. Sampul peserta gugur tetap terenkripsi selamanya. `SealedBidReader` memeriksa `technical_locked_at` sendiri, sehingga pemanggil yang keliru tetap ditolak. Berkas dimiliki sampulnya, bukan penawarannya.
8. **RFQ:** dibuka oleh satu Procurement Officer setelah batas waktu lewat `OpenBids`. Diagram di atas berlaku untuk tender, yang memerlukan dua panitia bebas konflik lewat `ConfirmOpening`.
9. **Pesaing:** vendor tidak pernah melihat identitas atau harga peserta lain, termasuk setelah pengumuman. Pengumuman hanya memuat pemenang (K-13).

**Batas teknis:** pemegang akses server dan `APP_KEY` tetap dapat mendekripsi. Kehilangan `APP_KEY` membuat penawaran tersegel tidak dapat dibuka, sehingga kunci ini wajib dicadangkan terpisah dari database. Rotasi memakai `APP_PREVIOUS_KEYS`.

**Batas lain:**

- Berkas yang baru dipilih vendor di formulir berada di folder sementara Livewire tanpa enkripsi. Berkas dihapus setelah penawaran dikirim. Yang tidak jadi dikirim dibersihkan Livewire setelah 24 jam. Di aplikasi berkas ini hanya terbuka lewat tautan bertanda tangan milik pengunggahnya, tetapi pemegang akses server dapat membacanya.
- Riwayat kirim, ganti, dan tarik penawaran baru masuk audit saat pembukaan, karena catatan lebih awal akan menunjukkan siapa yang sudah menawar (K-72).
- Penawaran pada paket yang dibatalkan sebelum pembukaan tetap terenkripsi.

## 9. Keamanan lintas modul

| Aspek | Rancangan |
|---|---|
| Otorisasi | Policy untuk setiap model bisnis, dipanggil di Action dan UI. Super Administrator tidak mendapat `Gate::before` |
| Data vendor | Query portal dibatasi ke vendor yang masuk, ditambah Policy kepemilikan. URL profil tidak memuat ID. ID berkas milik vendor lain menghasilkan 404 |
| Kelayakan vendor | `VendorEligibility` menjadi satu-satunya sumber jawaban layak diundang atau menerima PO, dan membaca status terbaru dari database |
| 2FA | TOTP bawaan Filament di kedua panel. Kewajiban per peran diatur dari pengaturan |
| Berkas | Route `/files/{uuid}` memeriksa Policy pemilik berkas. MIME diperiksa dari isi, nama disimpan acak |
| Pemisahan wewenang | Kelas `SegregationOfDuties` dipanggil Action approval, penerimaan, dan invoice |
| API | Cakupan token **dan** izin pengguna sama-sama diperiksa |
| Audit | Hanya tambah, dijaga di aplikasi dan trigger database |
| Modul mati | Middleware route, pemeriksaan di Action, API, dan jadwal |

### 9.1 Laporan, dashboard, dan ekspor

- **Satu sumber angka:** setiap laporan adalah turunan `App\Domain\Reporting\Report`. Layar, ekspor, dan dashboard memakai query-nya, sehingga angkanya selalu sama. Dashboard hanya menyimpan nama laporan dan saringannya, dan tautan membawa saringan yang sama.
- **Hak:** `Report::query()` memeriksa status modul, izin, dan batas divisi. Kelompok yang tidak dikenal menghasilkan laporan kosong.
- **Ekspor:** `RequestReportExport` membuat berkas langsung atau lewat `GenerateReportExport`. Hak diperiksa lagi saat berkas dibuat dan saat diunduh. `retry_after` antrean (660 detik) harus lebih lama daripada batas waktu job (600 detik).
- **Laporan klien:** Extensions menambah laporan lewat `ReportRegistry::register()`.

### 9.2 REST API

- **Urutan pemeriksaan:** status modul, penahan penebak token, token, laju permintaan, cakupan token, lalu Policy dan batas divisi milik pemilik token.
- **Satu definisi:** daftar `Field` di setiap `ReadController` menghasilkan jawaban sekaligus skema `OpenApi`, dan test membandingkan keduanya.
- **Penulisan:** memakai Action yang sama dengan layar (`SaveItem`, `SaveBudget`, `AllocateBudget`, `RecordInvoicePayment`), sehingga aturan dan auditnya sama. Audit menandai perubahan yang datang lewat token.
- **Sinkronisasi:** saringan `updated_since` memakai indeks `updated_at` di setiap tabel yang dibaca.

### 9.3 Backup

`deploy/backup/backup.sh` berjalan di luar aplikasi dan menulis satu baris JSON per proses. `BackupHistory` membacanya untuk layar dan `backup:check`. `RestoreVerifier` memeriksa hasil pemulihan tanpa mengubah data. Langkahnya ada di [BACKUP-RESTORE.md](BACKUP-RESTORE.md).

## 10. Produk untuk banyak klien

- **Pengaturan bertipe:** definisi (kunci, tipe, default, validasi, grup) ada di kode, dan hanya nilai yang berbeda disimpan di `settings`. Kunci tak dikenal ditolak. Nilai rahasia seperti kata sandi SMTP dienkripsi dan tidak ikut ekspor profil.
- **Sakelar modul:** `Modules::isEnabled()` untuk Planning, E-Tendering, Kontrak, Kinerja Vendor, dan REST API. Sebelum E-Tendering atau Kontrak dimatikan, layar menampilkan tender atau kontrak yang masih berjalan. Peringatan serupa untuk modul lain dibuat bersama modulnya.
- **Field tambahan:** nilai disimpan bertipe agar dapat diurutkan dan diekspor.
- **Template:** hanya mengganti placeholder dari daftar yang diizinkan, dengan escape HTML. Blade tidak pernah dijalankan dari isi database.
- **Extensions:** penyedia layanan klien didaftarkan lewat `EXTENSION_PROVIDERS` di `.env`. Kode inti hanya menyediakan event dan interface, dan `Action::applyStatus()` menjadi satu-satunya tempat keduanya dipanggil. Kontraknya ada di [EXTENSIONS.md](EXTENSIONS.md).
- **Mode demo:** `DemoMode` mengunci kredensial akun demo, menampilkan banner, dan mematikan email. `demo:reset` hanya berjalan bila `demo_markers` terisi atau database belum berisi akun.
- **Akun pertama:** dibuat lewat wizard `/install` atau perintah `app:create-admin`. Seeder referensi tidak pernah membuat akun, dan seeder demo terpisah.

### 10.1 Wizard instalasi

`InstallationState` adalah satu-satunya jawaban apakah aplikasi sudah dipasang. `CompleteInstallation` menyimpan identitas, divisi, modul, matriks, SMTP, dan admin pertama dalam satu transaksi, lalu mengunci wizard. Bila satu bagian gagal, tidak ada yang tersimpan dan wizard tetap terbuka.

### 10.2 Impor data awal

`PreviewImport` menyimpan berkas di disk privat dan mencoba setiap baris. `StartImport` mengantrekan `RunImport`, lalu `ProcessImport` menyimpan baris satu per satu dan mencatat `processed_row`. Setiap jenis data adalah turunan `Importer` yang memanggil Action modulnya, sehingga validasinya sama dengan layar.

### 10.3 Berkas profil konfigurasi

```json
{
  "format": "eprocurement-profile",
  "schema_version": 1,
  "app_version": "1.0.0",
  "exported_at": "2026-12-31T14:35:00+07:00",
  "sections": { "modules": { "planning": true }, "units": [ { "code": "PCS" } ] }
}
```

- Nama bagian mengikuti `ProfileSection`. Bagian `identity`, `settings`, `mail`, dan `modules` berisi pasangan kunci dan nilai, sisanya daftar baris. Contoh di atas hanya memuat sebagian isi.
- Data dirujuk dengan kode atau nama, bukan ID, sehingga dapat dibaca instalasi lain.
- `schema_version` naik hanya bila susunannya berubah. Berkas dengan versi susunan yang lebih baru ditolak.
- Penerapan berjalan dalam satu transaksi. Tombol "Periksa berkas" menjalankan proses yang sama lalu membatalkannya.

### 10.4 Pembaruan versi

`app:update` menolak penurunan versi, menjalankan migrasi, menambah data referensi baru, mencatat versi di `installations` dan audit, lalu memulai ulang worker.
