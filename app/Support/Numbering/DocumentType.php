<?php

namespace App\Support\Numbering;

enum DocumentType: string
{
    case Plan = 'plan';
    case PurchaseRequisition = 'pr';
    case Rfq = 'rfq';
    case Tender = 'tender';
    case PurchaseOrder = 'po';
    case Contract = 'contract';
    case Receipt = 'receipt';
    case Invoice = 'invoice';
    case Vendor = 'vendor';

    public function label(): string
    {
        return match ($this) {
            self::Plan => __('Rencana pengadaan'),
            self::PurchaseRequisition => __('Purchase Requisition'),
            self::Rfq => __('RFQ'),
            self::Tender => __('Tender'),
            self::PurchaseOrder => __('Purchase Order'),
            self::Contract => __('Kontrak'),
            self::Receipt => __('Penerimaan'),
            self::Invoice => __('Invoice'),
            self::Vendor => __('Vendor'),
        };
    }

    public function defaultPattern(): string
    {
        $prefix = match ($this) {
            self::Plan => 'RKP',
            self::PurchaseRequisition => 'PR',
            self::Rfq => 'RFQ',
            self::Tender => 'TDR',
            self::PurchaseOrder => 'PO',
            self::Contract => 'KTR',
            self::Receipt => 'GR',
            self::Invoice => 'INV',
            self::Vendor => 'VDR',
        };

        return $prefix.'/{YYYY}/{MM}/{SEQ}';
    }
}
