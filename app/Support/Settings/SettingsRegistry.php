<?php

namespace App\Support\Settings;

use App\Domain\Administration\Models\Role;
use DateTimeZone;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/** Daftar semua pengaturan yang dikenal. Kunci di luar daftar ditolak. */
class SettingsRegistry
{
    /** @var array<string, SettingDefinition> */
    private array $definitions = [];

    public function __construct()
    {
        $this->register(
            new SettingDefinition('identity.product_name', SettingType::String, SettingGroup::Identity, __('Nama produk'), 'E-Procurement', ['required', 'string', 'max:60']),
            new SettingDefinition('identity.company_name', SettingType::String, SettingGroup::Identity, __('Nama perusahaan'), 'Perusahaan Anda', ['required', 'string', 'max:150']),
            new SettingDefinition('identity.address', SettingType::Text, SettingGroup::Identity, __('Alamat'), null, ['nullable', 'string', 'max:500']),
            new SettingDefinition('identity.letterhead', SettingType::Text, SettingGroup::Identity, __('Teks kop dokumen'), null, ['nullable', 'string', 'max:500'], __('Misalnya telepon, email, dan situs web perusahaan.')),
            new SettingDefinition('identity.logo', SettingType::Image, SettingGroup::Identity, __('Logo'), help: __('PNG atau JPG.')),
            new SettingDefinition('identity.favicon', SettingType::Image, SettingGroup::Identity, __('Favicon'), help: __('PNG persegi.')),
            new SettingDefinition('identity.primary_color', SettingType::Color, SettingGroup::Identity, __('Warna utama'), '#1d4ed8', ['required', 'regex:/^#[0-9a-fA-F]{6}$/']),
            new SettingDefinition('identity.timezone', SettingType::Select, SettingGroup::Identity, __('Zona waktu'), 'Asia/Jakarta', ['required', 'timezone:all'], options: fn (): array => array_combine(DateTimeZone::listIdentifiers(), DateTimeZone::listIdentifiers())),

            new SettingDefinition(
                'security.mfa_required_roles', SettingType::MultiSelect, SettingGroup::Security, __('Peran yang wajib memakai 2FA'),
                ['super_admin', 'division_head', 'procurement_manager', 'finance', 'legal', 'management'],
                ['array'],
                __('Pengguna dengan peran ini harus mengaktifkan 2FA sebelum dapat memakai aplikasi.'),
                fn (): array => Role::query()->orderBy('label')->pluck('label', 'name')->all(),
            ),
            new SettingDefinition('security.vendor_mfa_required', SettingType::Boolean, SettingGroup::Security, __('Wajibkan 2FA untuk vendor'), false, ['boolean']),
            new SettingDefinition('security.login_max_attempts', SettingType::Integer, SettingGroup::Security, __('Batas percobaan login'), 5, ['required', 'integer', 'between:3,20']),
            new SettingDefinition('security.login_lockout_minutes', SettingType::Integer, SettingGroup::Security, __('Lama penguncian (menit)'), 15, ['required', 'integer', 'between:1,1440']),

            new SettingDefinition('approval.sla_days', SettingType::Integer, SettingGroup::Approval, __('Batas waktu keputusan (hari)'), 2, ['required', 'integer', 'between:1,60'], __('Hari kalender. Penyetuju diingatkan setiap hari setelah batas ini lewat. Dapat diubah per tingkat di matriks persetujuan.')),
            new SettingDefinition('approval.allow_same_approver', SettingType::Boolean, SettingGroup::Approval, __('Izinkan satu orang memutuskan beberapa tingkat'), false, ['boolean'], __('Untuk perusahaan kecil. Pembuat dokumen tetap tidak dapat menyetujui dokumennya sendiri.')),

            new SettingDefinition('budget.overrun_policy', SettingType::Select, SettingGroup::Procurement, __('Bila PR melebihi anggaran'), 'block', ['required', Rule::in(['block', 'warn'])], options: fn (): array => ['block' => __('Tolak pengajuan'), 'warn' => __('Beri peringatan dan tambahkan persetujuan Finance')]),
            new SettingDefinition('procurement.direct_max', SettingType::Money, SettingGroup::Procurement, __('Batas pembelian langsung'), '10000000.00', ['required', 'numeric', 'decimal:0,2', 'min:0', 'lt:procurement__rfq_max'], __('PR sampai nilai ini memakai pembelian langsung. Nilai termasuk pajak.')),
            new SettingDefinition('procurement.rfq_max', SettingType::Money, SettingGroup::Procurement, __('Batas RFQ'), '200000000.00', ['required', 'numeric', 'decimal:0,2', 'max:9999999999999999', 'gt:procurement__direct_max'], __('PR di atas batas pembelian langsung sampai nilai ini memakai RFQ. Di atasnya memakai tender.')),

            new SettingDefinition('procurement.direct_min_quotes', SettingType::Integer, SettingGroup::Procurement, __('Minimal penawaran untuk pembelian langsung'), 1, ['required', 'integer', 'between:1,10']),
            new SettingDefinition('sourcing.min_invited_vendors', SettingType::Integer, SettingGroup::Procurement, __('Minimal vendor diundang untuk RFQ dan tender terbatas'), 3, ['required', 'integer', 'between:1,20']),
            new SettingDefinition('tender.objection_days', SettingType::Integer, SettingGroup::Procurement, __('Masa sanggah tender (hari kerja)'), 3, ['required', 'integer', 'between:0,30'], __('Isi 0 untuk tender tanpa masa sanggah. Dapat diubah per tender sebelum dipublikasikan.')),
            new SettingDefinition('evaluation.technical_weight', SettingType::Integer, SettingGroup::Procurement, __('Bobot teknis bawaan (%)'), 60, ['required', 'integer', 'between:0,100'], __('Bobot harga adalah sisanya. Dapat diubah per paket sebelum dipublikasikan.')),
            new SettingDefinition('evaluation.technical_minimum', SettingType::Integer, SettingGroup::Procurement, __('Nilai teknis minimum bawaan'), 70, ['required', 'integer', 'between:0,100'], __('Peserta di bawah nilai ini gugur. Dapat diubah per paket sebelum dipublikasikan.')),
            new SettingDefinition('contract.reminder_days', SettingType::String, SettingGroup::Procurement, __('Pengingat kontrak (hari sebelum berakhir)'), '90,30,7', ['required', 'regex:/^[1-9]\d{0,2}(,[1-9]\d{0,2}){0,5}$/'], __('Angka dipisah koma tanpa spasi. Contoh: 90,30,7.')),
            new SettingDefinition('invoice.quantity_tolerance', SettingType::String, SettingGroup::Procurement, __('Toleransi jumlah invoice (%)'), '0', ['required', 'regex:/^\d{1,2}(\.\d{1,2})?$/'], __('Kelebihan jumlah sampai persentase ini tetap dianggap cocok. Pakai titik untuk desimal.')),
            new SettingDefinition('invoice.price_tolerance', SettingType::String, SettingGroup::Procurement, __('Toleransi harga invoice (%)'), '0', ['required', 'regex:/^\d{1,2}(\.\d{1,2})?$/'], __('Selisih harga satuan sampai persentase ini tetap dianggap cocok. Pakai titik untuk desimal.')),
            new SettingDefinition('invoice.due_basis', SettingType::Select, SettingGroup::Procurement, __('Jatuh tempo dihitung sejak'), 'submitted', ['required', Rule::in(['submitted', 'invoice_date'])], options: fn (): array => ['submitted' => __('Invoice diajukan lengkap'), 'invoice_date' => __('Tanggal invoice')]),
            new SettingDefinition('vendor.registration_open', SettingType::Boolean, SettingGroup::Vendor, __('Buka pendaftaran vendor'), true, ['boolean'], __('Bila ditutup, vendor baru hanya dapat dibuat petugas.')),
            new SettingDefinition('vendor.document_reminder_days', SettingType::String, SettingGroup::Vendor, __('Pengingat dokumen (hari sebelum kedaluwarsa)'), '60,30,7', ['required', 'regex:/^[1-9]\d{0,2}(,[1-9]\d{0,2}){0,5}$/'], __('Angka dipisah koma tanpa spasi. Contoh: 60,30,7.')),
            new SettingDefinition('performance.period', SettingType::Select, SettingGroup::Vendor, __('Periode penilaian kinerja'), 'quarter', ['required', Rule::in(['quarter', 'semester', 'year'])], options: fn (): array => ['quarter' => __('Triwulan'), 'semester' => __('Semester'), 'year' => __('Tahun')]),
            new SettingDefinition('performance.grade_a', SettingType::Integer, SettingGroup::Vendor, __('Nilai minimum grade A'), 85, ['required', 'integer', 'max:100', 'gt:performance__grade_b']),
            new SettingDefinition('performance.grade_b', SettingType::Integer, SettingGroup::Vendor, __('Nilai minimum grade B'), 70, ['required', 'integer', 'max:100', 'gt:performance__grade_c']),
            new SettingDefinition('performance.grade_c', SettingType::Integer, SettingGroup::Vendor, __('Nilai minimum grade C'), 55, ['required', 'integer', 'between:1,100'], __('Di bawah nilai ini menjadi grade D. Penilaian yang sudah diajukan tidak berubah.')),

            new SettingDefinition('files.max_upload_mb', SettingType::Integer, SettingGroup::Files, __('Ukuran maksimal unggahan (MB)'), 10, ['required', 'integer', 'between:1,20'], __('Batas server saat ini 20 MB.')),
            new SettingDefinition('reports.queue_threshold', SettingType::Integer, SettingGroup::Reports, __('Ekspor lewat antrean di atas (baris)'), 1000, ['required', 'integer', 'between:0,5000'], __('Ekspor yang lebih besar dibuat di latar belakang, lalu pemohon diberi tahu. PDF di atas 100 baris selalu lewat antrean.')),
            new SettingDefinition('reports.retention_days', SettingType::Integer, SettingGroup::Reports, __('Masa simpan hasil ekspor (hari)'), 7, ['required', 'integer', 'between:1,90']),

            new SettingDefinition('mail.host', SettingType::String, SettingGroup::Mail, __('Server SMTP'), null, ['nullable', 'string', 'max:255'], __('Kosongkan untuk memakai konfigurasi server (.env).')),
            new SettingDefinition('mail.port', SettingType::Integer, SettingGroup::Mail, __('Port'), 587, ['required', 'integer', 'between:1,65535']),
            new SettingDefinition('mail.scheme', SettingType::Select, SettingGroup::Mail, __('Keamanan koneksi'), 'smtp', ['required', Rule::in(['smtp', 'smtps'])], options: fn (): array => ['smtp' => 'STARTTLS', 'smtps' => 'SSL/TLS']),
            new SettingDefinition('mail.username', SettingType::String, SettingGroup::Mail, __('Nama pengguna'), null, ['nullable', 'string', 'max:255']),
            new SettingDefinition('mail.password', SettingType::Secret, SettingGroup::Mail, __('Kata sandi'), null, ['nullable', 'string', 'max:255'], __('Kosongkan bila tidak diubah.')),
            new SettingDefinition('mail.from_address', SettingType::String, SettingGroup::Mail, __('Alamat pengirim'), null, ['nullable', 'email']),

            new SettingDefinition('api.rate_limit', SettingType::Integer, SettingGroup::Api, __('Batas permintaan per menit'), 120, ['required', 'integer', 'between:10,3000'], __('Berlaku untuk setiap token.')),
            new SettingDefinition('api.token_max_days', SettingType::Integer, SettingGroup::Api, __('Masa berlaku token terlama (hari)'), 365, ['required', 'integer', 'between:1,1095'], __('Token yang sudah dibuat tidak berubah.')),
        );
    }

    /** Modul dan Extensions klien dapat menambah definisi sendiri. */
    public function register(SettingDefinition ...$definitions): void
    {
        foreach ($definitions as $definition) {
            $this->definitions[$definition->key] = $definition;
        }
    }

    public function get(string $key): SettingDefinition
    {
        return $this->definitions[$key] ?? throw new InvalidArgumentException("Pengaturan tidak dikenal: {$key}");
    }

    /** @return array<string, SettingDefinition> */
    public function all(): array
    {
        return $this->definitions;
    }

    /** @return array<string, SettingDefinition> */
    public function inGroup(SettingGroup $group): array
    {
        return array_filter($this->definitions, fn (SettingDefinition $definition): bool => $definition->group === $group);
    }
}
