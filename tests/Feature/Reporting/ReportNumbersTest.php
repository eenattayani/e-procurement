<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Approval\Enums\ApprovalDecision;
use App\Domain\Evaluation\Actions\LockEvaluation;
use App\Domain\Master\Models\Category;
use App\Domain\Ordering\Actions\AcknowledgePurchaseOrder;
use App\Domain\Ordering\Actions\CancelPurchaseOrder;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Reporting\DashboardMetrics;
use App\Domain\Reporting\Metric;
use App\Domain\Reporting\ReportColumn;
use App\Domain\Reporting\ReportFilter;
use App\Domain\Reporting\ReportRegistry;
use App\Domain\Requisition\Actions\SubmitRequisition;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Support\Exceptions\ModuleDisabledException;
use App\Support\Modules\Module;
use App\Support\Modules\SetModuleState;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Agreement;
use Tests\Billing;
use Tests\Depot;
use Tests\Market;

beforeEach(function () {
    Storage::fake('private');
    $this->travelTo('2027-04-05 03:00:00');
    $this->market = new Market;
    $this->manager = $this->market->office->manager;
});

/** @return array{rows: int, columns: array<string, string|null>} */
function totals(string $report, ?ReportFilter $filter = null, $user = null): array
{
    return app(ReportRegistry::class)->find($report)->totals($user ?? test()->manager, $filter ?? ReportFilter::forYear(2027));
}

/** @return list<string|null> */
function cells(string $report, string $column, ?ReportFilter $filter = null, $user = null): array
{
    $definition = app(ReportRegistry::class)->find($report);
    $user ??= test()->manager;
    $filter ??= ReportFilter::forYear(2027);
    $column = collect($definition->columns($user, $filter))->firstOrFail(fn (ReportColumn $item): bool => $item->key === $column);

    return $definition->query($user, $filter)->get()->map(fn ($row): ?string => $column->display($row))->all();
}

it('menghitung nilai PO, penghematan, dan invoice dari dokumen yang sama', function () {
    $depot = new Depot($this->market);
    $billing = new Billing($depot);
    // Estimasi 10 x 600.000 + 4 x 1.000.000 = 10.000.000, dibeli 10 x 500.000 + 4 x 1.000.000 = 9.000.000.
    $requisition = $this->market->requisition([['Kursi', '10', '600000'], ['Meja', '4', '1000000']]);
    $this->market->quote($requisition);
    $order = $this->market->sentOrder($this->market->directOrder($requisition, [['10', '500000'], ['4', '1000000']]));
    app(AcknowledgePurchaseOrder::class)->execute($depot->vendor, $order, null);
    $depot->posted($order->refresh());
    $billing->verifiedBank();
    $invoice = $billing->approved($billing->submitted($order));
    $billing->pay($invoice, '4000000');

    expect(totals('orders', ReportFilter::forYear(2027, segment: 'committing')))->toBe(['rows' => 1, 'columns' => ['base_amount' => '9000000.00', 'amount' => '9000000.00']])
        ->and(totals('savings')['columns'])->toBe(['estimate_amount' => '10000000.00', 'base_amount' => '9000000.00', 'amount' => '1000000.00'])->and(cells('savings', 'saving_percent'))->toBe(['10%'])
        ->and(totals('invoices')['columns'])->toBe(['amount' => '9000000.00', 'withheld_amount' => '0.00', 'payable_amount' => '9000000.00', 'paid_amount' => '4000000.00', 'outstanding_amount' => '5000000.00'])
        ->and(totals('budgets')['columns']['realized'])->toBe('9000000.00')
        ->and(totals('vendors')['columns'])->toBe(['order_count' => '1', 'amount' => '9000000.00', 'paid_amount' => '4000000.00'])
        ->and(totals('payables', new ReportFilter)['columns']['outstanding_amount'])->toBe('5000000.00')
        ->and(totals('requisitions')['columns']['amount'])->toBe('10000000.00')
        ->and(totals('orders', ReportFilter::forYear(2026))['rows'])->toBe(0);
});

it('membagi PO lintas divisi dan kategori menurut bagiannya', function () {
    $other = new Market(0);
    $chairs = Category::factory()->create(['parent_id' => $this->market->category->id]);
    $first = $this->market->office->approvedLines($this->market->budget, [$this->market->office->line($this->market->budget, '30000000', ['category_id' => $chairs->id])]);
    $second = $other->office->approvedLines($other->budget, [$other->office->line($other->budget, '20000000', ['category_id' => $other->category->id])]);
    $award = $this->market->propose((function () use ($first, $second) {
        $package = $this->market->opened([['24000000', '9000000'], ['20000000', '8000000'], ['26000000', '9500000']], ['pr_item_ids' => [...$first->items()->pluck('id'), ...$second->items()->pluck('id')]]);
        $this->market->score($package, [['80', '80'], ['80', '80'], ['80', '80']]);

        return app(LockEvaluation::class)->execute($this->market->office->officer, $package);
    })());
    $this->market->approve($award);
    $order = $this->market->approvedOrder($this->market->order($award->awards()->sole()));
    $year = fn (?int $division = null, ?int $category = null): ReportFilter => new ReportFilter(ReportFilter::forYear(2027)->from, ReportFilter::forYear(2027)->to, $division, $category);

    expect($order->total)->toBe('28000000.00')
        ->and(totals('orders', $year($first->division_id))['columns']['amount'])->toBe('20000000.00')
        ->and(totals('orders', $year($second->division_id))['columns']['amount'])->toBe('8000000.00')
        // Kategori induk ikut menghitung turunannya.
        ->and(totals('orders', $year(null, $this->market->category->id))['columns']['amount'])->toBe('20000000.00')
        ->and(totals('sourcing', $year($second->division_id))['columns']['amount'])->toBe('8000000.00')
        ->and(totals('savings', $year($first->division_id))['columns']['amount'])->toBe('10000000.00')
        ->and(totals('vendors', $year($second->division_id))['columns']['amount'])->toBe('8000000.00')
        ->and(totals('orders', $year($first->division_id, $other->category->id))['rows'])->toBe(0);
});

it('membuat angka dashboard sama dengan laporan pada saringan yang sama', function () {
    $depot = new Depot($this->market);
    $billing = new Billing($depot);
    $depot->posted($order = $depot->order());
    $billing->approved($billing->submitted($order));
    $this->market->published();
    (new Agreement($this->market))->active(['ends_at' => now()->addDays(20)->toDateString()]);
    $metrics = app(DashboardMetrics::class);
    $columns = ['procurement_value' => 'amount', 'budget_realized' => 'realized', 'budget_remaining' => 'remaining_amount', 'savings' => 'amount', 'cycle_time' => 'completed_days'];

    foreach ([null, $this->market->office->division->id] as $division) {
        $cards = $metrics->cards($this->manager, 2027, $division);
        expect(array_column($cards, 'key'))->toBe(['procurement_value', 'budget_realized', 'budget_remaining', 'savings', 'cycle_time', 'active_tenders', 'expiring_contracts', 'active_vendors']);

        foreach ($cards as $card) {
            // Saringannya lewat URL yang sama seperti saat angkanya diklik.
            $report = totals($card->report, ReportFilter::fromArray($card->filter->toArray()));
            expect($card->value)->toBe(isset($columns[$card->key]) ? $report['columns'][$columns[$card->key]] : (string) $report['rows'], $card->key);
        }

        foreach ($metrics->documentStatuses($this->manager, 2027, $division) as $group) {
            expect((int) $group['total']->value)->toBe(array_sum(array_map(fn (Metric $status): int => (int) $status->value, $group['statuses'])));

            foreach ([$group['total'], ...$group['statuses']] as $metric) {
                expect((int) $metric->value)->toBe(totals($metric->report, ReportFilter::fromArray($metric->filter->toArray()))['rows'], $metric->key);
            }
        }

        foreach ([false, true] as $yearly) {
            foreach ($metrics->series($this->manager, 2027, $division, $yearly) as $series) {
                foreach ($series['rows'] as $row) {
                    expect($row['value'])->toBe(totals($series['key'], $row['filter'])['columns']['amount'], $row['label']);
                }

                expect(array_sum(array_map(intval(...), array_column($series['rows'], 'value'))))->toBeGreaterThan(0);
            }
        }
    }

    $cards = collect($metrics->cards($this->manager, 2027))->keyBy('key');
    expect($cards['procurement_value']->value)->toBe('9000000.00')->and($cards['budget_realized']->value)->toBe('9000000.00')->and($cards['expiring_contracts']->value)->toBe('1')->and($cards['active_tenders']->value)->toBe('0');
});

it('memakai zona waktu perusahaan untuk batas periode', function () {
    // 31 Maret 17.30 UTC sudah 1 April di Jakarta.
    $this->travelTo('2027-03-31 17:30:00');
    $this->market->office->requisition($this->market->budget);
    $april = ReportFilter::forYear(2027)->forMonth(2027, 4);

    expect(totals('requisitions', $april)['rows'])->toBe(1)->and(totals('requisitions', $april->forMonth(2027, 3))['rows'])->toBe(0)
        ->and(cells('requisitions', 'created_at'))->toBe(['01/04/2027']);
});

it('menghitung umur proses sejak pengajuan pertama sampai PO pertama', function () {
    $office = $this->market->office;
    $requisition = app(SubmitRequisition::class)->execute($office->requester, $office->requisition($this->market->budget, '4000000', ['items' => [$office->line($this->market->budget, '4000000', ['category_id' => $this->market->category->id])]]));
    $this->travel(2)->days();
    decide($office->head, $requisition, ApprovalDecision::Revise);
    $requisition = app(SubmitRequisition::class)->execute($office->requester, $requisition->refresh());
    decide($office->head, $requisition);
    expect(cells('cycle-time', 'running_days'))->toBe(['2'])->and(totals('cycle-time', ReportFilter::forYear(2027, segment: 'completed'))['rows'])->toBe(0);

    $this->market->quote($requisition->refresh());
    $this->travel(3)->days();
    $order = $this->market->approvedOrder($this->market->directOrder($requisition));
    $this->travel(10)->days();
    expect(cells('cycle-time', 'completed_days'))->toBe(['5'])->and(totals('cycle-time')['columns']['completed_days'])->toBe('5.0')->and(cells('cycle-time', 'running_days'))->toBe([null]);

    // PO yang dibatalkan tidak menyelesaikan PR.
    app(CancelPurchaseOrder::class)->execute($office->officer, $order, 'Salah vendor');
    expect(cells('cycle-time', 'completed_days'))->toBe([null])->and(cells('cycle-time', 'running_days'))->toBe(['15']);
});

it('tidak membedakan paket yang sudah ditawar sebelum pembukaan', function () {
    $quiet = $this->market->published();
    $busy = $this->market->published();
    foreach ([0, 1, 2] as $vendor) {
        $this->market->bid($busy, $vendor, ['5000000', '2000000']);
    }

    $report = app(ReportRegistry::class)->find('sourcing');
    $filter = ReportFilter::forYear(2027);
    $rows = $report->query($this->manager, $filter)->get()->keyBy('id');
    $shown = fn ($row): array => collect($report->exportColumns($this->manager, $filter))->reject(fn (ReportColumn $column): bool => $column->key === 'number')->map(fn (ReportColumn $column): ?string => $column->display($row))->all();
    expect($shown($rows[$busy->id]))->toBe($shown($rows[$quiet->id]))->and(json_encode($rows[$busy->id]->getAttributes()))->not->toContain('5000000');
});

it('membatasi laporan menurut izin dan divisi', function () {
    $registry = app(ReportRegistry::class);
    $keys = fn ($user): array => array_map(fn ($report): string => $report->key(), $registry->visibleTo($user));
    $this->market->requisition();
    $other = new Workplace;
    $other->requisition(null);

    expect($keys($other->requester))->toBe(['requisitions', 'budgets', 'cycle-time'])
        ->and(totals('requisitions', user: $other->requester)['rows'])->toBe(1)
        // Memilih divisi lain lewat URL tidak membuka datanya.
        ->and(totals('requisitions', ReportFilter::forYear(2027, $this->market->office->division->id), $other->requester)['rows'])->toBe(0)
        ->and(totals('requisitions')['rows'])->toBe(2)
        ->and($keys(superAdmin()))->toBe(['vendors'])->and($keys(internalUser(RoleName::Warehouse)))->toBe(['orders', 'savings'])
        ->and(fn () => totals('orders', user: $other->requester))->toThrow(AuthorizationException::class)
        ->and(totals('vendors', user: superAdmin())['columns'])->toBe([]);

    app(SetModuleState::class)->execute(superAdmin(), Module::Contract, false);
    expect($keys($this->manager))->not->toContain('contracts')->and(fn () => totals('contracts'))->toThrow(ModuleDisabledException::class)
        ->and(collect(app(DashboardMetrics::class)->cards($this->manager, 2027))->pluck('key'))->not->toContain('expiring_contracts');
    app(SetModuleState::class)->execute(superAdmin(), Module::Tendering, false);
    expect($registry->find('sourcing')->segments($this->manager))->not->toHaveKeys(['tender', 'tender.draft'])->and(collect(app(DashboardMetrics::class)->cards($this->manager, 2027))->pluck('key'))->not->toContain('active_tenders');
});

it('menampilkan pekerjaan menurut wewenang peran', function () {
    $requisition = $this->market->requisition([['Kursi', '10', '500000']]);
    $order = (new Depot($this->market))->order();
    $labels = fn ($user): array => array_column(app(DashboardMetrics::class)->tasks($user), 'key');

    expect($labels($this->market->office->officer))->toBe(['requisitions.approved'])->and($labels(internalUser(RoleName::Warehouse)))->toBe(['orders.awaiting_delivery'])
        ->and($labels($this->market->office->management))->toBe([]);
    $this->travelTo($order->delivery_at->addDays(2));
    expect($labels($this->market->office->officer))->toBe(['requisitions.approved', 'orders.late'])->and($requisition->number)->not->toBeNull();
});

it('mengabaikan saringan yang tidak sah dan menolak kelompok yang tidak dikenal', function () {
    $this->market->office->requisition($this->market->budget);
    $filter = ReportFilter::fromArray(['from' => '2027-02-31', 'to' => ['x'], 'division' => "1' OR 1=1", 'category' => '-5', 'segment' => 'tidak-ada']);

    expect($filter->toArray())->toBe(['segment' => 'tidak-ada'])->and(totals('requisitions', $filter)['rows'])->toBe(0);
});

it('menjumlah PO sebesar kepala dokumennya', function () {
    $this->market->sentOrder();
    $sum = DB::table('purchase_order_item_allocations')->sum('amount');
    expect(PurchaseOrder::query()->sum('total'))->toBe($sum)->and(PurchaseRequisition::query()->sum('estimated_total'))->toBe(DB::table('purchase_requisition_items')->sum('estimated_total'));
});
