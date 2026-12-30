<?php

use App\Domain\Master\Models\Category;
use App\Domain\Planning\Actions\ImportPlanItems;
use App\Domain\Planning\Models\ImportBatch;
use App\Domain\Planning\Models\ProcurementPlanItem;
use App\Domain\Planning\PlanItemSheet;
use App\Filament\Admin\Resources\ProcurementPlans\Pages\ViewProcurementPlan;
use App\Filament\Admin\Resources\ProcurementPlans\RelationManagers\ImportsRelationManager;
use App\Filament\Admin\Resources\ProcurementPlans\RelationManagers\PlanItemsRelationManager;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Spreadsheets\XlsxFile;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Storage::fake('private');
    $this->office = new Workplace;
    $this->plan = $this->office->draftPlan([]);
    $this->category = Category::factory()->create(['code' => 'KOMP']);
});

/** @param list<list<string|int>> $rows */
function sheet(array $rows, ?array $headers = null): UploadedFile
{
    $path = app(XlsxFile::class)->write($headers ?? array_values(PlanItemSheet::columns()), $rows);

    return UploadedFile::fake()->createWithContent('rencana.xlsx', (string) file_get_contents($path));
}

it('memasukkan baris yang benar dan melaporkan baris gagal dengan nomor serta alasannya', function () {
    $batch = app(ImportPlanItems::class)->execute($this->office->requester, $this->plan, sheet([
        ['komp', 'Laptop', 'Opex', 15000000, 3],
        ['TIDAKADA', 'Meja', 'Opex', 100, 3],
        ['', '', '', '', ''],
        ['KOMP', 'Printer', 'Opex', '2.500.000,50', 13],
        ['KOMP', 'Monitor', 'Capex', '2.500.000,50', '12'],
        ['KOMP', 'laptop ', 'Opex', 1, 3],
        ['KOMP', '', 'Opex', 'abc', 1],
    ]));

    expect($batch->only(['total', 'success', 'failed']))->toBe(['total' => 6, 'success' => 2, 'failed' => 4])
        ->and($this->plan->items()->orderBy('id')->get()->map->only(['name', 'estimated_amount', 'planned_month', 'category_id'])->all())->toBe([
            ['name' => 'Laptop', 'estimated_amount' => '15000000.00', 'planned_month' => 3, 'category_id' => $this->category->id],
            ['name' => 'Monitor', 'estimated_amount' => '2500000.50', 'planned_month' => 12, 'category_id' => $this->category->id],
        ]);

    $failures = $batch->failures()->get();
    expect($failures->pluck('row_number')->all())->toBe([3, 5, 7, 8])
        ->and($failures[0]->errors[0])->toContain('TIDAKADA')->and($failures[2]->errors[0])->toContain('sudah ada')->and($failures[3]->errors)->toHaveCount(2);

    $report = app(XlsxFile::class)->read(app(PlanItemSheet::class)->failures($batch), 100);
    expect($report[2])->toContain('TIDAKADA', '3')->and($report)->toHaveCount(5);
});

it('mengimpor template buatannya sendiri', function () {
    $path = app(PlanItemSheet::class)->template();
    expect(app(ImportPlanItems::class)->execute($this->office->requester, $this->plan, new UploadedFile($path, 't.xlsx', test: true))->success)->toBe(1);
});

it('menolak berkas yang salah tanpa menyimpan apa pun', function (Closure $file, string $exception) {
    expect(fn () => app(ImportPlanItems::class)->execute($this->office->requester, $this->plan, $file()))->toThrow($exception);
    expect(ImportBatch::query()->count())->toBe(0)->and(ProcurementPlanItem::query()->count())->toBe(0)->and(Storage::disk('private')->allFiles())->toBe([]);
})->with([
    'bukan Excel' => [fn () => pdfUpload('rencana.xlsx'), ValidationException::class],
    'judul kolom salah' => [fn () => sheet([['a', 'b', 'c', 1, 2]], ['A', 'B', 'C', 'D', 'E']), BusinessRuleException::class],
    'kosong' => [fn () => sheet([]), BusinessRuleException::class],
    'terlalu banyak baris' => [fn () => sheet(array_fill(0, PlanItemSheet::MAX_ROWS + 1, ['KOMP', 'Laptop', 'Opex', 1, 1])), BusinessRuleException::class],
    'tanpa berkas' => [fn () => null, ValidationException::class],
]);

it('menyimpan teks berawalan tanda sama dengan sebagai teks, bukan formula', function () {
    $path = app(XlsxFile::class)->write(['A'], [['=1+1']]);
    $zip = new ZipArchive;
    $zip->open($path);
    expect($zip->getFromName('xl/worksheets/sheet1.xml'))->not->toContain('<f>')->and(app(XlsxFile::class)->read($path, 10)[2])->toBe(['=1+1']);
});

it('ditolak untuk selain penyusun', function () {
    expect(fn () => app(ImportPlanItems::class)->execute($this->office->head, $this->plan, sheet([['KOMP', 'Laptop', 'Opex', 1, 1]])))->toThrow(AuthorizationException::class);
});

it('berjalan dari layar dan laporannya dapat diunduh', function () {
    actingInAdmin($this->office->requester);
    $params = ['ownerRecord' => $this->plan, 'pageClass' => ViewProcurementPlan::class];
    livewire(PlanItemsRelationManager::class, $params)->callTableAction('import', data: ['file' => sheet([['KOMP', 'Laptop', 'Opex', 15000000, 3], ['X', 'Meja', 'Opex', 1, 1]])])
        ->assertHasNoErrors()->assertNotified();
    $batch = ImportBatch::query()->sole();
    expect($batch->failed)->toBe(1);
    livewire(ImportsRelationManager::class, $params)->assertCanSeeTableRecords([$batch])->callTableAction('download', $batch)->assertFileDownloaded("baris-gagal-{$batch->id}.xlsx");
    livewire(ImportsRelationManager::class, $params)->mountTableAction('failures', $batch)->assertMountedActionModalSee('Kategori X tidak ditemukan');
    livewire(PlanItemsRelationManager::class, $params)->callTableAction('template')->assertFileDownloaded('template-rencana.xlsx');

    $url = $batch->file->url();
    $this->get($url)->assertOk();
    actingInAdmin((new Workplace)->requester);
    $this->get($url)->assertNotFound();
});
