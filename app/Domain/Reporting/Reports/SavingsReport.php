<?php

namespace App\Domain\Reporting\Reports;

use App\Domain\Administration\Models\User;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Reporting\MatchingLines;
use App\Domain\Reporting\Report;
use App\Domain\Reporting\ReportColumn;
use App\Domain\Reporting\ReportFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/** penghematan = nilai estimasi PR - nilai PO sebelum pajak (PRD M15). Keduanya sebelum pajak dan untuk jumlah yang sama. */
class SavingsReport extends Report
{
    public function key(): string
    {
        return 'savings';
    }

    public function label(): string
    {
        return __('Penghematan');
    }

    public function description(): string
    {
        return __('Estimasi PR dikurangi nilai PO, keduanya sebelum pajak. Hanya PO yang sudah disetujui, menurut tanggal dibuat.');
    }

    protected function authorized(User $user): bool
    {
        return Gate::forUser($user)->allows('viewAny', PurchaseOrder::class);
    }

    public function segments(User $user): array
    {
        return ['saved' => __('Lebih hemat dari estimasi'), 'exceeded' => __('Melebihi estimasi')];
    }

    public function columns(User $user, ReportFilter $filter): array
    {
        return [
            ReportColumn::text('number', __('Nomor PO')), self::createdColumn(__('Dibuat')),
            ReportColumn::text('vendor', __('Vendor'), fn (PurchaseOrder $row): ?string => $row->vendor?->name),
            ReportColumn::text('source', __('Sumber'), fn (PurchaseOrder $row): string => $row->source->label()),
            ReportColumn::money('estimate_amount', __('Estimasi PR')), ReportColumn::money('base_amount', __('Nilai PO')), ReportColumn::money('amount', __('Penghematan')),
            ReportColumn::percent('saving_percent', __('Persentase')),
        ];
    }

    protected function rows(User $user, ReportFilter $filter): Builder
    {
        $lines = MatchingLines::orderAllocations($filter)->groupBy('oi.purchase_order_id')
            ->selectRaw('oi.purchase_order_id, ROUND(SUM(pi.estimated_subtotal * a.quantity / pi.quantity), 2) as estimate_amount, ROUND(SUM(oi.line_total * a.quantity / oi.quantity), 2) as base_amount');

        $query = PurchaseOrder::query()->with('vendor')->joinSub($lines, 'compared', 'compared.purchase_order_id', '=', 'purchase_orders.id')
            ->select(['purchase_orders.*', 'compared.estimate_amount', 'compared.base_amount'])
            ->selectRaw('compared.estimate_amount - compared.base_amount as amount, ROUND((compared.estimate_amount - compared.base_amount) / NULLIF(compared.estimate_amount, 0) * 100, 1) as saving_percent')
            ->whereIn('purchase_orders.status', OrderStatus::committing())
            ->when($filter->segment === 'saved', fn (Builder $q) => $q->whereColumn('compared.estimate_amount', '>', 'compared.base_amount'))
            ->when($filter->segment === 'exceeded', fn (Builder $q) => $q->whereColumn('compared.estimate_amount', '<', 'compared.base_amount'));

        return $this->createdWithin($query, $filter)->orderByDesc('purchase_orders.id');
    }
}
