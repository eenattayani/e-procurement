<?php

namespace App\Domain\Reporting\Reports;

use App\Domain\Administration\Models\User;
use App\Domain\Planning\Models\ProcurementPlan;
use App\Domain\Planning\Models\ProcurementPlanItem;
use App\Domain\Planning\PlanRealization;
use App\Domain\Reporting\Report;
use App\Domain\Reporting\ReportColumn;
use App\Domain\Reporting\ReportFilter;
use App\Support\Modules\Module;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/** Isi halaman Rencana dan realisasi, untuk diekspor dari sana. */
class PlanRealizationReport extends Report
{
    public function __construct(private readonly PlanRealization $realization) {}

    public function key(): string
    {
        return 'plan-realization';
    }

    public function label(): string
    {
        return __('Rencana dan realisasi');
    }

    public function description(): string
    {
        return __('Item rencana yang berlaku dibandingkan dengan PR dan PO yang disetujui.');
    }

    public function module(): Module
    {
        return Module::Planning;
    }

    protected function authorized(User $user): bool
    {
        return Gate::forUser($user)->allows('viewAny', ProcurementPlan::class);
    }

    public function isListed(): bool
    {
        return false;
    }

    public function divisions(User $user): Builder
    {
        return ProcurementPlan::divisionsVisibleTo($user)->select('divisions.*');
    }

    public function columns(User $user, ReportFilter $filter): array
    {
        return [
            ReportColumn::text('plan', __('Rencana'), fn (ProcurementPlanItem $row): ?string => $row->plan?->number),
            ReportColumn::text('division', __('Divisi'), fn (ProcurementPlanItem $row): ?string => $row->plan?->division?->name),
            ReportColumn::text('month', __('Bulan'), fn (ProcurementPlanItem $row): string => ProcurementPlanItem::months()[$row->planned_month]),
            ReportColumn::text('category', __('Kategori'), fn (ProcurementPlanItem $row): ?string => $row->category?->name), ReportColumn::text('name', __('Uraian')),
            ReportColumn::money('estimated_amount', __('Nilai rencana')), ReportColumn::money('approved_total', __('PR disetujui')), ReportColumn::money('ordered_total', __('PO disetujui')),
        ];
    }

    protected function rows(User $user, ReportFilter $filter): Builder
    {
        return $this->realization->items($user)->withApprovedTotal()->withOrderedTotal()->with(['plan.division', 'category'])
            ->whereHas('plan', fn (Builder $plan) => $plan
                ->when($filter->from, fn (Builder $q) => $q->where('fiscal_year', '>=', $filter->from?->year))
                ->when($filter->to, fn (Builder $q) => $q->where('fiscal_year', '<=', $filter->to?->year))
                ->when($filter->divisionId, fn (Builder $q, int $id) => $q->where('division_id', $id)))
            ->when($filter->categoryId !== null, fn (Builder $q) => $q->whereIn('category_id', $filter->categoryIds() ?? []))
            ->orderBy('planned_month')->orderBy('id');
    }
}
