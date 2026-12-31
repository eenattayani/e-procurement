<?php

namespace App\Domain\Reporting\Reports;

use App\Domain\Administration\Models\User;
use App\Domain\Reporting\MatchingLines;
use App\Domain\Reporting\Report;
use App\Domain\Reporting\ReportColumn;
use App\Domain\Reporting\ReportFilter;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Support\CustomFields\CustomFieldEntity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class RequisitionReport extends Report
{
    public function key(): string
    {
        return 'requisitions';
    }

    public function label(): string
    {
        return __('Purchase Requisition');
    }

    public function description(): string
    {
        return __('PR menurut tanggal dibuat. Nilai estimasi termasuk pajak.');
    }

    protected function authorized(User $user): bool
    {
        return Gate::forUser($user)->allows('viewAny', PurchaseRequisition::class);
    }

    public function segments(User $user): array
    {
        return ['consuming' => __('Disetujui dan sesudahnya'), ...RequisitionStatus::options()];
    }

    public function divisions(User $user): Builder
    {
        return PurchaseRequisition::divisionsVisibleTo($user)->select('divisions.*');
    }

    public function customFieldEntity(): CustomFieldEntity
    {
        return CustomFieldEntity::PurchaseRequisition;
    }

    public function columns(User $user, ReportFilter $filter): array
    {
        return [
            ReportColumn::text('number', __('Nomor')), self::createdColumn(__('Dibuat')),
            ReportColumn::text('division', __('Divisi'), fn (PurchaseRequisition $row): ?string => $row->division?->name),
            ReportColumn::text('requester', __('Pemohon'), fn (PurchaseRequisition $row): ?string => $row->requester?->name),
            ReportColumn::text('title', __('Judul')),
            ReportColumn::text('method', __('Metode'), fn (PurchaseRequisition $row): ?string => $row->method?->label()),
            ReportColumn::money('amount', __('Estimasi')), ReportColumn::status(),
        ];
    }

    protected function rows(User $user, ReportFilter $filter): Builder
    {
        $items = MatchingLines::requisitionItems($filter)->whereColumn('pi.requisition_id', 'purchase_requisitions.id');
        $query = PurchaseRequisition::query()->visibleTo($user)->with(['division', 'requester'])->select('purchase_requisitions.*')
            ->when($filter->segment, fn (Builder $q, string $segment) => $q->whereIn('status', $segment === 'consuming' ? RequisitionStatus::consuming() : [$segment]));

        $filter->splitsAmounts()
            ? $query->selectSub((clone $items)->selectRaw('SUM(pi.estimated_total)'), 'amount')->whereExists($items)
            : $query->selectRaw('purchase_requisitions.estimated_total as amount');

        return $this->createdWithin($query, $filter)->orderByDesc('id');
    }
}
