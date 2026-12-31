<?php

namespace App\Domain\Reporting\Reports;

use App\Domain\Administration\Models\User;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Reporting\Enums\ColumnTotal;
use App\Domain\Reporting\MatchingLines;
use App\Domain\Reporting\Report;
use App\Domain\Reporting\ReportColumn;
use App\Domain\Reporting\ReportFilter;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Support\Settings\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Umur proses dari pengajuan PR pertama sampai PO pertamanya disetujui. Revisi PR maupun PO tidak mengulang hitungan. */
class CycleTimeReport extends Report
{
    public function key(): string
    {
        return 'cycle-time';
    }

    public function label(): string
    {
        return __('Umur proses PR sampai PO');
    }

    public function description(): string
    {
        return __('PR menurut tanggal pertama diajukan. Selesai berarti PO pertamanya sudah disetujui. Umur dalam hari kalender.');
    }

    protected function authorized(User $user): bool
    {
        return Gate::forUser($user)->allows('viewAny', PurchaseRequisition::class);
    }

    public function segments(User $user): array
    {
        return ['completed' => __('Sudah menjadi PO'), 'running' => __('Masih berjalan')];
    }

    public function divisions(User $user): Builder
    {
        return PurchaseRequisition::divisionsVisibleTo($user)->select('divisions.*');
    }

    public function columns(User $user, ReportFilter $filter): array
    {
        $timezone = app(Settings::class)->timezone();
        $day = fn (string $key): \Closure => fn (PurchaseRequisition $row): ?string => $row->getAttribute($key) === null ? null : Date::parse((string) $row->getAttribute($key), 'UTC')->timezone($timezone)->toDateString();

        return [
            ReportColumn::text('number', __('Nomor')), ReportColumn::text('title', __('Judul')),
            ReportColumn::text('division', __('Divisi'), fn (PurchaseRequisition $row): ?string => $row->division?->name),
            ReportColumn::text('method', __('Metode'), fn (PurchaseRequisition $row): ?string => $row->method?->label()),
            ReportColumn::date('first_submitted_at', __('Pertama diajukan'), $day('first_submitted_at')), ReportColumn::date('first_ordered_at', __('PO disetujui'), $day('first_ordered_at')),
            ReportColumn::number('completed_days', __('Selesai dalam (hari)'), ColumnTotal::Average), ReportColumn::number('running_days', __('Sudah berjalan (hari)'), ColumnTotal::Average),
            ReportColumn::status(),
        ];
    }

    protected function rows(User $user, ReportFilter $filter): Builder
    {
        $submitted = DB::table('approval_requests')->where('approvable_type', (new PurchaseRequisition)->getMorphClass())->whereColumn('approvable_id', 'purchase_requisitions.id')->selectRaw('MIN(approval_requests.created_at)');
        $ordered = DB::table('purchase_order_versions as v')->join('purchase_orders as po', 'po.id', '=', 'v.purchase_order_id')->join('purchase_order_items as oi', 'oi.purchase_order_id', '=', 'po.id')
            ->join('purchase_order_item_allocations as a', 'a.po_item_id', '=', 'oi.id')->join('purchase_requisition_items as pi', 'pi.id', '=', 'a.pr_item_id')
            ->whereColumn('pi.requisition_id', 'purchase_requisitions.id')->where('po.status', '!=', OrderStatus::Cancelled->value)->selectRaw('MIN(v.approved_at)');
        $minutes = fn (string $from, string $to): string => "ROUND(TIMESTAMPDIFF(MINUTE, {$from}, {$to}) / 1440, 1)";
        $running = [RequisitionStatus::Submitted->value, RequisitionStatus::Revision->value, RequisitionStatus::Approved->value, RequisitionStatus::InSourcing->value, RequisitionStatus::PartiallyOrdered->value];

        // Tabel turunan membuat kedua tanggal dihitung sekali dan dapat dipakai menyaring.
        $timeline = PurchaseRequisition::query()->visibleTo($user)->select('purchase_requisitions.id')->selectSub($submitted, 'first_submitted_at')->selectSub($ordered, 'first_ordered_at')
            ->when($filter->splitsAmounts(), fn (Builder $q) => $q->whereExists(MatchingLines::requisitionItems($filter)->whereColumn('pi.requisition_id', 'purchase_requisitions.id')));

        return PurchaseRequisition::query()->with('division')->joinSub($timeline, 'timeline', 'timeline.id', '=', 'purchase_requisitions.id')
            ->select(['purchase_requisitions.*', 'timeline.first_submitted_at', 'timeline.first_ordered_at'])
            ->selectRaw($minutes('timeline.first_submitted_at', 'timeline.first_ordered_at').' as completed_days')
            ->selectRaw('IF(timeline.first_ordered_at IS NULL, '.$minutes('timeline.first_submitted_at', '?').', NULL) as running_days', [now()->toDateTimeString()])
            ->whereNotNull('timeline.first_submitted_at')
            ->when($filter->fromUtc(), fn (Builder $q, string $from) => $q->where('timeline.first_submitted_at', '>=', $from))
            ->when($filter->untilUtc(), fn (Builder $q, string $until) => $q->where('timeline.first_submitted_at', '<', $until))
            // PR yang ditolak atau dibatalkan sebelum menjadi PO tidak punya umur proses.
            ->where(fn (Builder $q) => $q
                ->when($filter->segment !== 'running', fn (Builder $done) => $done->orWhereNotNull('timeline.first_ordered_at'))
                ->when($filter->segment !== 'completed', fn (Builder $open) => $open->orWhere(fn (Builder $w) => $w->whereNull('timeline.first_ordered_at')->whereIn('purchase_requisitions.status', $running))))
            ->orderByDesc('purchase_requisitions.id');
    }
}
