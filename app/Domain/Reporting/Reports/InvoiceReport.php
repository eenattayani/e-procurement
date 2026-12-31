<?php

namespace App\Domain\Reporting\Reports;

use App\Domain\Administration\Models\User;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Reporting\MatchingLines;
use App\Domain\Reporting\Report;
use App\Domain\Reporting\ReportColumn;
use App\Domain\Reporting\ReportFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class InvoiceReport extends Report
{
    public function key(): string
    {
        return 'invoices';
    }

    public function label(): string
    {
        return __('Invoice');
    }

    public function description(): string
    {
        return __('Invoice yang sudah diajukan, menurut tanggal invoice. Bila disaring per divisi atau kategori, nominalnya dibagi sebanding dengan isi PO.');
    }

    protected function authorized(User $user): bool
    {
        return Gate::forUser($user)->allows('viewAny', Invoice::class);
    }

    public function segments(User $user): array
    {
        return [
            'in_process' => __('Menunggu diperiksa atau disetujui'), 'payable' => __('Belum lunas'), 'overdue' => __('Lewat jatuh tempo'),
            ...array_diff_key(InvoiceStatus::options(), [InvoiceStatus::Draft->value => true]),
        ];
    }

    /**
     * Bagian nominal invoice yang cocok dengan saringan, antara 0 dan 1.
     *
     * @return array{sql: string, bindings: list<mixed>}
     */
    public static function share(ReportFilter $filter): array
    {
        if (! $filter->splitsAmounts()) {
            return ['sql' => '1', 'bindings' => []];
        }

        $lines = MatchingLines::orderAllocations($filter)->join('invoice_items as ii', 'ii.po_item_id', '=', 'oi.id')->whereColumn('ii.invoice_id', 'invoices.id')
            ->selectRaw('SUM((ii.line_total + ii.tax_amount) * a.quantity / oi.quantity)');

        return ['sql' => "(COALESCE(({$lines->toSql()}), 0) / NULLIF(invoices.total, 0))", 'bindings' => $lines->getBindings()];
    }

    public function columns(User $user, ReportFilter $filter): array
    {
        return [
            ReportColumn::text('number', __('Nomor')), ReportColumn::text('vendor_invoice_number', __('Nomor vendor')),
            ReportColumn::text('vendor', __('Vendor'), fn (Invoice $row): ?string => $row->vendor?->name),
            ReportColumn::text('order', __('PO'), fn (Invoice $row): ?string => $row->purchaseOrder?->number),
            ReportColumn::date('invoice_date', __('Tanggal')), ReportColumn::date('due_at', __('Jatuh tempo')),
            ReportColumn::money('amount', __('Total')), ReportColumn::money('withheld_amount', __('PPh dipotong')), ReportColumn::money('payable_amount', __('Yang dibayar')),
            ReportColumn::money('paid_amount', __('Sudah dibayar')), ReportColumn::money('outstanding_amount', __('Sisa')), ReportColumn::status(),
        ];
    }

    protected function rows(User $user, ReportFilter $filter): Builder
    {
        $query = Invoice::query()->whereNotNull('submitted_at')->with(['vendor', 'purchaseOrder'])->select('invoices.*');
        $share = self::share($filter);

        foreach ([
            'amount' => 'invoices.total', 'withheld_amount' => 'invoices.withholding_total', 'payable_amount' => 'invoices.payable', 'paid_amount' => 'invoices.paid_total',
            // Sisa hanya berarti utang setelah invoice disetujui.
            'outstanding_amount' => "IF(invoices.status IN ('approved', 'partially_paid'), invoices.payable - invoices.paid_total, 0)",
        ] as $alias => $value) {
            $query->selectRaw("ROUND({$value} * {$share['sql']}, 2) as {$alias}", $share['bindings']);
        }

        if ($filter->splitsAmounts()) {
            $query->whereExists(MatchingLines::orderAllocations($filter)->join('invoice_items as ii', 'ii.po_item_id', '=', 'oi.id')->whereColumn('ii.invoice_id', 'invoices.id'));
        }

        match ($filter->segment) {
            null => $query,
            'in_process' => $query->whereIn('status', InvoiceStatus::inProcess()),
            'payable' => $query->whereIn('status', InvoiceStatus::payable()),
            'overdue' => $query->whereIn('status', InvoiceStatus::payable())->where('due_at', '<', Invoice::today()),
            default => $query->where('status', $filter->segment),
        };

        return $query->when($filter->from, fn (Builder $q) => $q->where('invoice_date', '>=', $filter->from?->toDateString()))
            ->when($filter->to, fn (Builder $q) => $q->where('invoice_date', '<=', $filter->to?->toDateString()))
            ->orderByDesc('id');
    }
}
