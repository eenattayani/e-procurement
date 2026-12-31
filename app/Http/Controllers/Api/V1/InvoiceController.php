<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Administration\Models\User;
use App\Domain\Integration\Enums\ApiScope;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Master\Enums\TaxKind;
use App\Http\Api\Field;
use App\Http\Api\Filter;
use Illuminate\Database\Eloquent\Builder;

class InvoiceController extends ReadController
{
    public static function scope(): ApiScope
    {
        return ApiScope::InvoicesRead;
    }

    public static function name(): string
    {
        return 'Invoice';
    }

    public static function label(): string
    {
        return __('Invoice');
    }

    public static function fields(): array
    {
        return [
            'id' => Field::integer('ID'),
            'number' => Field::text(__('Nomor internal'), nullable: true),
            'vendor_invoice_number' => Field::text(__('Nomor invoice vendor')),
            'tax_invoice_number' => Field::text(__('Nomor faktur pajak'), nullable: true),
            'status' => Field::enum(InvoiceStatus::class, __('Status')),
            'vendor' => Field::object(__('Vendor'), ['id' => Field::integer(__('ID vendor')), 'number' => Field::text(__('Nomor vendor'), nullable: true), 'name' => Field::text(__('Nama vendor')), 'npwp' => Field::text('NPWP', nullable: true)]),
            'purchase_order' => Field::object(__('PO'), ['id' => Field::integer(__('ID PO')), 'number' => Field::text(__('Nomor PO')), 'vendor_id' => Field::integer(__('ID vendor'))], 'purchaseOrder'),
            'contract_term_id' => Field::integer(__('ID termin kontrak'), nullable: true),
            'invoice_date' => Field::date(__('Tanggal invoice')),
            'due_at' => Field::date(__('Jatuh tempo'), nullable: true),
            'tax_base' => Field::money(__('DPP')),
            'tax_total' => Field::money(__('Pajak')),
            'total' => Field::money(__('Total tagihan')),
            'withholding_total' => Field::money(__('PPh yang dipotong')),
            'payable' => Field::money(__('Yang harus dibayar')),
            'paid_total' => Field::money(__('Sudah dibayar')),
            'outstanding' => Field::money(__('Sisa yang harus dibayar'), fn (Invoice $invoice): string => $invoice->outstanding()->amount),
            'submitted_at' => Field::dateTime(__('Diajukan'), nullable: true),
            'approved_at' => Field::dateTime(__('Disetujui'), nullable: true),
            'created_at' => Field::dateTime(__('Dibuat')),
            'updated_at' => Field::dateTime(__('Terakhir diubah')),
        ];
    }

    public static function detailFields(): array
    {
        return [
            'items' => Field::collection(__('Item'), [
                'id' => Field::integer(__('ID item invoice')),
                'purchase_order_item_id' => Field::integer(__('ID item PO'), 'po_item_id'),
                'description' => Field::text(__('Uraian'), 'orderItem.description'),
                'quantity' => Field::decimal(__('Kuantitas')),
                'unit_price' => Field::money(__('Harga satuan')),
                'discount' => Field::money(__('Diskon')),
                'line_total' => Field::money(__('Setelah diskon, sebelum pajak')),
                'tax_amount' => Field::money(__('Pajak')),
            ]),
            'taxes' => Field::collection(__('Pajak dengan salinan tarif saat transaksi'), [
                'code' => Field::text(__('Kode pajak')), 'name' => Field::text(__('Nama pajak')), 'kind' => Field::enum(TaxKind::class, __('Jenis')), 'rate' => Field::decimal(__('Tarif dalam persen')),
                'base_amount' => Field::money(__('Dasar pengenaan')), 'tax_amount' => Field::money(__('Nilai pajak')),
            ]),
            'payments' => Field::collection(__('Pembayaran'), self::paymentFields()),
        ];
    }

    public static function filters(): array
    {
        return [
            'status' => Filter::enum(__('Status'), 'status', InvoiceStatus::class),
            'number' => Filter::exact(__('Nomor internal'), 'number'),
            'vendor_id' => Filter::id(__('ID vendor'), 'vendor_id'),
            'purchase_order_id' => Filter::id(__('ID PO'), 'purchase_order_id'),
            'updated_since' => Filter::updatedSince(),
        ];
    }

    /** @return array<string, Field> */
    public static function paymentFields(): array
    {
        return [
            'id' => Field::integer(__('ID pembayaran')),
            'amount' => Field::money(__('Nominal')),
            'paid_at' => Field::date(__('Tanggal bayar')),
            'reference' => Field::text(__('Nomor referensi')),
        ];
    }

    protected function query(User $user): Builder
    {
        return Invoice::query()->whereNotNull('submitted_at');
    }

    protected function relations(): array
    {
        return ['vendor', 'purchaseOrder'];
    }

    protected function detailRelations(): array
    {
        return ['items.orderItem', 'taxes', 'payments'];
    }
}
