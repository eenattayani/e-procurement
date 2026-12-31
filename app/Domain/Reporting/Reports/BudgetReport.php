<?php

namespace App\Domain\Reporting\Reports;

use App\Domain\Administration\Models\User;
use App\Domain\Budget\Models\Budget;
use App\Domain\Reporting\Report;
use App\Domain\Reporting\ReportColumn;
use App\Domain\Reporting\ReportFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class BudgetReport extends Report
{
    public function key(): string
    {
        return 'budgets';
    }

    public function label(): string
    {
        return __('Anggaran');
    }

    public function description(): string
    {
        return __('Pos anggaran pada tahun yang dikenai periode terpilih. Realisasi berasal dari invoice yang disetujui.');
    }

    protected function authorized(User $user): bool
    {
        return Gate::forUser($user)->allows('viewAny', Budget::class);
    }

    public function segments(User $user): array
    {
        return ['active' => __('Aktif'), 'exhausted' => __('Sisa habis atau minus')];
    }

    public function divisions(User $user): Builder
    {
        return Budget::divisionsVisibleTo($user)->select('divisions.*');
    }

    public function columns(User $user, ReportFilter $filter): array
    {
        return [
            ReportColumn::text('code', __('Kode')), ReportColumn::text('name', __('Nama')), ReportColumn::text('fiscal_year', __('Tahun')),
            ReportColumn::text('division', __('Divisi'), fn (Budget $row): ?string => $row->division?->name),
            ReportColumn::text('category', __('Kategori'), fn (Budget $row): string => $row->category === null ? __('Semua') : $row->category->name),
            ReportColumn::money('allocated', __('Alokasi')), ReportColumn::money('reserved', __('Dicadangkan PR')), ReportColumn::money('committed', __('Komitmen PO')), ReportColumn::money('realized', __('Realisasi')),
            ReportColumn::money('remaining_amount', __('Sisa')), ReportColumn::percent('realized_percent', __('Terealisasi')),
        ];
    }

    protected function rows(User $user, ReportFilter $filter): Builder
    {
        return Budget::query()->visibleTo($user)->with(['division', 'category'])->select('budgets.*')
            ->selectRaw('allocated - reserved - committed - realized as remaining_amount, ROUND(realized / NULLIF(allocated, 0) * 100, 1) as realized_percent')
            ->when($filter->from, fn (Builder $q) => $q->where('fiscal_year', '>=', $filter->from?->year))
            ->when($filter->to, fn (Builder $q) => $q->where('fiscal_year', '<=', $filter->to?->year))
            ->when($filter->divisionId, fn (Builder $q, int $id) => $q->where('division_id', $id))
            ->when($filter->categoryId !== null, fn (Builder $q) => $q->whereIn('category_id', $filter->categoryIds() ?? []))
            ->when($filter->segment === 'active', fn (Builder $q) => $q->where('is_active', true))
            ->when($filter->segment === 'exhausted', fn (Builder $q) => $q->whereRaw('allocated - reserved - committed - realized <= 0'))
            ->orderByDesc('fiscal_year')->orderBy('code')->orderBy('id');
    }
}
