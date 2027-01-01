<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Contract\Actions\SubmitContract;
use App\Domain\Contract\Models\Contract;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Reporting\Actions\RequestReportExport;
use App\Domain\Reporting\DashboardMetrics;
use App\Domain\Reporting\Enums\ExportFormat;
use App\Domain\Reporting\ReportRegistry;
use App\Support\Files\PrivateFile;
use App\Support\Modules\Module;
use App\Support\Modules\SetModuleState;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Agreement;
use Tests\Integration;
use Tests\Journey;
use Tests\Market;

/** AUDIT, uji khusus lintas modul. */
beforeEach(fn () => Storage::fake('private'));

it('tidak membuka satu pun data, berkas, atau API transaksi vendor lain', function () {
    $market = new Market(3);
    $journey = new Journey($market);
    $agreement = new Agreement($market);
    $winner = $journey->billing->vendor;
    $contract = $agreement->active(['vendor_id' => $winner->vendor_id]);
    $rival = $market->vendor();
    $order = $journey->invoice->purchaseOrder;
    $records = [$order, $order->sentVersion(), $order->receipts()->first(), $journey->invoice, $contract, $order->award->package->participants()->where('vendor_id', $winner->vendor_id)->first()];

    foreach ($records as $record) {
        expect(Gate::forUser($winner)->allows('view', $record))->toBeTrue($record::class)
            ->and(Gate::forUser($rival)->allows('view', $record))->toBeFalse($record::class);
    }

    // Setiap berkas di sistem, termasuk penawaran, BAST, invoice, kontrak, bukti bayar, dan dokumen vendor.
    $files = PrivateFile::query()->get();
    expect($files->pluck('collection')->unique()->count())->toBeGreaterThan(5);
    foreach ($files as $file) {
        // Dokumen tender terbuka memang dibaca semua vendor sebidang usaha.
        if (in_array($file->collection, ['sourcing', 'addendum', 'aanwijzing'], true)) {
            continue;
        }
        $this->app['auth']->forgetGuards();
        $this->actingAs($rival, 'vendor')->get($file->url())->assertNotFound();
    }

    $this->app['auth']->forgetGuards();
    $this->actingAs($rival, 'vendor')->get(route('orders.pdf', ['order' => $order->id]))->assertNotFound();
    foreach (["orders/{$order->id}", "invoices/{$journey->invoice->id}", "invoices/{$journey->invoice->id}/edit", "invoices/create?order={$order->id}", "contracts/{$contract->id}"] as $path) {
        $this->get("/vendor/{$path}")->assertNotFound();
    }
    foreach (['vendors', 'purchase-orders', 'invoices', 'contracts', 'receipts'] as $path) {
        $this->getJson("/api/v1/{$path}")->assertUnauthorized();
    }
});

it('menyamakan setiap angka dashboard dengan laporan, ekspor, dan database', function () {
    $market = new Market(3);
    $journey = new Journey($market);
    $market->requisition();
    $market->published();
    $user = $market->office->manager;
    $registry = app(ReportRegistry::class);
    $columns = ['procurement_value' => 'amount', 'budget_realized' => 'realized', 'budget_remaining' => 'remaining_amount', 'savings' => 'amount', 'cycle_time' => 'completed_days'];
    $seen = [];

    foreach (app(DashboardMetrics::class)->cards($user, DashboardMetrics::currentYear()) as $card) {
        $totals = $registry->find($card->report)->totals($user, $card->filter);
        $column = $columns[$card->key] ?? null;
        expect($card->value)->toEqual($column === null ? (string) $totals['rows'] : $totals['columns'][$column], $card->key);

        $export = app(RequestReportExport::class)->execute($user, $card->report, ExportFormat::Excel, $card->filter->toArray());
        expect($export->row_count)->toBe($totals['rows'], $card->key);
        if ($column !== null && $card->key !== 'cycle_time') {
            $label = collect($registry->find($card->report)->columns($user, $card->filter))->firstWhere('key', $column)->label;
            $reader = new Reader;
            $reader->open(Storage::disk('private')->path($export->file->path));
            $rows = [];
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $rows[] = $row->toArray();
                }
                break;
            }
            $reader->close();
            $index = array_search($label, $rows[0], true);
            expect(bcadd((string) array_sum(array_column(array_slice($rows, 1), $index)), '0', 2))->toBe(bcadd((string) $card->value, '0', 2), $card->key);
        }
        $seen[$card->key] = $card->value;
    }

    expect($seen['procurement_value'])->toEqual(DB::table('purchase_orders')->whereIn('status', array_column(OrderStatus::committing(), 'value'))->sum('total'))
        ->and($seen['budget_realized'])->toEqual(DB::table('budgets')->sum('realized'))->and($journey->invoice->total)->toEqual($seen['budget_realized']);
});

it('menjalankan alur penuh dengan semua modul opsional dimatikan sekaligus', function () {
    $market = new Market(3);
    foreach (Module::cases() as $module) {
        app(SetModuleState::class)->execute(superAdmin(), $module, false);
    }
    expect((new Journey($market))->invoice->purchaseOrder->status)->toBe(OrderStatus::Closed);
    $this->artisan('budget:reconcile')->assertSuccessful();
    foreach (['contracts:remind', 'contracts:expire', 'tenders:complete-due'] as $command) {
        expect(collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, $command))?->filtersPass(app()))->toBeFalse($command);
    }
});

it('menahan dan melanjutkan persetujuan kontrak saat modulnya dimatikan lalu dinyalakan', function () {
    $agreement = new Agreement($market = new Market(1));
    $contract = app(SubmitContract::class)->execute($agreement->legal, $agreement->draft());
    app(SetModuleState::class)->execute(superAdmin(), Module::Contract, false);
    expect(fn () => decide($agreement->reviewer, $contract))->toThrow(Exception::class)->and(Contract::query()->sole()->status->value)->toBe('pending_approval');
    app(SetModuleState::class)->execute(superAdmin(), Module::Contract, true);
    decide($agreement->reviewer, $contract);
    decide($market->office->management, $contract);
    expect($contract->refresh()->status->value)->toBe('active');
});

it('tidak menampilkan harga penawaran di layar, API, ekspor, notifikasi, email, atau log sebelum pembukaan', function () {
    $log = storage_path('logs/audit-seal.log');
    @unlink($log);
    config(['logging.default' => 'single', 'logging.channels.single.path' => $log, 'logging.channels.single.level' => 'debug']);
    $market = new Market;
    $api = new Integration($market->office->finance);
    $package = $market->published(['vendor_ids' => array_map(fn ($account) => $account->vendor_id, $market->vendors)]);
    $market->bid($package, 0, ['5123456', '2123456'], ['note' => 'Rahasia dagang']);
    $outputs = [];

    foreach ([superAdmin(), $market->office->officer, $market->office->manager, internalUser(RoleName::Auditor)] as $user) {
        $this->app['auth']->forgetGuards();
        actingInAdmin($user);
        foreach (['/admin', "/admin/sourcing/{$package->id}", '/admin/sourcing', '/admin/audit-trail', '/admin/reports/sourcing', '/admin/login-logs'] as $path) {
            $outputs[] = (string) $this->get($path)->getContent();
        }
    }
    $outputs[] = (string) $api->get('purchase-orders')->getContent();
    $export = app(RequestReportExport::class)->execute($market->office->manager, 'sourcing', ExportFormat::Excel, []);
    $zip = new ZipArchive;
    $zip->open(Storage::disk('private')->path($export->file->path));
    for ($index = 0; $index < $zip->numFiles; $index++) {
        $outputs[] = (string) $zip->getFromIndex($index);
    }
    $outputs[] = json_encode(DB::table('notifications')->get());
    foreach (app('mailer')->getSymfonyTransport()->messages() as $message) {
        $outputs[] = $message->toString();
    }
    $outputs[] = is_file($log) ? (string) file_get_contents($log) : '';
    @unlink($log);

    foreach ($outputs as $output) {
        expect(preg_match('/5[.,]?123[.,]?456|2[.,]?123[.,]?456|Rahasia dagang/', $output))->toBe(0);
    }
});
