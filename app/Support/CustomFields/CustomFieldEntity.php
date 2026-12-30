<?php

namespace App\Support\CustomFields;

enum CustomFieldEntity: string
{
    case PurchaseRequisition = 'purchase_requisition';
    case Vendor = 'vendor';
    case PurchaseOrder = 'purchase_order';
    case Contract = 'contract';

    public function label(): string
    {
        return match ($this) {
            self::PurchaseRequisition => __('Purchase Requisition'),
            self::Vendor => __('Vendor'),
            self::PurchaseOrder => __('Purchase Order'),
            self::Contract => __('Kontrak'),
        };
    }
}
