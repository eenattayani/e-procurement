<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Administration\Models\User;
use App\Domain\Budget\Models\Budget;
use App\Domain\Integration\Enums\ApiScope;
use App\Http\Api\Field;
use App\Http\Api\Filter;
use Illuminate\Database\Eloquent\Builder;

class BudgetController extends ReadController
{
    public static function scope(): ApiScope
    {
        return ApiScope::BudgetsRead;
    }

    public static function name(): string
    {
        return 'Budget';
    }

    public static function label(): string
    {
        return __('Anggaran');
    }

    public static function fields(): array
    {
        return [
            'id' => Field::integer('ID'),
            'fiscal_year' => Field::integer(__('Tahun anggaran')),
            'code' => Field::text(__('Kode, unik per tahun')),
            'name' => Field::text(__('Nama')),
            'division_code' => Field::text(__('Kode divisi'), 'division.code'),
            'category_code' => Field::text(__('Kode kategori. Kosong berarti semua kategori'), 'category.code', nullable: true),
            'funding_source' => Field::text(__('Sumber anggaran')),
            'is_active' => Field::boolean(__('Aktif')),
            'allocated' => Field::money(__('Alokasi')),
            'reserved' => Field::money(__('Dicadangkan PR')),
            'committed' => Field::money(__('Terikat PO')),
            'realized' => Field::money(__('Terealisasi')),
            'available' => Field::money(__('Tersedia'), fn (Budget $budget): string => $budget->available()->amount),
            'created_at' => Field::dateTime(__('Dibuat')),
            'updated_at' => Field::dateTime(__('Terakhir diubah')),
        ];
    }

    public static function filters(): array
    {
        return [
            'fiscal_year' => Filter::id(__('Tahun anggaran'), 'fiscal_year'),
            'code' => Filter::exact(__('Kode'), 'code'),
            'division_code' => new Filter(__('Kode divisi'), ['string', 'max:50'], ['type' => 'string'], fn (Builder $query, mixed $value) => $query->whereHas('division', fn (Builder $division) => $division->where('code', $value))),
            'updated_since' => Filter::updatedSince(),
        ];
    }

    protected function query(User $user): Builder
    {
        return Budget::query()->visibleTo($user);
    }

    protected function relations(): array
    {
        return ['division', 'category'];
    }
}
