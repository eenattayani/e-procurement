<?php

namespace App\Domain\Approval\Enums;

use App\Support\Modules\Module;
use App\Support\Modules\Modules;

/** Dokumen yang memakai mesin approval. Modul berikutnya menambah jenisnya sendiri di sini. */
enum ApprovalDocumentType: string
{
    case PurchaseRequisition = 'purchase_requisition';
    case ProcurementPlan = 'procurement_plan';
    case MethodChange = 'method_change';
    case VendorBlacklist = 'vendor_blacklist';
    case Award = 'award';
    case PurchaseOrder = 'purchase_order';
    case Contract = 'contract';
    case ContractAmendment = 'contract_amendment';
    case Invoice = 'invoice';
    case VendorEvaluation = 'vendor_evaluation';

    public function label(): string
    {
        return match ($this) {
            self::PurchaseRequisition => __('Purchase Requisition'),
            self::ProcurementPlan => __('Rencana pengadaan'),
            self::MethodChange => __('Penggantian metode pengadaan'),
            self::VendorBlacklist => __('Blacklist vendor'),
            self::Award => __('Penetapan pemenang'),
            self::PurchaseOrder => __('Purchase Order'),
            self::Contract => __('Kontrak'),
            self::ContractAmendment => __('Addendum kontrak'),
            self::Invoice => __('Invoice'),
            self::VendorEvaluation => __('Penilaian kinerja vendor'),
        };
    }

    public function module(): ?Module
    {
        return match ($this) {
            self::ProcurementPlan => Module::Planning,
            self::Contract, self::ContractAmendment => Module::Contract,
            self::VendorEvaluation => Module::VendorPerformance,
            default => null,
        };
    }

    public function hasDivision(): bool
    {
        return ! in_array($this, [self::VendorBlacklist, self::Contract, self::ContractAmendment, self::VendorEvaluation], true);
    }

    public function hasAmount(): bool
    {
        return ! in_array($this, [self::VendorBlacklist, self::VendorEvaluation], true);
    }

    /** Usulan yang tidak memiliki draft hanya dapat disetujui atau ditolak, lalu diajukan ulang. */
    public function allowsRevision(): bool
    {
        return in_array($this, [self::PurchaseRequisition, self::ProcurementPlan, self::Award, self::PurchaseOrder, self::Contract, self::Invoice, self::VendorEvaluation], true);
    }

    /** @return list<self> Jenis yang modulnya aktif */
    public static function enabled(): array
    {
        $modules = app(Modules::class);

        return array_values(array_filter(self::cases(), fn (self $type): bool => $type->module() === null || $modules->isEnabled($type->module())));
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::enabled()), 1, 0);
    }
}
