<?php

namespace App\Domain\Reporting;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\User;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Reporting\Enums\ColumnType;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Enums\SourcingType;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Support\Modules\Module;
use App\Support\Modules\Modules;
use App\Support\Money\Money;
use App\Support\Settings\Settings;

/**
 * Angka dashboard (M01). Semuanya dihitung lewat Report yang sama dengan layar laporan.
 * Yang menggambarkan keadaan sekarang, seperti tender aktif, tidak mengikuti tahun.
 */
class DashboardMetrics
{
    /** @var array<string, array{rows: int, columns: array<string, string|null>}> */
    private array $cache = [];

    public function __construct(private readonly ReportRegistry $reports) {}

    /** @return list<Metric> */
    public function cards(User $user, int $year, ?int $divisionId = null): array
    {
        $filter = ReportFilter::forYear($year, $divisionId);
        $now = new ReportFilter(divisionId: $divisionId);
        $cards = [];

        if ($this->visible($user, 'orders')) {
            $committing = $filter->withSegment('committing');
            $orders = $this->totals($user, 'orders', $committing);
            $cards[] = new Metric('procurement_value', __('Nilai pengadaan'), $orders['columns']['amount'] ?? '0', ColumnType::Money, __(':count PO disetujui, termasuk pajak', ['count' => $orders['rows']]), 'orders', $committing);
        } elseif ($this->visible($user, 'requisitions')) {
            $consuming = $filter->withSegment('consuming');
            $requisitions = $this->totals($user, 'requisitions', $consuming);
            $cards[] = new Metric('requisition_value', __('Nilai PR disetujui'), $requisitions['columns']['amount'] ?? '0', ColumnType::Money, __(':count PR, termasuk pajak', ['count' => $requisitions['rows']]), 'requisitions', $consuming);
        }

        if ($this->visible($user, 'budgets')) {
            $budget = $this->totals($user, 'budgets', $filter)['columns'];
            $cards[] = new Metric('budget_realized', __('Realisasi anggaran'), $budget['realized'] ?? '0', ColumnType::Money,
                __(':percent% dari alokasi :allocated', ['percent' => self::percent($budget['realized'] ?? '0', $budget['allocated'] ?? '0'), 'allocated' => Money::of($budget['allocated'] ?? '0')->format()]), 'budgets', $filter);
            $cards[] = new Metric('budget_remaining', __('Sisa anggaran'), $budget['remaining_amount'] ?? '0', ColumnType::Money, __('Setelah cadangan PR dan komitmen PO'), 'budgets', $filter);
        }

        if ($this->visible($user, 'savings')) {
            $savings = $this->totals($user, 'savings', $filter)['columns'];
            $cards[] = new Metric('savings', __('Penghematan'), $savings['amount'] ?? '0', ColumnType::Money, __(':percent% dari estimasi PR', ['percent' => self::percent($savings['amount'] ?? '0', $savings['estimate_amount'] ?? '0')]), 'savings', $filter);
        }

        if ($this->visible($user, 'cycle-time')) {
            $completed = $filter->withSegment('completed');
            $cycle = $this->totals($user, 'cycle-time', $completed);
            $cards[] = new Metric('cycle_time', __('Rata-rata PR sampai PO'), $cycle['columns']['completed_days'] ?? null, ColumnType::Number, __(':count PR sudah menjadi PO', ['count' => $cycle['rows']]), 'cycle-time', $completed, __('hari'));
        }

        if ($this->visible($user, 'sourcing') && app(Modules::class)->isEnabled(Module::Tendering)) {
            $running = $now->withSegment('tender_running');
            $cards[] = new Metric('active_tenders', __('Tender aktif'), (string) $this->totals($user, 'sourcing', $running)['rows'], ColumnType::Number, __('Saat ini'), 'sourcing', $running);
        }

        if ($this->visible($user, 'contracts')) {
            $expiring = $now->withSegment('expiring');
            $cards[] = new Metric('expiring_contracts', __('Kontrak akan berakhir'), (string) $this->totals($user, 'contracts', $expiring)['rows'], ColumnType::Number, __('Dalam :days hari', ['days' => Reports\ContractReport::expiringDays()]), 'contracts', $expiring);
        }

        if ($this->visible($user, 'vendors')) {
            $active = new ReportFilter(segment: VendorStatus::Active->value);
            $cards[] = new Metric('active_vendors', __('Vendor aktif'), (string) $this->totals($user, 'vendors', $active)['rows'], ColumnType::Number, __('Dari :count vendor', ['count' => $this->totals($user, 'vendors', new ReportFilter)['rows']]), 'vendors', $active);
        }

        return $cards;
    }

    /** @return list<Metric> Pekerjaan yang menunggu menurut wewenang pengguna. Yang kosong tidak ditampilkan */
    public function tasks(User $user): array
    {
        $tasks = [
            [Permission::RequisitionsCreate, 'requisitions', RequisitionStatus::Revision->value, __('PR perlu direvisi')],
            [Permission::RequisitionsProcess, 'requisitions', RequisitionStatus::Approved->value, __('PR siap diadakan')],
            [Permission::SourcingManage, 'sourcing', 'awaiting_opening', __('Penawaran siap dibuka')],
            [Permission::OrdersManage, 'orders', OrderStatus::Approved->value, __('PO belum dikirim ke vendor')],
            [Permission::OrdersManage, 'orders', 'late', __('PO lewat jadwal kirim')],
            [Permission::ReceiptsManage, 'orders', 'awaiting_delivery', __('PO menunggu barang atau jasa')],
            [Permission::InvoicesVerify, 'invoices', 'in_process', __('Invoice perlu diproses')],
            [Permission::InvoicesPay, 'invoices', 'overdue', __('Invoice lewat jatuh tempo')],
            [Permission::ContractsManage, 'contracts', 'expiring', __('Kontrak akan berakhir')],
            [Permission::VendorsVerify, 'vendors', VendorStatus::Verification->value, __('Vendor perlu diverifikasi')],
        ];
        $result = [];

        foreach ($tasks as [$permission, $report, $segment, $label]) {
            if (! $user->checkPermissionTo($permission->value, 'web') || ! $this->visible($user, $report)) {
                continue;
            }

            $filter = new ReportFilter(segment: $segment);
            $count = $this->totals($user, $report, $filter)['rows'];

            if ($count > 0) {
                $result[] = new Metric("{$report}.{$segment}", $label, (string) $count, ColumnType::Number, null, $report, $filter);
            }
        }

        return $result;
    }

    /** @return list<array{label: string, total: Metric, statuses: list<Metric>}> */
    public function documentStatuses(User $user, int $year, ?int $divisionId = null): array
    {
        $filter = ReportFilter::forYear($year, $divisionId);
        $groups = [];

        if ($this->visible($user, 'requisitions')) {
            $groups[] = $this->statuses($user, 'requisitions', __('PR'), $filter, RequisitionStatus::options());
        }

        if ($this->visible($user, 'sourcing')) {
            foreach (app(Modules::class)->isEnabled(Module::Tendering) ? SourcingType::cases() : [SourcingType::Rfq] as $type) {
                $groups[] = $this->statuses($user, 'sourcing', $type->label(), $filter->withSegment($type->value), SourcingStatus::options($type), "{$type->value}.");
            }
        }

        if ($this->visible($user, 'orders')) {
            $groups[] = $this->statuses($user, 'orders', __('PO'), $filter, OrderStatus::options());
        }

        if ($this->visible($user, 'vendors')) {
            $groups[] = $this->statuses($user, 'vendors', __('Vendor (saat ini)'), new ReportFilter, array_column(array_map(fn (VendorStatus $status): array => [$status->value, $status->label()], VendorStatus::cases()), 1, 0));
        }

        return $groups;
    }

    /**
     * Nilai per bulan dalam satu tahun, atau per tahun untuk lima tahun terakhir.
     *
     * @return list<array{key: string, label: string, rows: list<array{label: string, value: string, filter: ReportFilter}>}>
     */
    public function series(User $user, int $year, ?int $divisionId = null, bool $yearly = false): array
    {
        $periods = [];

        foreach ($yearly ? range($year - 4, $year) : range(1, 12) as $index) {
            $periods[] = $yearly
                ? ['label' => (string) $index, 'filter' => ReportFilter::forYear($index, $divisionId)]
                : ['label' => now()->setDate($year, $index, 1)->locale('id')->translatedFormat('M'), 'filter' => ReportFilter::forYear($year, $divisionId)->forMonth($year, $index)];
        }

        $series = [];

        foreach ([['requisitions', 'consuming', __('Estimasi PR')], ['orders', 'committing', __('Nilai PO')]] as [$report, $segment, $label]) {
            if (! $this->visible($user, $report)) {
                continue;
            }

            $whole = new ReportFilter($periods[0]['filter']->from, $periods[count($periods) - 1]['filter']->to, $divisionId, null, $segment);
            $query = $this->report($report)->summary($user, $whole);

            foreach ($periods as $index => $period) {
                $query->selectRaw("COALESCE(SUM(CASE WHEN created_at >= ? AND created_at < ? THEN amount END), 0) as p{$index}", [$period['filter']->fromUtc(), $period['filter']->untilUtc()]);
            }

            $row = (array) $query->first();
            $series[] = ['key' => $report, 'label' => $label, 'rows' => array_map(
                fn (array $period, int $index): array => ['label' => $period['label'], 'value' => Money::of((string) $row["p{$index}"])->amount, 'filter' => $period['filter']->withSegment($segment)],
                $periods, array_keys($periods),
            )];
        }

        return $series;
    }

    public static function currentYear(): int
    {
        return now(app(Settings::class)->timezone())->year;
    }

    /**
     * @param  array<string, string>  $labels
     * @return array{label: string, total: Metric, statuses: list<Metric>}
     */
    private function statuses(User $user, string $report, string $label, ReportFilter $filter, array $labels, string $prefix = ''): array
    {
        $counts = $this->report($report)->summary($user, $filter)->groupBy('status')->selectRaw('status, COUNT(*) as total')->pluck('total', 'status');
        $statuses = [];

        foreach ($labels as $status => $text) {
            if ((int) ($counts[$status] ?? 0) > 0) {
                $statuses[] = new Metric("{$report}.{$prefix}{$status}", $text, (string) $counts[$status], ColumnType::Number, null, $report, $filter->withSegment($prefix.$status));
            }
        }

        return ['label' => $label, 'total' => new Metric("{$report}.{$prefix}total", $label, (string) $counts->sum(), ColumnType::Number, null, $report, $filter), 'statuses' => $statuses];
    }

    private function visible(User $user, string $key): bool
    {
        return $this->reports->find($key)?->canView($user) ?? false;
    }

    private function report(string $key): Report
    {
        return $this->reports->find($key) ?? throw new \LogicException("Laporan tidak dikenal: {$key}");
    }

    /** @return array{rows: int, columns: array<string, string|null>} */
    private function totals(User $user, string $key, ReportFilter $filter): array
    {
        return $this->cache["{$user->id}|{$key}|".json_encode($filter->toArray())] ??= $this->report($key)->totals($user, $filter);
    }

    private static function percent(string $part, string $whole): string
    {
        $whole = Money::of($whole);
        $part = Money::of($part);

        if ($whole->compare(Money::zero()) <= 0) {
            return '0';
        }

        $absolute = Money::of('100')->portion(ltrim($part->amount, '-'), $whole->amount)->amount;

        return ($part->isNegative() ? '-' : '').str_replace('.', ',', rtrim(rtrim($absolute, '0'), '.'));
    }
}
