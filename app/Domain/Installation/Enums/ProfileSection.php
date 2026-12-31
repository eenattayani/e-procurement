<?php

namespace App\Domain\Installation\Enums;

use App\Domain\Administration\Models\Division;
use App\Domain\Administration\Models\Role;
use App\Domain\Approval\Models\ApprovalRule;
use App\Domain\Master\Models\Category;
use App\Domain\Master\Models\Holiday;
use App\Domain\Master\Models\PaymentTerm;
use App\Domain\Master\Models\Tax;
use App\Domain\Master\Models\Unit;
use App\Domain\Performance\Models\PerformanceCriterion;
use App\Domain\Vendor\Models\VendorDocumentType;
use App\Support\CustomFields\CustomFieldDefinition;
use App\Support\Modules\ModuleState;
use App\Support\Numbering\DocumentNumberFormat;
use App\Support\Settings\Setting;
use App\Support\Templates\DocumentTemplate;
use Illuminate\Database\Eloquent\Model;

/** Bagian profil konfigurasi. Urutannya adalah urutan penerapan, karena matriks merujuk peran dan divisi. */
enum ProfileSection: string
{
    case Roles = 'roles';
    case Divisions = 'divisions';
    case Identity = 'identity';
    case Settings = 'settings';
    case Mail = 'mail';
    case Modules = 'modules';
    case ApprovalRules = 'approval_rules';
    case NumberFormats = 'number_formats';
    case Templates = 'templates';
    case CustomFields = 'custom_fields';
    case Categories = 'categories';
    case Units = 'units';
    case Taxes = 'taxes';
    case PaymentTerms = 'payment_terms';
    case VendorDocumentTypes = 'vendor_document_types';
    case PerformanceCriteria = 'performance_criteria';
    case Holidays = 'holidays';

    public function label(): string
    {
        return match ($this) {
            self::Roles => __('Peran dan izin'),
            self::Divisions => __('Divisi'),
            self::Identity => __('Identitas (tanpa logo)'),
            self::Settings => __('Pengaturan umum'),
            self::Mail => __('Server email (tanpa kata sandi)'),
            self::Modules => __('Modul opsional'),
            self::ApprovalRules => __('Matriks persetujuan'),
            self::NumberFormats => __('Format nomor'),
            self::Templates => __('Template email dan dokumen'),
            self::CustomFields => __('Field tambahan'),
            self::Categories => __('Kategori'),
            self::Units => __('Satuan'),
            self::Taxes => __('Pajak'),
            self::PaymentTerms => __('Syarat bayar'),
            self::VendorDocumentTypes => __('Jenis dokumen vendor'),
            self::PerformanceCriteria => __('Kriteria kinerja vendor'),
            self::Holidays => __('Hari libur'),
        };
    }

    /** Isinya pasangan kunci dan nilai, bukan daftar baris. */
    public function isMap(): bool
    {
        return in_array($this, [self::Identity, self::Settings, self::Mail, self::Modules], true);
    }

    /** Identitas dan server email milik satu perusahaan, jadi tidak ikut diterapkan kecuali dipilih. */
    public function isShared(): bool
    {
        return ! in_array($this, [self::Identity, self::Mail], true);
    }

    /** @return class-string<Model> Model yang hak lihatnya berlaku untuk bagian ini */
    public function model(): string
    {
        return match ($this) {
            self::Roles => Role::class,
            self::Divisions => Division::class,
            self::Identity, self::Settings, self::Mail => Setting::class,
            self::Modules => ModuleState::class,
            self::ApprovalRules => ApprovalRule::class,
            self::NumberFormats => DocumentNumberFormat::class,
            self::Templates => DocumentTemplate::class,
            self::CustomFields => CustomFieldDefinition::class,
            self::Categories => Category::class,
            self::Units => Unit::class,
            self::Taxes => Tax::class,
            self::PaymentTerms => PaymentTerm::class,
            self::VendorDocumentTypes => VendorDocumentType::class,
            self::PerformanceCriteria => PerformanceCriterion::class,
            self::Holidays => Holiday::class,
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
