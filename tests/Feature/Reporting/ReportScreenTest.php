<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Reporting\ReportRegistry;
use App\Filament\Admin\Pages\Dashboard;
use App\Filament\Admin\Pages\Reports;
use App\Filament\Admin\Pages\ViewReport;
use App\Filament\Admin\Widgets\DocumentStatusWidget;
use App\Filament\Admin\Widgets\MetricsWidget;
use App\Filament\Admin\Widgets\ProcurementChart;
use App\Filament\Admin\Widgets\ProcurementFigures;
use App\Filament\Admin\Widgets\TasksWidget;
use App\Support\Modules\Module;
use App\Support\Modules\SetModuleState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Depot;
use Tests\Market;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Storage::fake('private');
    $this->travelTo('2027-04-05 03:00:00');
    $this->market = new Market;
    $this->manager = $this->market->office->manager;
});

it('membuka semua laporan dengan saringan bawaan tahun berjalan', function () {
    $order = (new Depot($this->market))->order();
    actingInAdmin($this->manager);
    $this->get(Reports::getUrl())->assertOk()->assertSee('Umur proses PR sampai PO')->assertSee('Penghematan');

    foreach (app(ReportRegistry::class)->visibleTo($this->manager) as $report) {
        $this->get(ViewReport::getUrl(['report' => $report->key()]))->assertOk()->assertSee($report->label());
    }

    livewire(ViewReport::class, ['report' => 'orders'])->assertCanSeeTableRecords([$order])->assertSee('Rp9.000.000')->assertSee('Dikonfirmasi vendor')
        ->sortTable('amount')->assertCanSeeTableRecords([$order])
        ->set('filters.from', '2026-01-01')->set('filters.to', '2026-12-31')->assertCanNotSeeTableRecords([$order])->assertSee('Tidak ada data');
});

it('membaca saringan dari tautan', function () {
    $order = (new Depot($this->market))->order();
    actingInAdmin($this->manager);

    livewire(ViewReport::class, ['report' => 'orders', 'filters' => ['segment' => 'cancelled']])->assertCanNotSeeTableRecords([$order]);
    livewire(ViewReport::class, ['report' => 'orders', 'filters' => ['segment' => 'acknowledged', 'division' => (string) $this->market->office->division->id]])->assertCanSeeTableRecords([$order])->assertSet('filters.segment', 'acknowledged');
});

it('menolak laporan tanpa izin, yang tidak dikenal, dan milik modul mati', function () {
    actingInAdmin($this->market->office->requester);
    $this->get(ViewReport::getUrl(['report' => 'orders']))->assertForbidden();
    $this->get(ViewReport::getUrl(['report' => 'tidak-ada']))->assertNotFound();
    $this->get(ViewReport::getUrl(['report' => 'payables']))->assertNotFound();
    $this->get(ViewReport::getUrl(['report' => 'requisitions']))->assertOk();

    app(SetModuleState::class)->execute(superAdmin(), Module::Contract, false);
    $this->flushSession();
    actingInAdmin($this->manager);
    $this->get(ViewReport::getUrl(['report' => 'contracts']))->assertForbidden();
});

it('menampilkan dashboard menurut peran', function () {
    $this->market->requisition([['Kursi', '10', '500000']]);
    (new Depot($this->market))->order();
    $filters = ['pageFilters' => ['year' => '2027', 'division' => null]];

    actingInAdmin($this->manager);
    $this->get(Dashboard::getUrl())->assertOk();
    livewire(MetricsWidget::class, $filters)->assertSee('Nilai pengadaan')->assertSee('Rp9.000.000')->assertSee('Penghematan')->assertSeeHtml('reports/orders?filter');
    livewire(MetricsWidget::class, ['pageFilters' => ['year' => '2025', 'division' => 'x']])->assertSee('Rp0');
    livewire(TasksWidget::class, $filters)->assertSee('PR siap diadakan');
    livewire(DocumentStatusWidget::class, $filters)->assertSee('Dikonfirmasi vendor')->assertSeeHtml('segment%5D=acknowledged');
    livewire(ProcurementFigures::class, $filters)->assertSee('Per bulan, 2027')->assertSee('Rp9.000.000');
    $data = (fn () => $this->getData())->call(livewire(ProcurementChart::class, $filters)->instance());
    expect($data['labels'])->toHaveCount(12)->and($data['datasets'][1]['data'][3])->toBe('9.00')->and($data['datasets'][0]['data'][3])->toBe('14.00');

    actingInAdmin($this->market->office->requester);
    livewire(MetricsWidget::class, $filters)->assertSee('Nilai PR disetujui')->assertDontSee('Penghematan')->assertDontSee('Nilai pengadaan');
    actingInAdmin($this->market->office->head);
    $this->market->office->submitted($this->market->budget);
    livewire(TasksWidget::class, $filters)->assertSee('Menunggu persetujuan saya');
});

it('membuka dashboard untuk setiap peran', function (RoleName $role) {
    actingInAdmin(internalUser($role));
    $this->get(Dashboard::getUrl())->assertOk();

    foreach ([MetricsWidget::class, TasksWidget::class, ProcurementChart::class, ProcurementFigures::class, DocumentStatusWidget::class] as $widget) {
        livewire($widget)->assertOk();
    }
})->with(RoleName::cases());

it('tidak menjalankan query per baris', function () {
    $depot = new Depot($this->market);
    $depot->order();
    $this->market->published();
    actingInAdmin($this->manager);
    $count = function (string $report): int {
        DB::enableQueryLog();
        DB::flushQueryLog();
        livewire(ViewReport::class, ['report' => $report]);

        return count(DB::getQueryLog());
    };
    $reports = ['requisitions', 'orders', 'savings', 'cycle-time', 'sourcing', 'budgets', 'vendors', 'invoices'];
    $count('orders');
    $before = array_map($count, $reports);
    $depot->order();
    $depot->order();
    $this->market->published();
    expect(array_map($count, $reports))->toEqual($before);
});
