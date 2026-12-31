<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Administration\Models\User;
use App\Domain\Integration\Enums\ApiScope;
use App\Domain\Receiving\Enums\ReceiptStatus;
use App\Domain\Receiving\Enums\ReceiptType;
use App\Domain\Receiving\Models\Receipt;
use App\Http\Api\Field;
use App\Http\Api\Filter;
use Illuminate\Database\Eloquent\Builder;

class ReceiptController extends ReadController
{
    public static function scope(): ApiScope
    {
        return ApiScope::ReceiptsRead;
    }

    public static function name(): string
    {
        return 'Receipt';
    }

    public static function label(): string
    {
        return __('Penerimaan');
    }

    public static function fields(): array
    {
        return [
            'id' => Field::integer('ID'),
            'number' => Field::text(__('Nomor penerimaan'), nullable: true),
            'type' => Field::enum(ReceiptType::class, __('Jenis')),
            'status' => Field::enum(ReceiptStatus::class, __('Status')),
            'purchase_order' => Field::object(__('PO'), ['id' => Field::integer(__('ID PO')), 'number' => Field::text(__('Nomor PO')), 'vendor_id' => Field::integer(__('ID vendor'))], 'purchaseOrder'),
            'contract_term_id' => Field::integer(__('ID termin kontrak untuk progres jasa'), nullable: true),
            'delivery_note_number' => Field::text(__('Nomor surat jalan'), nullable: true),
            'received_at' => Field::date(__('Tanggal diterima')),
            'posted_at' => Field::dateTime(__('Disahkan'), nullable: true),
            'created_at' => Field::dateTime(__('Dibuat')),
            'updated_at' => Field::dateTime(__('Terakhir diubah')),
        ];
    }

    public static function detailFields(): array
    {
        return [
            'note' => Field::text(__('Catatan'), nullable: true),
            'received_by' => Field::text(__('Dicatat oleh'), 'creator.name'),
            'items' => Field::collection(__('Item'), [
                'id' => Field::integer(__('ID item penerimaan')),
                'purchase_order_item_id' => Field::integer(__('ID item PO'), 'po_item_id'),
                'description' => Field::text(__('Uraian'), 'orderItem.description'),
                'unit_code' => Field::text(__('Kode satuan'), 'orderItem.unit.code'),
                'quantity_received' => Field::decimal(__('Datang')),
                'quantity_accepted' => Field::decimal(__('Diterima baik')),
                'quantity_rejected' => Field::decimal(__('Ditolak')),
                'quantity_returned' => Field::decimal(__('Diretur')),
                'nonconformity' => Field::text(__('Ketidaksesuaian'), nullable: true),
            ]),
        ];
    }

    public static function filters(): array
    {
        return [
            'status' => Filter::enum(__('Status'), 'status', ReceiptStatus::class),
            'number' => Filter::exact(__('Nomor penerimaan'), 'number'),
            'purchase_order_id' => Filter::id(__('ID PO'), 'purchase_order_id'),
            'updated_since' => Filter::updatedSince(),
        ];
    }

    protected function query(User $user): Builder
    {
        return Receipt::query();
    }

    protected function relations(): array
    {
        return ['purchaseOrder'];
    }

    protected function detailRelations(): array
    {
        return ['creator', 'items.orderItem.unit'];
    }
}
