<?php

namespace App\Domain\Reporting\Reports;

use App\Domain\Administration\Models\User;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Performance\Enums\EvaluationStatus;
use App\Domain\Performance\Models\VendorEvaluation;
use App\Domain\Reporting\Enums\ColumnTotal;
use App\Domain\Reporting\MatchingLines;
use App\Domain\Reporting\Report;
use App\Domain\Reporting\ReportColumn;
use App\Domain\Reporting\ReportFilter;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Domain\Vendor\Models\Vendor;
use App\Support\CustomFields\CustomFieldEntity;
use App\Support\Modules\Module;
use App\Support\Modules\Modules;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Kolom transaksi, tagihan, dan kinerja hanya muncul bagi peran yang boleh melihat dokumen sumbernya. */
class VendorReport extends Report
{
    public function key(): string
    {
        return 'vendors';
    }

    public function label(): string
    {
        return __('Vendor');
    }

    public function description(): string
    {
        return __('Semua vendor. Jumlah dan nilai PO serta pembayaran mengikuti periode, divisi, dan kategori.');
    }

    protected function authorized(User $user): bool
    {
        return Gate::forUser($user)->allows('viewAny', Vendor::class);
    }

    public function segments(User $user): array
    {
        return [
            ...($this->sees($user, PurchaseOrder::class) ? ['transacting' => __('Bertransaksi pada periode ini')] : []), 'avl' => __('Masuk AVL'),
            ...array_column(array_map(fn (VendorStatus $status): array => [$status->value, $status->label()], VendorStatus::cases()), 1, 0),
        ];
    }

    public function customFieldEntity(): CustomFieldEntity
    {
        return CustomFieldEntity::Vendor;
    }

    public function columns(User $user, ReportFilter $filter): array
    {
        return [
            ReportColumn::text('number', __('Nomor')), ReportColumn::text('name', __('Nama')), ReportColumn::text('city', __('Kota')),
            ReportColumn::text('avl', 'AVL', fn (Vendor $row): string => $row->is_avl ? __('Ya') : __('Tidak')),
            ...($this->sees($user, PurchaseOrder::class) ? [ReportColumn::number('order_count', __('Jumlah PO'), ColumnTotal::Sum), ReportColumn::money('amount', __('Nilai PO'))] : []),
            ...($this->sees($user, Invoice::class) ? [ReportColumn::money('paid_amount', __('Sudah dibayar'))] : []),
            ...($this->seesGrades($user) ? [ReportColumn::text('latest_grade', __('Grade terakhir'))] : []),
            ReportColumn::status(),
        ];
    }

    protected function rows(User $user, ReportFilter $filter): Builder
    {
        $orders = fn (): QueryBuilder => $this->orders($filter)->whereColumn('po.vendor_id', 'vendors.id');
        $query = Vendor::query()->select('vendors.*');

        if ($this->sees($user, PurchaseOrder::class)) {
            $query->selectSub($orders()->selectRaw('COUNT(DISTINCT po.id)'), 'order_count')
                ->selectSub($orders()->selectRaw($filter->splitsAmounts() ? 'COALESCE(SUM(a.amount), 0)' : 'COALESCE(SUM(po.total), 0)'), 'amount');
        }

        if ($this->sees($user, Invoice::class)) {
            $query->selectSub($this->paid($filter)->whereColumn('invoices.vendor_id', 'vendors.id'), 'paid_amount');
        }

        if ($this->seesGrades($user)) {
            $query->selectSub(DB::table('vendor_evaluations')->whereColumn('vendor_id', 'vendors.id')->where('status', EvaluationStatus::Final->value)->orderByDesc('period_end')->limit(1)->select('grade'), 'latest_grade');
        }

        match ($filter->segment) {
            null => $query,
            'transacting' => $query->whereExists($orders()),
            'avl' => $query->where('is_avl', true),
            default => $query->where('status', $filter->segment),
        };

        return $query->orderBy('name')->orderBy('id');
    }

    /** PO yang membebani anggaran, dengan pencocokan yang sama seperti laporan PO. */
    private function orders(ReportFilter $filter): QueryBuilder
    {
        $query = $filter->splitsAmounts()
            ? MatchingLines::orderAllocations($filter)->join('purchase_orders as po', 'po.id', '=', 'oi.purchase_order_id')
            : DB::table('purchase_orders as po');

        return $query->whereIn('po.status', array_column(OrderStatus::committing(), 'value'))
            ->when($filter->fromUtc(), fn (QueryBuilder $q, string $from) => $q->where('po.created_at', '>=', $from))
            ->when($filter->untilUtc(), fn (QueryBuilder $q, string $until) => $q->where('po.created_at', '<', $until));
    }

    /** Pembayaran menurut tanggal bayarnya. */
    private function paid(ReportFilter $filter): QueryBuilder
    {
        $share = InvoiceReport::share($filter);

        return DB::table('invoice_payments')->join('invoices', 'invoices.id', '=', 'invoice_payments.invoice_id')->whereNot('invoices.status', InvoiceStatus::Rejected->value)
            ->when($filter->from, fn (QueryBuilder $q) => $q->where('paid_at', '>=', $filter->from?->toDateString()))
            ->when($filter->to, fn (QueryBuilder $q) => $q->where('paid_at', '<=', $filter->to?->toDateString()))
            ->selectRaw("COALESCE(ROUND(SUM(invoice_payments.amount * {$share['sql']}), 2), 0)", $share['bindings']);
    }

    /** @param class-string $model */
    private function sees(User $user, string $model): bool
    {
        return Gate::forUser($user)->allows('viewAny', $model);
    }

    private function seesGrades(User $user): bool
    {
        return app(Modules::class)->isEnabled(Module::VendorPerformance) && $this->sees($user, VendorEvaluation::class);
    }
}
