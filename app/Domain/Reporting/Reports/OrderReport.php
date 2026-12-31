<?php

namespace App\Domain\Reporting\Reports;

use App\Domain\Administration\Models\User;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Reporting\MatchingLines;
use App\Domain\Reporting\Report;
use App\Domain\Reporting\ReportColumn;
use App\Domain\Reporting\ReportFilter;
use App\Support\CustomFields\CustomFieldEntity;
use App\Support\Settings\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class OrderReport extends Report
{
    public function key(): string
    {
        return 'orders';
    }

    public function label(): string
    {
        return __('Purchase Order');
    }

    public function description(): string
    {
        return __('PO menurut tanggal dibuat. Bila disaring per divisi atau kategori, hanya bagian yang cocok yang dihitung.');
    }

    protected function authorized(User $user): bool
    {
        return Gate::forUser($user)->allows('viewAny', PurchaseOrder::class);
    }

    public function segments(User $user): array
    {
        return ['committing' => __('Disetujui dan sesudahnya'), 'awaiting_delivery' => __('Menunggu pengiriman'), 'late' => __('Lewat jadwal kirim'), ...OrderStatus::options()];
    }

    public function customFieldEntity(): CustomFieldEntity
    {
        return CustomFieldEntity::PurchaseOrder;
    }

    public function columns(User $user, ReportFilter $filter): array
    {
        return [
            ReportColumn::text('number', __('Nomor')), self::createdColumn(__('Dibuat')),
            ReportColumn::text('vendor', __('Vendor'), fn (PurchaseOrder $row): ?string => $row->vendor?->name),
            ReportColumn::text('source', __('Sumber'), fn (PurchaseOrder $row): string => $row->source->label()),
            ReportColumn::date('delivery_at', __('Jadwal kirim')),
            ReportColumn::money('base_amount', __('Sebelum pajak')), ReportColumn::money('amount', __('Total')), ReportColumn::status(),
        ];
    }

    protected function rows(User $user, ReportFilter $filter): Builder
    {
        $lines = MatchingLines::orderAllocations($filter)->whereColumn('oi.purchase_order_id', 'purchase_orders.id');
        $query = PurchaseOrder::query()->with('vendor')->select('purchase_orders.*');

        match ($filter->segment) {
            null => $query,
            'committing' => $query->whereIn('status', OrderStatus::committing()),
            'awaiting_delivery' => $query->whereIn('status', self::awaiting()),
            'late' => $query->whereIn('status', self::awaiting())->where('delivery_at', '<', now(app(Settings::class)->timezone())->toDateString()),
            default => $query->where('status', $filter->segment),
        };

        $filter->splitsAmounts()
            ? $query->selectSub((clone $lines)->selectRaw('ROUND(SUM(oi.line_total * a.quantity / oi.quantity), 2)'), 'base_amount')
                ->selectSub((clone $lines)->selectRaw('SUM(a.amount)'), 'amount')->whereExists($lines)
            : $query->selectRaw('purchase_orders.tax_base as base_amount, purchase_orders.total as amount');

        return $this->createdWithin($query, $filter)->orderByDesc('id');
    }

    /** @return list<OrderStatus> */
    private static function awaiting(): array
    {
        return [OrderStatus::Sent, OrderStatus::Acknowledged, OrderStatus::PartiallyReceived];
    }
}
