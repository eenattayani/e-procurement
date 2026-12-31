<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Administration\Models\User;
use App\Domain\Integration\Enums\ApiScope;
use App\Domain\Master\Enums\TaxKind;
use App\Domain\Ordering\Enums\OrderSource;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Http\Api\Field;
use App\Http\Api\Filter;
use Illuminate\Database\Eloquent\Builder;

class PurchaseOrderController extends ReadController
{
    public static function scope(): ApiScope
    {
        return ApiScope::OrdersRead;
    }

    public static function name(): string
    {
        return 'PurchaseOrder';
    }

    public static function label(): string
    {
        return __('Purchase Order');
    }

    public static function fields(): array
    {
        return [
            'id' => Field::integer('ID'),
            'number' => Field::text(__('Nomor PO. Kosong selama belum diajukan'), nullable: true),
            'version' => Field::integer(__('Versi')),
            'status' => Field::enum(OrderStatus::class, __('Status')),
            'source' => Field::enum(OrderSource::class, __('Asal PO')),
            'vendor' => Field::object(__('Vendor'), ['id' => Field::integer(__('ID vendor')), 'number' => Field::text(__('Nomor vendor'), nullable: true), 'name' => Field::text(__('Nama vendor')), 'npwp' => Field::text('NPWP', nullable: true)]),
            'contract_number' => Field::text(__('Nomor kontrak payung'), 'contract.number', nullable: true),
            'subtotal' => Field::money(__('Subtotal')),
            'discount' => Field::money(__('Diskon')),
            'tax_base' => Field::money(__('DPP')),
            'tax_total' => Field::money(__('Pajak')),
            'total' => Field::money(__('Total')),
            'delivery_at' => Field::date(__('Jadwal kirim'), nullable: true),
            'approved_at' => Field::dateTime(__('Disetujui'), nullable: true),
            'sent_at' => Field::dateTime(__('Dikirim ke vendor'), nullable: true),
            'acknowledged_at' => Field::dateTime(__('Dikonfirmasi vendor'), nullable: true),
            'created_at' => Field::dateTime(__('Dibuat')),
            'updated_at' => Field::dateTime(__('Terakhir diubah')),
        ];
    }

    public static function detailFields(): array
    {
        return [
            'payment_term' => Field::object(__('Syarat bayar'), ['code' => Field::text(__('Kode')), 'name' => Field::text(__('Nama')), 'due_days' => Field::integer(__('Jatuh tempo dalam hari'))], 'paymentTerm', nullable: true),
            'delivery_address' => Field::text(__('Alamat kirim'), nullable: true),
            'note' => Field::text(__('Catatan'), nullable: true),
            'items' => Field::collection(__('Item'), [
                'id' => Field::integer(__('ID item PO')),
                'sequence' => Field::integer(__('Urutan')),
                'description' => Field::text(__('Uraian')),
                'specification' => Field::text(__('Spesifikasi'), nullable: true),
                'unit_code' => Field::text(__('Kode satuan'), 'unit.code'),
                'quantity' => Field::decimal(__('Kuantitas')),
                'unit_price' => Field::money(__('Harga satuan')),
                'discount' => Field::money(__('Diskon')),
                'line_total' => Field::money(__('Setelah diskon, sebelum pajak')),
                'tax_amount' => Field::money(__('Pajak')),
                'received_quantity' => Field::decimal(__('Jumlah diterima baik')),
                'invoiced_quantity' => Field::decimal(__('Jumlah ditagih')),
                'allocations' => Field::collection(__('PR dan anggaran yang dipenuhi baris ini'), [
                    'requisition_id' => Field::integer(__('ID PR'), 'requisitionItem.requisition_id'),
                    'requisition_number' => Field::text(__('Nomor PR'), 'requisitionItem.requisition.number'),
                    'requisition_item_id' => Field::integer(__('ID item PR'), 'pr_item_id'),
                    'budget_code' => Field::text(__('Kode anggaran'), 'budget.code'),
                    'quantity' => Field::decimal(__('Kuantitas')),
                    'amount' => Field::money(__('Nilai termasuk pajak')),
                ]),
            ]),
            'taxes' => Field::collection(__('Pajak dengan salinan tarif saat transaksi'), [
                'code' => Field::text(__('Kode pajak')), 'name' => Field::text(__('Nama pajak')), 'kind' => Field::enum(TaxKind::class, __('Jenis')), 'rate' => Field::decimal(__('Tarif dalam persen')),
                'base_amount' => Field::money(__('Dasar pengenaan')), 'tax_amount' => Field::money(__('Nilai pajak')),
            ]),
            'custom_fields' => Field::customFields(),
        ];
    }

    public static function filters(): array
    {
        return [
            'status' => Filter::enum(__('Status'), 'status', OrderStatus::class),
            'number' => Filter::exact(__('Nomor PO'), 'number'),
            'vendor_id' => Filter::id(__('ID vendor'), 'vendor_id'),
            'updated_since' => Filter::updatedSince(),
        ];
    }

    protected function query(User $user): Builder
    {
        return PurchaseOrder::query();
    }

    protected function relations(): array
    {
        return ['vendor', 'contract'];
    }

    protected function detailRelations(): array
    {
        return ['paymentTerm', 'items.unit', 'items.allocations.requisitionItem.requisition', 'items.allocations.budget', 'taxes'];
    }
}
