<?php

namespace App\Support\Numbering;

enum DocumentType: string
{
    case PurchaseRequisition = 'pr';
    case Rfq = 'rfq';
    case Tender = 'tender';
    case PurchaseOrder = 'po';
    case Contract = 'contract';
    case Receipt = 'receipt';
    case Invoice = 'invoice';

    public function label(): string
    {
        return match ($this) {
            self::PurchaseRequisition => __('Purchase Requisition'),
            self::Rfq => __('RFQ'),
            self::Tender => __('Tender'),
            self::PurchaseOrder => __('Purchase Order'),
            self::Contract => __('Kontrak'),
            self::Receipt => __('Penerimaan'),
            self::Invoice => __('Invoice'),
        };
    }

    public function defaultPattern(): string
    {
        $prefix = match ($this) {
            self::PurchaseRequisition => 'PR',
            self::Rfq => 'RFQ',
            self::Tender => 'TDR',
            self::PurchaseOrder => 'PO',
            self::Contract => 'KTR',
            self::Receipt => 'GR',
            self::Invoice => 'INV',
        };

        return $prefix.'/{YYYY}/{MM}/{SEQ}';
    }
}
