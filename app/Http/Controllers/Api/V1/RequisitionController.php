<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Administration\Models\User;
use App\Domain\Integration\Enums\ApiScope;
use App\Domain\Requisition\Enums\ProcurementMethod;
use App\Domain\Requisition\Enums\RequisitionPriority;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Http\Api\Field;
use App\Http\Api\Filter;
use Illuminate\Database\Eloquent\Builder;

class RequisitionController extends ReadController
{
    public static function scope(): ApiScope
    {
        return ApiScope::RequisitionsRead;
    }

    public static function name(): string
    {
        return 'PurchaseRequisition';
    }

    public static function label(): string
    {
        return __('Purchase Requisition');
    }

    public static function fields(): array
    {
        return [
            'id' => Field::integer('ID'),
            'number' => Field::text(__('Nomor PR. Kosong selama belum diajukan'), nullable: true),
            'title' => Field::text(__('Judul')),
            'status' => Field::enum(RequisitionStatus::class, __('Status')),
            'division' => Field::object(__('Divisi'), ['code' => Field::text(__('Kode divisi')), 'name' => Field::text(__('Nama divisi'))]),
            'requester' => Field::text(__('Nama pemohon'), 'requester.name'),
            'priority' => Field::enum(RequisitionPriority::class, __('Prioritas')),
            'needed_at' => Field::date(__('Tanggal dibutuhkan'), nullable: true),
            'method' => Field::enum(ProcurementMethod::class, __('Metode pengadaan'), nullable: true),
            'estimated_total' => Field::money(__('Estimasi termasuk pajak')),
            'submitted_at' => Field::dateTime(__('Diajukan'), nullable: true),
            'approved_at' => Field::dateTime(__('Disetujui'), nullable: true),
            'created_at' => Field::dateTime(__('Dibuat')),
            'updated_at' => Field::dateTime(__('Terakhir diubah')),
        ];
    }

    public static function detailFields(): array
    {
        return [
            'purpose' => Field::text(__('Tujuan'), nullable: true),
            'is_unplanned' => Field::boolean(__('Di luar rencana')),
            'unplanned_reason' => Field::text(__('Alasan di luar rencana'), nullable: true),
            'is_over_budget' => Field::boolean(__('Melebihi anggaran')),
            'estimated_subtotal' => Field::money(__('Estimasi sebelum pajak')),
            'estimated_tax' => Field::money(__('Estimasi pajak')),
            'items' => Field::collection(__('Item'), [
                'id' => Field::integer(__('ID item PR')),
                'sequence' => Field::integer(__('Urutan')),
                'item_code' => Field::text(__('Kode barang atau jasa di master'), 'item.code', nullable: true),
                'category_code' => Field::text(__('Kode kategori'), 'category.code'),
                'budget_code' => Field::text(__('Kode anggaran'), 'budget.code', nullable: true),
                'description' => Field::text(__('Uraian')),
                'specification' => Field::text(__('Spesifikasi'), nullable: true),
                'unit_code' => Field::text(__('Kode satuan'), 'unit.code'),
                'quantity' => Field::decimal(__('Kuantitas')),
                'estimated_price' => Field::money(__('Estimasi harga satuan')),
                'estimated_total' => Field::money(__('Estimasi termasuk pajak')),
                'ordered_quantity' => Field::decimal(__('Jumlah yang sudah dipesan')),
                'closed_quantity' => Field::decimal(__('Jumlah yang tidak jadi dipesan dan sudah ditutup')),
            ]),
            'custom_fields' => Field::customFields(),
        ];
    }

    public static function filters(): array
    {
        return [
            'status' => Filter::enum(__('Status'), 'status', RequisitionStatus::class),
            'number' => Filter::exact(__('Nomor PR'), 'number'),
            'division_code' => new Filter(__('Kode divisi'), ['string', 'max:50'], ['type' => 'string'], fn (Builder $query, mixed $value) => $query->whereHas('division', fn (Builder $division) => $division->where('code', $value))),
            'updated_since' => Filter::updatedSince(),
        ];
    }

    protected function query(User $user): Builder
    {
        return PurchaseRequisition::query()->visibleTo($user);
    }

    protected function relations(): array
    {
        return ['division', 'requester'];
    }

    protected function detailRelations(): array
    {
        return ['items.item', 'items.category', 'items.budget', 'items.unit'];
    }
}
