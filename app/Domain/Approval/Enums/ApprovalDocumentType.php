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

    public function label(): string
    {
        return match ($this) {
            self::PurchaseRequisition => __('Purchase Requisition'),
            self::ProcurementPlan => __('Rencana pengadaan'),
            self::MethodChange => __('Penggantian metode pengadaan'),
            self::VendorBlacklist => __('Blacklist vendor'),
            self::Award => __('Penetapan pemenang'),
            self::PurchaseOrder => __('Purchase Order'),
        };
    }

    public function module(): ?Module
    {
        return $this === self::ProcurementPlan ? Module::Planning : null;
    }

    public function hasDivision(): bool
    {
        return $this !== self::VendorBlacklist;
    }

    public function hasAmount(): bool
    {
        return $this !== self::VendorBlacklist;
    }

    /** Usulan yang tidak memiliki draft hanya dapat disetujui atau ditolak, lalu diajukan ulang. */
    public function allowsRevision(): bool
    {
        return in_array($this, [self::PurchaseRequisition, self::ProcurementPlan, self::Award, self::PurchaseOrder], true);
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
