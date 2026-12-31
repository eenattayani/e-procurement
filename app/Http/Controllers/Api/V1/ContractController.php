<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Administration\Models\User;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Enums\TermStatus;
use App\Domain\Contract\Models\Contract;
use App\Domain\Integration\Enums\ApiScope;
use App\Http\Api\Field;
use App\Http\Api\Filter;
use App\Support\Modules\Module;
use Illuminate\Database\Eloquent\Builder;

class ContractController extends ReadController
{
    public static function scope(): ApiScope
    {
        return ApiScope::ContractsRead;
    }

    public static function name(): string
    {
        return 'Contract';
    }

    public static function label(): string
    {
        return __('Kontrak');
    }

    public static function module(): Module
    {
        return Module::Contract;
    }

    public static function fields(): array
    {
        return [
            'id' => Field::integer('ID'),
            'number' => Field::text(__('Nomor kontrak. Kosong selama belum diajukan'), nullable: true),
            'title' => Field::text(__('Judul')),
            'status' => Field::enum(ContractStatus::class, __('Status')),
            'vendor' => Field::object(__('Vendor'), ['id' => Field::integer(__('ID vendor')), 'number' => Field::text(__('Nomor vendor'), nullable: true), 'name' => Field::text(__('Nama vendor')), 'npwp' => Field::text('NPWP', nullable: true)]),
            'value' => Field::money(__('Nilai awal termasuk pajak')),
            'current_value' => Field::money(__('Nilai termasuk addendum yang disetujui')),
            'starts_at' => Field::date(__('Mulai')),
            'ends_at' => Field::date(__('Berakhir')),
            'activated_at' => Field::dateTime(__('Berlaku sejak'), nullable: true),
            'created_at' => Field::dateTime(__('Dibuat')),
            'updated_at' => Field::dateTime(__('Terakhir diubah')),
        ];
    }

    public static function detailFields(): array
    {
        return [
            'description' => Field::text(__('Keterangan'), nullable: true),
            'closed_at' => Field::dateTime(__('Ditutup'), nullable: true),
            'close_reason' => Field::text(__('Alasan ditutup'), nullable: true),
            'terms' => Field::collection(__('Termin'), [
                'id' => Field::integer(__('ID termin')), 'sequence' => Field::integer(__('Urutan')), 'name' => Field::text(__('Nama termin')),
                'percentage' => Field::decimal(__('Persentase')), 'amount' => Field::money(__('Nilai')), 'status' => Field::enum(TermStatus::class, __('Status')),
            ]),
            'orders' => Field::collection(__('PO di bawah kontrak ini'), ['id' => Field::integer(__('ID PO')), 'number' => Field::text(__('Nomor PO'), nullable: true), 'total' => Field::money(__('Total'))]),
            'custom_fields' => Field::customFields(),
        ];
    }

    public static function filters(): array
    {
        return [
            'status' => Filter::enum(__('Status'), 'status', ContractStatus::class),
            'number' => Filter::exact(__('Nomor kontrak'), 'number'),
            'vendor_id' => Filter::id(__('ID vendor'), 'vendor_id'),
            'updated_since' => Filter::updatedSince(),
        ];
    }

    protected function query(User $user): Builder
    {
        return Contract::query();
    }

    protected function relations(): array
    {
        return ['vendor'];
    }

    protected function detailRelations(): array
    {
        return ['terms', 'orders'];
    }
}
