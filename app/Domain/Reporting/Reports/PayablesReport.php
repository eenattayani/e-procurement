<?php

namespace App\Domain\Reporting\Reports;

use App\Domain\Administration\Models\User;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Invoicing\PayablesAging;
use App\Domain\Reporting\Report;
use App\Domain\Reporting\ReportColumn;
use App\Domain\Reporting\ReportFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/** Isi halaman Umur utang, untuk diekspor dari sana. */
class PayablesReport extends Report
{
    public function __construct(private readonly PayablesAging $aging) {}

    public function key(): string
    {
        return 'payables';
    }

    public function label(): string
    {
        return __('Umur utang');
    }

    public function description(): string
    {
        return __('Invoice yang disetujui dan belum lunas, dihitung sejak jatuh tempo.');
    }

    protected function authorized(User $user): bool
    {
        return Gate::forUser($user)->allows('viewAny', Invoice::class);
    }

    public function isListed(): bool
    {
        return false;
    }

    public function filters(): array
    {
        return [];
    }

    public function segments(User $user): array
    {
        return PayablesAging::buckets();
    }

    public function columns(User $user, ReportFilter $filter): array
    {
        return [
            ReportColumn::text('number', __('Nomor')), ReportColumn::text('vendor_invoice_number', __('Nomor vendor')),
            ReportColumn::text('vendor', __('Vendor'), fn (Invoice $row): ?string => $row->vendor?->name),
            ReportColumn::text('order', __('PO'), fn (Invoice $row): ?string => $row->purchaseOrder?->number),
            ReportColumn::date('due_at', __('Jatuh tempo')),
            ReportColumn::text('overdue_days', __('Lewat (hari)'), fn (Invoice $row): string => (string) $this->aging->daysOverdue($row)),
            ReportColumn::money('payable', __('Yang dibayar')), ReportColumn::money('paid_total', __('Sudah dibayar')), ReportColumn::money('outstanding_amount', __('Sisa')),
        ];
    }

    protected function rows(User $user, ReportFilter $filter): Builder
    {
        $query = $this->aging->query()->with(['vendor', 'purchaseOrder'])->select('invoices.*')->selectRaw('payable - paid_total as outstanding_amount')
            ->when($filter->vendorId, fn (Builder $q, int $id) => $q->where('vendor_id', $id));

        return ($filter->segment === null ? $query : $this->aging->inBucket($query, $filter->segment))->orderBy('due_at')->orderBy('id');
    }
}
