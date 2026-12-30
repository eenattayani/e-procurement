<?php

namespace App\Domain\Requisition\Enums;

enum ProcurementMethod: string
{
    case Direct = 'direct';
    case Rfq = 'rfq';
    case Tender = 'tender';

    public function label(): string
    {
        return match ($this) {
            self::Direct => __('Pembelian langsung'),
            self::Rfq => __('RFQ'),
            self::Tender => __('Tender'),
        };
    }
}
