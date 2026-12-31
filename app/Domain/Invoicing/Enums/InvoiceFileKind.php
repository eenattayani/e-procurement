<?php

namespace App\Domain\Invoicing\Enums;

/** Nilainya menjadi nama koleksi berkas. */
enum InvoiceFileKind: string
{
    case Document = 'invoice_document';
    case TaxInvoice = 'invoice_tax';

    public function label(): string
    {
        return match ($this) {
            self::Document => __('Berkas invoice'),
            self::TaxInvoice => __('Faktur pajak'),
        };
    }
}
