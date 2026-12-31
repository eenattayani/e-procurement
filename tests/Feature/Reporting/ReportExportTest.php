<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Administration\Models\User;
use App\Domain\Master\Models\Unit;
use App\Domain\Reporting\Actions\PruneReportExports;
use App\Domain\Reporting\Actions\RequestReportExport;
use App\Domain\Reporting\Enums\ExportFormat;
use App\Domain\Reporting\Enums\ExportStatus;
use App\Domain\Reporting\Jobs\GenerateReportExport;
use App\Domain\Reporting\Models\ReportExport;
use App\Domain\Reporting\Report;
use App\Domain\Reporting\ReportColumn;
use App\Domain\Reporting\ReportFilter;
use App\Domain\Reporting\ReportRegistry;
use App\Filament\Admin\Pages\PayablesAgingReport;
use App\Filament\Admin\Pages\PlanRealizationReport;
use App\Filament\Admin\Pages\ReportExports;
use App\Filament\Admin\Pages\ViewReport;
use App\Support\Audit\AuditEntry;
use App\Support\CustomFields\CustomFieldDefinition;
use App\Support\CustomFields\CustomFieldEntity;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Exceptions\ModuleDisabledException;
use App\Support\Files\PrivateFile;
use App\Support\Modules\Module;
use App\Support\Modules\SetModuleState;
use App\Support\Settings\UpdateSettings;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Depot;
use Tests\Market;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Storage::fake('private');
    $this->travelTo('2027-04-05 03:00:00');
    $this->market = new Market;
    $this->manager = $this->market->office->manager;
});

/** @param array<string, mixed>|null $filters */
function export(string $report, $user = null, ExportFormat $format = ExportFormat::Excel, ?array $filters = null): ReportExport
{
    return app(RequestReportExport::class)->execute($user ?? test()->manager, $report, $format, $filters ?? ReportFilter::forYear(2027)->toArray());
}

/** @return array<string, list<list<mixed>>> Isi mentah per lembar */
function sheets(PrivateFile $file): array
{
    $reader = new Reader;
    $reader->open(Storage::disk('private')->path($file->path));
    $sheets = [];

    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $sheets[$sheet->getName()][] = array_map(fn ($cell) => $cell->getValue(), $row->getCells());
        }
    }

    $reader->close();

    return array_combine(['data', 'notes'], array_values($sheets));
}

it('mengekspor Excel dengan angka asli yang sama dengan layar', function () {
    $order = (new Depot($this->market))->order();
    $export = export('orders', filters: [...ReportFilter::forYear(2027)->toArray(), 'segment' => 'committing']);
    expect($export->status)->toBe(ExportStatus::Completed)->and($export->row_count)->toBe(1)->and($export->file->original_name)->toBe('purchase-order-20270405-1000.xlsx');

    ['data' => $data, 'notes' => $notes] = sheets($export->file);
    $row = array_combine($data[0], $data[1]);
    expect($row['Nomor'])->toBe($order->number)->and($data)->toHaveCount(2);
    $numbers = array_values(array_filter($data[1], is_numeric(...)));
    expect(array_map(intval(...), $numbers))->toBe([9000000, 9000000])->and(collect($data[1])->whereInstanceOf(DateTimeInterface::class)->first()->format('Y-m-d'))->toBe('2027-04-05');
    $notes = collect($notes)->mapWithKeys(fn (array $row): array => [$row[0] => $row[1]]);
    expect($notes['Periode'])->toBe('01/01/2027 - 31/12/2027')->and($notes['Dibuat oleh'])->toBe($this->manager->name)->and($notes)->toHaveKey('Kelompok')
        ->and((int) $notes->last())->toBe(9000000)
        ->and(AuditEntry::query()->where('event', 'report.exported')->where('causer_id', $this->manager->id)->exists())->toBeTrue();
});

it('mengekspor setiap laporan ke Excel dan PDF', function () {
    (new Depot($this->market))->order();
    $this->market->published();
    $registry = app(ReportRegistry::class);
    $keys = [...array_map(fn ($report): string => $report->key(), $registry->visibleTo($this->manager)), 'payables', 'plan-realization'];
    expect($keys)->toHaveCount(11);

    foreach ($keys as $key) {
        foreach (ExportFormat::cases() as $format) {
            $export = export($key, format: $format);
            $rows = $registry->find($key)->totals($this->manager, ReportFilter::forYear(2027))['rows'];
            expect($export->status)->toBe(ExportStatus::Completed, $key)->and($export->row_count)->toBe($rows);
            $format === ExportFormat::Pdf
                ? expect(Storage::disk('private')->get($export->file->path))->toStartWith('%PDF')
                : expect(sheets($export->file)['data'])->toHaveCount($rows + 1);
        }
    }
});

it('tidak menjalankan formula dari isi dokumen', function () {
    $this->market->office->requisition($this->market->budget, overrides: ['title' => '=HYPERLINK("http://contoh.test","klik")']);
    $path = Storage::disk('private')->path(export('requisitions')->file->path);
    $zip = new ZipArchive;
    $zip->open($path);

    expect($zip->getFromName('xl/worksheets/sheet1.xml'))->not->toContain('<f>')->toContain('HYPERLINK');
});

it('menyertakan field tambahan yang ditandai tampil di ekspor', function () {
    foreach (['cost' => true, 'secret' => false] as $key => $shown) {
        CustomFieldDefinition::query()->create(['entity' => CustomFieldEntity::PurchaseRequisition, 'key' => $key, 'label' => "Field {$key}", 'type' => 'number', 'options' => null, 'is_required' => false, 'show_in_export' => $shown, 'sort' => 1, 'is_active' => true]);
    }

    $this->market->office->requisition($this->market->budget, overrides: ['custom_fields' => ['cost' => '12.5', 'secret' => '99']]);
    $data = sheets(export('requisitions')->file)['data'];
    expect($data[0])->toContain('Field cost')->not->toContain('Field secret')->and(array_combine($data[0], $data[1])['Field cost'])->toBe(12.5);
});

it('mengirim ekspor besar lewat antrean dan memberi tahu pemohon', function () {
    Notification::fake();
    $this->market->office->requisition($this->market->budget);
    $this->market->office->requisition($this->market->budget);
    app(UpdateSettings::class)->execute(superAdmin(), ['reports.queue_threshold' => 1]);
    Queue::fake();
    $export = export('requisitions');
    expect($export->status)->toBe(ExportStatus::Queued)->and($export->file)->toBeNull();
    Queue::assertPushed(GenerateReportExport::class, fn (GenerateReportExport $job): bool => $job->exportId === $export->id && $job->timeout < config('queue.connections.database.retry_after') && $job->timeout < config('queue.connections.redis.retry_after'));

    $job = new GenerateReportExport($export->id);
    app()->call($job->handle(...));
    // Job yang terulang tidak membuat berkas kedua atau memberi tahu lagi.
    app()->call($job->handle(...));
    expect($export->refresh()->status)->toBe(ExportStatus::Completed)->and($export->row_count)->toBe(2)->and(PrivateFile::query()->where('collection', 'exports')->count())->toBe(1);
    Notification::assertSentToTimes($this->manager, TemplatedNotification::class, 1);
    Notification::assertSentTo($this->manager, TemplatedNotification::class, fn (TemplatedNotification $sent): bool => $sent->code === TemplateCode::ReportExportReady);

    // Batas antrean per pengguna.
    export('requisitions');
    export('requisitions');
    export('requisitions');
    expect(fn () => export('requisitions'))->toThrow(BusinessRuleException::class, 'sedang disiapkan');
});

it('menggagalkan ekspor antrean bila hak pemohon dicabut', function () {
    Notification::fake();
    $this->market->office->requisition($this->market->budget);
    app(UpdateSettings::class)->execute(superAdmin(), ['reports.queue_threshold' => 0]);
    Queue::fake();
    $export = export('requisitions');
    $this->manager->syncRoles([]);
    app()->call((new GenerateReportExport($export->id))->handle(...));

    expect($export->refresh()->status)->toBe(ExportStatus::Failed)->and($export->error)->toContain('tidak berhak')->and($export->file()->exists())->toBeFalse();
    Notification::assertSentTo($this->manager, TemplatedNotification::class, fn (TemplatedNotification $sent): bool => $sent->code === TemplateCode::ReportExportFailed);
});

it('menyembunyikan galat teknis dari pemohon', function () {
    Notification::fake();
    app(UpdateSettings::class)->execute(superAdmin(), ['reports.queue_threshold' => 0]);
    $this->market->office->requisition($this->market->budget);
    Queue::fake();
    $export = export('requisitions');
    (new GenerateReportExport($export->id))->failed(new RuntimeException('SQLSTATE rahasia'));

    expect($export->refresh()->status)->toBe(ExportStatus::Failed)->and($export->error)->not->toContain('SQLSTATE');
});

it('menolak ekspor tanpa izin, laporan tak dikenal, dan modul mati', function () {
    $requester = $this->market->office->requester;
    expect(fn () => export('orders', $requester))->toThrow(AuthorizationException::class)
        ->and(fn () => export('payables', $requester))->toThrow(AuthorizationException::class)
        ->and(fn () => export('tidak-ada'))->toThrow(ValidationException::class);
    app(SetModuleState::class)->execute(superAdmin(), Module::Contract, false);
    expect(fn () => export('contracts'))->toThrow(ModuleDisabledException::class)->and(ReportExport::query()->count())->toBe(0);
});

it('hanya mengekspor data divisi pemohon', function () {
    $mine = $this->market->office->requisition($this->market->budget);
    $other = new Workplace;
    $other->requisition(null);

    expect(array_column(array_slice(sheets(export('requisitions', $this->market->office->requester)->file)['data'], 1), 0))->toBe([$mine->number ?? '']);
});

it('membatasi unduhan ke pemohon yang masih berhak', function () {
    $this->market->office->requisition($this->market->budget);
    $export = export('requisitions');
    $url = $export->file->url();

    $this->get($url)->assertNotFound();
    actingInAdmin($this->manager);
    $this->get($url)->assertOk()->assertDownload($export->file->original_name);
    livewire(ReportExports::class)->assertCanSeeTableRecords([$export])->assertSee('Siap diunduh');

    foreach ([internalUser(RoleName::ProcurementManager), internalUser(RoleName::Auditor), superAdmin()] as $other) {
        $this->flushSession();
        actingInAdmin($other);
        $this->get($url)->assertNotFound();
        livewire(ReportExports::class)->assertCanNotSeeTableRecords([$export]);
    }

    $this->flushSession();
    actingInVendor($this->market->vendors[0]);
    $this->get($url)->assertNotFound();
    $this->manager->syncRoles([]);
    $this->flushSession();
    actingInAdmin($this->manager->refresh());
    $this->get($url)->assertNotFound();
});

it('tidak membocorkan penawaran tersegel lewat ekspor', function () {
    $quiet = $this->market->published();
    $busy = $this->market->published();
    foreach ([0, 1, 2] as $vendor) {
        $this->market->bid($busy, $vendor, ['5137000', '2113000']);
    }

    $rows = collect(sheets(export('sourcing')->file)['data'])->slice(1)->keyBy(0)->map(fn (array $row): string => json_encode(array_slice($row, 1)));
    expect($rows[$busy->number])->toBe($rows[$quiet->number])->and($rows->implode(''))->not->toContain('5137')->not->toContain('2113');
});

it('menolak PDF yang terlalu panjang', function () {
    app(ReportRegistry::class)->register(new class extends Report
    {
        public function key(): string
        {
            return 'long';
        }

        public function label(): string
        {
            return 'Panjang';
        }

        public function description(): string
        {
            return '';
        }

        protected function authorized(User $user): bool
        {
            return true;
        }

        public function columns(User $user, ReportFilter $filter): array
        {
            return [ReportColumn::text('name', 'Nama')];
        }

        protected function rows(User $user, ReportFilter $filter): Builder
        {
            $digits = implode(' UNION ALL ', array_map(fn (int $digit): string => "SELECT {$digit} AS d", range(0, 9)));

            return Unit::query()->fromRaw("(SELECT a.d*1000+b.d*100+c.d*10+e.d AS id, 'baris' AS name FROM ({$digits}) a, ({$digits}) b, ({$digits}) c, ({$digits}) e WHERE a.d*1000+b.d*100+c.d*10+e.d <= 2000) as units")->orderBy('id');
        }
    });

    Queue::fake();
    expect(fn () => export('long', format: ExportFormat::Pdf))->toThrow(BusinessRuleException::class, 'maksimal 1.000 baris')
        // Excel sebesar itu lewat antrean karena melebihi 1.000 baris.
        ->and(export('long')->status)->toBe(ExportStatus::Queued);
    app()->call((new GenerateReportExport(ReportExport::query()->sole()->id))->handle(...));
    expect(ReportExport::query()->sole()->row_count)->toBe(2001)->and(sheets(ReportExport::query()->sole()->file)['data'])->toHaveCount(2002);
});

it('menghapus hasil ekspor yang melewati masa simpan', function () {
    $this->market->office->requisition($this->market->budget);
    $old = export('requisitions');
    $path = $old->file->path;
    $this->travel(5)->days();
    $new = export('requisitions');
    $this->travel(3)->days();

    expect(app(PruneReportExports::class)->execute())->toBe(1)->and(ReportExport::query()->pluck('id')->all())->toBe([$new->id])->and($old->file()->exists())->toBeFalse();
    Storage::disk('private')->assertMissing($path)->assertExists($new->file->path);
});

it('mengekspor dari tombol di halaman laporan dengan saringan yang tampil', function () {
    $this->market->office->requisition($this->market->budget);
    actingInAdmin($this->manager);
    livewire(ViewReport::class, ['report' => 'requisitions', 'filters' => ['from' => '2027-04-01', 'to' => '2027-04-30']])->callAction('exportExcel')->assertHasNoErrors()->assertRedirectContains('/files/');
    livewire(PayablesAgingReport::class)->filterTable('bucket', 'over')->callAction('exportPdf')->assertRedirectContains('/files/');
    livewire(PlanRealizationReport::class)->callAction('exportExcel')->assertRedirectContains('/files/');

    expect(ReportExport::query()->orderBy('id')->get()->map(fn (ReportExport $export): array => [$export->report, $export->filters])->all())->toEqual([
        ['requisitions', ['from' => '2027-04-01', 'to' => '2027-04-30']], ['payables', ['segment' => 'over']], ['plan-realization', ['from' => '2027-01-01', 'to' => '2027-12-31']],
    ]);

    app(UpdateSettings::class)->execute(superAdmin(), ['reports.queue_threshold' => 0]);
    Queue::fake();
    livewire(ViewReport::class, ['report' => 'requisitions'])->callAction('exportExcel')->assertNotified('Ekspor sedang disiapkan')->assertNoRedirect();
});
