<?php

namespace App\Domain\Invoicing;

use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Invoicing\Models\Invoice;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/** Umur utang dari invoice yang disetujui dan belum lunas, dihitung sejak jatuh tempo. */
class PayablesAging
{
    /** @return array<string, string> */
    public static function buckets(): array
    {
        return ['current' => __('Belum jatuh tempo'), 'd30' => __('1-30 hari'), 'd60' => __('31-60 hari'), 'd90' => __('61-90 hari'), 'over' => __('Lebih dari 90 hari')];
    }

    /** @return Builder<Invoice> */
    public function query(): Builder
    {
        return Invoice::query()->whereIn('status', InvoiceStatus::payable());
    }

    /**
     * @param  Builder<Invoice>  $query
     * @return Builder<Invoice>
     */
    public function inBucket(Builder $query, string $bucket): Builder
    {
        $today = CarbonImmutable::parse(Invoice::today());
        $between = fn (int $from, int $to): Builder => $query->whereBetween('due_at', [$today->subDays($to)->toDateString(), $today->subDays($from)->toDateString()]);

        return match ($bucket) {
            'current' => $query->where('due_at', '>=', $today->toDateString()),
            'd30' => $between(1, 30),
            'd60' => $between(31, 60),
            'd90' => $between(61, 90),
            default => $query->where('due_at', '<', $today->subDays(90)->toDateString()),
        };
    }

    /** @return array<string, array{count: int, total: Money}> */
    public function summary(): array
    {
        $rows = [];

        foreach (array_keys(self::buckets()) as $bucket) {
            $row = $this->inBucket($this->query(), $bucket)->selectRaw('COUNT(*) as invoices, COALESCE(SUM(payable - paid_total), 0) as total')->toBase()->first();
            $rows[$bucket] = ['count' => (int) ($row->invoices ?? 0), 'total' => Money::of((string) ($row->total ?? '0'))];
        }

        return $rows;
    }

    public function daysOverdue(Invoice $invoice): int
    {
        return $invoice->due_at === null ? 0 : (int) max(0, $invoice->due_at->diffInDays(CarbonImmutable::parse(Invoice::today())));
    }
}
