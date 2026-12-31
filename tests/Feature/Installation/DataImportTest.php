<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Administration\Models\Division;
use App\Domain\Administration\Models\User;
use App\Domain\Budget\Models\Budget;
use App\Domain\Installation\Actions\CancelImport;
use App\Domain\Installation\Actions\FailImport;
use App\Domain\Installation\Actions\PreviewImport;
use App\Domain\Installation\Actions\ProcessImport;
use App\Domain\Installation\Actions\StartImport;
use App\Domain\Installation\Enums\ImportType;
use App\Domain\Installation\Imports\ImportSheet;
use App\Domain\Installation\Imports\ItemImporter;
use App\Domain\Installation\Jobs\RunImport;
use App\Domain\Master\Actions\SaveCategory;
use App\Domain\Master\Actions\SaveItem;
use App\Domain\Master\Actions\SaveUnit;
use App\Domain\Master\Models\Category;
use App\Domain\Master\Models\Item;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorUser;
use App\Filament\Admin\Resources\DataImports\DataImportResource;
use App\Filament\Admin\Resources\DataImports\Pages\ListDataImports;
use App\Filament\Admin\Resources\DataImports\Pages\ViewDataImport;
use App\Filament\Admin\Resources\DataImports\RelationManagers\FailuresRelationManager;
use App\Support\Audit\AuditEntry;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Imports\ImportBatch;
use App\Support\Imports\ImportStatus;
use App\Support\Spreadsheets\XlsxFile;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

use function Pest\Livewire\livewire;

beforeEach(fn () => Notification::fake());

/** @param list<list<string|int>> $rows */
function importSheet(ImportType $type, array $rows): UploadedFile
{
    return sheet($rows, array_values($type->importer()->headers()));
}

/** @param list<list<string|int>> $rows */
function importNow(User $actor, ImportType $type, array $rows): ImportBatch
{
    $batch = app(PreviewImport::class)->execute($actor, $type, importSheet($type, $rows));

    return app(StartImport::class)->execute($actor, $batch)->refresh();
}

it('hanya memeriksa saat pratinjau dan baru menyimpan setelah dikonfirmasi', function () {
    $admin = superAdmin();
    $divisions = Division::query()->count();
    $batch = app(PreviewImport::class)->execute($admin, ImportType::Divisions, importSheet(ImportType::Divisions, [['ops', 'Operasional'], ['OPS', 'Ganda'], ['', 'Tanpa kode'], ['HRD', 'SDM']]));

    expect($batch->only(['status', 'total', 'success', 'failed']))->toBe(['status' => ImportStatus::Preview, 'total' => 4, 'success' => 2, 'failed' => 2])
        ->and($batch->failures->pluck('row_number')->all())->toBe([3, 4])
        ->and(Division::query()->count())->toBe($divisions);

    app(StartImport::class)->execute($admin, $batch);

    expect($batch->refresh()->only(['status', 'success', 'failed', 'processed_row']))->toBe(['status' => ImportStatus::Completed, 'success' => 2, 'failed' => 2, 'processed_row' => 5])
        ->and(Division::query()->where('code', 'OPS')->sole()->name)->toBe('Operasional')
        ->and(Division::query()->count())->toBe($divisions + 2)
        ->and(AuditEntry::query()->whereIn('event', ['import.previewed', 'import.started', 'import.completed'])->count())->toBe(3);
    Notification::assertSentToTimes($admin, TemplatedNotification::class, 1);
});

it('membuat pengguna beserta peran, divisi, dan kepala divisinya', function () {
    $division = Division::factory()->create(['code' => 'OPS']);
    $batch = importNow(superAdmin(), ImportType::Users, [
        ['Budi', 'BUDI@contoh.test', 'ops', 'Requester; Division Head', 'Ya'],
        ['Sari', 'sari@contoh.test', 'ops', 'Requester', 'Ya'],
        ['Tono', 'tono@contoh.test', 'XXX', 'Requester', ''],
        ['Lina', 'lina@contoh.test', '', 'Peran Khayalan', ''],
        ['Dodi', 'budi@contoh.test', '', 'Finance', 'Tidak'],
        ['Rudi', 'rudi@contoh.test', '', 'Finance', 'mungkin'],
        ['Wati', 'wati@contoh.test', '', 'Requester', 'Ya'],
        ['Fani', 'fani@contoh.test', '', 'finance', ''],
    ]);
    $budi = User::query()->where('email', 'budi@contoh.test')->sole();

    expect($batch->success)->toBe(2)->and($batch->failures->pluck('row_number')->all())->toBe([3, 4, 5, 6, 7, 8])
        ->and($budi->getRoleNames()->sort()->values()->all())->toBe([RoleName::DivisionHead->value, RoleName::Requester->value])
        ->and($division->refresh()->head_user_id)->toBe($budi->id)
        ->and(User::query()->where('email', 'sari@contoh.test')->exists())->toBeFalse();
    Notification::assertSentToTimes($budi, TemplatedNotification::class, 1);
});

it('tidak mengirim undangan saat pratinjau', function () {
    app(PreviewImport::class)->execute(superAdmin(), ImportType::Users, importSheet(ImportType::Users, [['Budi', 'budi@contoh.test', '', 'Requester', '']]));

    expect(User::query()->where('email', 'budi@contoh.test')->exists())->toBeFalse();
    $this->assertDatabaseEmpty('password_reset_tokens');
});

it('membuat kategori dan satuan baru bersama barangnya', function () {
    $batch = importNow(superAdmin(), ImportType::Items, [
        ['KRT-A4', 'Kertas A4', 'kertas', 'Kertas', 'Barang', 'rim', 'Rim', '', '55.000,50'],
        ['KRT-F4', 'Kertas F4', 'KERTAS', '', '', 'RIM', '', '80 gram', ''],
        ['X-1', 'Tanpa kategori', 'BARU', '', '', 'RIM', '', '', ''],
        ['X-2', 'Harga salah', 'KERTAS', '', '', 'RIM', '', '', 'abc'],
        ['KRT-A4', 'Ganda', 'KERTAS', '', '', 'RIM', '', '', ''],
    ]);

    expect($batch->success)->toBe(2)->and($batch->failures->pluck('row_number')->all())->toBe([4, 5, 6])
        ->and(Item::query()->where('code', 'KRT-A4')->sole()->reference_price)->toBe('55000.50')
        ->and(Category::query()->where('code', 'KERTAS')->count())->toBe(1);
});

it('memasukkan vendor sebagai pendaftar yang masih harus diverifikasi', function () {
    Category::factory()->create(['code' => 'ATK']);
    $row = fn (string $name, string|int $npwp, string $category = 'ATK', string $contact = 'Rina', string $account = ''): array => [$name, $npwp, '', '', '', '', '', '', '', $category, $contact, $contact === '' ? '' : '0811-222-333', '', $account === '' ? '' : 'Rina', $account];
    $batch = importNow(internalUser(RoleName::ProcurementOfficer), ImportType::Vendors, [
        $row('PT Satu', '0012345678901234', account: 'rina@satu.test'),
        $row('PT Dua', 1234567890123456),
        $row('PT Tiga', '0012345678901234'),
        $row('PT Empat', '1112345678901234', 'NIHIL'),
        $row('PT Lima', ''),
    ]);
    $vendor = Vendor::query()->where('name', 'PT Satu')->sole();

    expect($batch->success)->toBe(1)->and($batch->failures->pluck('row_number')->all())->toBe([3, 4, 5, 6])
        ->and($batch->failures[0]->errors[0])->toContain('format')
        ->and($vendor->status)->toBe(VendorStatus::Registered)->and($vendor->npwp)->toBe('0012345678901234')
        ->and($vendor->contacts()->count())->toBe(1)->and(VendorUser::query()->sole()->email)->toBe('rina@satu.test');
});

it('membuat anggaran beserta mutasi alokasinya', function () {
    $division = Division::factory()->create(['code' => 'OPS']);
    $batch = importNow(internalUser(RoleName::Finance), ImportType::Budgets, [
        [2027, 'OPS', '', 'OPS-1', 'Operasional', 'Opex', 50000000],
        [2027, 'OPS', '', 'OPS-2', 'Negatif', 'Opex', -5],
        [2027, 'XXX', '', 'OPS-3', 'Divisi salah', 'Opex', 5],
    ]);
    $budget = Budget::query()->sole();

    expect($batch->failures->pluck('row_number')->all())->toBe([3, 4])->and($budget->division_id)->toBe($division->id)
        ->and((string) $budget->allocated)->toBe('50000000.00')->and($budget->entries()->count())->toBe(1);
});

it('memberi hak impor sama dengan hak membuat datanya', function (RoleName $role, array $types) {
    $user = internalUser($role);
    expect(array_keys(ImportType::optionsFor($user)))->toBe($types);

    foreach (array_diff(array_column(ImportType::cases(), 'value'), $types) as $denied) {
        expect(fn () => app(PreviewImport::class)->execute($user, ImportType::from($denied), importSheet(ImportType::from($denied), [['A']])))->toThrow(AuthorizationException::class);
    }
    expect(ImportBatch::query()->count())->toBe(0);
})->with([
    'Super Admin' => [RoleName::SuperAdmin, ['divisions', 'users', 'items']],
    'Procurement' => [RoleName::ProcurementOfficer, ['vendors']],
    'Finance' => [RoleName::Finance, ['budgets']],
    'Requester' => [RoleName::Requester, []],
    'Auditor' => [RoleName::Auditor, []],
]);

it('tidak dapat dijalankan, dibatalkan, atau dilihat oleh yang tidak berhak', function () {
    $batch = app(PreviewImport::class)->execute(superAdmin(), ImportType::Divisions, importSheet(ImportType::Divisions, [['OPS', 'Operasional']]));
    $finance = actingInAdmin(internalUser(RoleName::Finance));

    expect(fn () => app(StartImport::class)->execute($finance, $batch))->toThrow(AuthorizationException::class)
        ->and(fn () => app(CancelImport::class)->execute($finance, $batch))->toThrow(AuthorizationException::class);
    $this->get(DataImportResource::getUrl('view', ['record' => $batch]))->assertNotFound();
    $this->get($batch->file->url())->assertNotFound();
});

it('menyembunyikan halaman impor dari peran yang tidak dapat membuat datanya', function (RoleName $role) {
    actingInAdmin(internalUser($role));
    $this->get(DataImportResource::getUrl())->assertForbidden();
})->with([RoleName::Requester, RoleName::Auditor, RoleName::Management]);

it('berhenti bila hak pengimpor dicabut selama menunggu antrean', function () {
    Queue::fake();
    $actor = superAdmin();
    $batch = importNow($actor, ImportType::Divisions, [['OPS', 'Operasional']]);
    $actor->syncRoles([RoleName::Requester->value]);
    $job = new RunImport($batch->id);

    try {
        $job->handle(app(ProcessImport::class));
    } catch (AuthorizationException $exception) {
        $job->failed($exception);
    }

    expect($batch->refresh()->status)->toBe(ImportStatus::Failed)->and($batch->error)->toContain('tidak lagi berhak')
        ->and(Division::query()->where('code', 'OPS')->exists())->toBeFalse();
});

it('dapat dilanjutkan setelah terhenti tanpa menggandakan baris yang sudah masuk', function () {
    $actor = superAdmin();
    $rows = [['A-1', 'Satu', 'KAT', 'Kategori', 'Barang', 'PCS', 'Buah', '', ''], ['A-2', 'Dua', 'KAT', '', '', 'PCS', '', '', '']];
    $batch = app(PreviewImport::class)->execute($actor, ImportType::Items, importSheet(ImportType::Items, $rows));
    Queue::fake();
    app(StartImport::class)->execute($actor, $batch);

    $crash = new class(...array_map(app(...), [SaveItem::class, SaveCategory::class, SaveUnit::class])) extends ItemImporter
    {
        public function import(User $actor, array $row): void
        {
            $row['code'] === 'A-2' ? throw new RuntimeException('koneksi putus') : parent::import($actor, $row);
        }
    };
    app()->instance(ItemImporter::class, $crash);
    expect(fn () => app(ProcessImport::class)->execute($batch->refresh()))->toThrow(RuntimeException::class);
    app(FailImport::class)->execute($batch, new RuntimeException('koneksi putus'));
    expect($batch->refresh()->status)->toBe(ImportStatus::Failed)->and($batch->success)->toBe(1)->and($batch->error)->not->toContain('koneksi putus');

    app()->forgetInstance(ItemImporter::class);
    app(StartImport::class)->execute($actor, $batch);
    app(ProcessImport::class)->execute($batch->refresh());

    expect($batch->refresh()->only(['status', 'success', 'failed']))->toBe(['status' => ImportStatus::Completed, 'success' => 2, 'failed' => 0])
        ->and(Item::query()->whereIn('code', ['A-1', 'A-2'])->count())->toBe(2);
});

it('tidak dapat dijalankan dua kali', function () {
    $actor = superAdmin();
    $batch = importNow($actor, ImportType::Divisions, [['OPS', 'Operasional']]);

    expect(fn () => app(StartImport::class)->execute($actor, $batch))->toThrow(BusinessRuleException::class)
        ->and(fn () => app(CancelImport::class)->execute($actor, $batch))->toThrow(BusinessRuleException::class);
});

it('menghapus berkas dan isinya saat pratinjau dibatalkan', function () {
    $actor = superAdmin();
    $batch = app(PreviewImport::class)->execute($actor, ImportType::Divisions, importSheet(ImportType::Divisions, [['OPS', 'Operasional'], ['', 'X']]));
    expect(Storage::disk('private')->allFiles())->toHaveCount(1);
    app(CancelImport::class)->execute($actor, $batch);

    expect($batch->refresh()->status)->toBe(ImportStatus::Cancelled)->and($batch->failures()->count())->toBe(0)
        ->and($batch->file()->exists())->toBeFalse()->and(Storage::disk('private')->allFiles())->toBe([]);
});

it('menolak berkas yang salah tanpa meninggalkan jejak', function (Closure $file, string $exception) {
    expect(fn () => app(PreviewImport::class)->execute(superAdmin(), ImportType::Divisions, $file()))->toThrow($exception);
    expect(ImportBatch::query()->count())->toBe(0)->and(Storage::disk('private')->allFiles())->toBe([]);
})->with([
    'bukan Excel' => [fn () => pdfUpload('divisi.xlsx'), ValidationException::class],
    'judul kolom salah' => [fn () => sheet([['a', 'b']], ['A', 'B']), BusinessRuleException::class],
    'kosong' => [fn () => sheet([], ['Kode', 'Nama divisi']), BusinessRuleException::class],
    'terlalu banyak baris' => [fn () => sheet(array_fill(0, 1001, ['A', 'B']), ['Kode', 'Nama divisi']), BusinessRuleException::class],
    'tanpa berkas' => [fn () => null, ValidationException::class],
]);

it('menyediakan template yang dapat dibaca lagi dan laporan gagal yang dapat diunggah ulang', function (ImportType $type) {
    $sheet = app(ImportSheet::class);
    expect(array_values(app(XlsxFile::class)->read($sheet->template($type), 5000)))->toBe([array_values($type->importer()->headers())]);

    $batch = (new ImportBatch)->forceFill(['type' => $type->value, 'created_by' => superAdmin()->id]);
    $batch->save();
    $payload = array_map(fn (): string => '007', $type->importer()->headers());
    $batch->failures()->create(['row_number' => 9, 'payload' => $payload, 'errors' => ['Salah.']]);
    expect($sheet->read($type, $sheet->failures($batch)))->toBe([2 => $payload]);
})->with(ImportType::cases());

it('berjalan dari layar', function () {
    $actor = actingInAdmin(superAdmin());
    livewire(ListDataImports::class)->callAction('template', ['type' => 'divisions'])->assertFileDownloaded('template-divisions.xlsx')
        ->callAction('upload', ['type' => 'divisions', 'file' => importSheet(ImportType::Divisions, [['OPS', 'Operasional'], ['', 'Tanpa kode']])])->assertHasNoActionErrors()->assertRedirect();
    $batch = ImportBatch::query()->sole();

    livewire(FailuresRelationManager::class, ['ownerRecord' => $batch, 'pageClass' => ViewDataImport::class])->assertCanSeeTableRecords($batch->failures)->assertSee('Tanpa kode');
    livewire(ViewDataImport::class, ['record' => $batch->id])->assertSee('Menunggu konfirmasi')
        ->callAction('failures')->assertFileDownloaded("baris-gagal-divisions-{$batch->id}.xlsx")
        ->callAction('start')->assertNotified('Impor dimulai');

    expect($batch->refresh()->status)->toBe(ImportStatus::Completed)->and($batch->started_by)->toBe($actor->id);
    livewire(ViewDataImport::class, ['record' => $batch->id])->assertActionHidden('start')->assertActionHidden('cancel')->assertActionHidden('resume');
    livewire(ListDataImports::class)->assertCanSeeTableRecords([$batch]);
});

it('menyegarkan daftar baris gagal selama impor berjalan', function () {
    $admin = actingInAdmin(superAdmin());
    $batch = app(PreviewImport::class)->execute($admin, ImportType::Divisions, importSheet(ImportType::Divisions, [['OPS', 'Operasional'], ['', 'Tanpa kode']]));
    Queue::fake();
    app(StartImport::class)->execute($admin, $batch);

    $table = livewire(FailuresRelationManager::class, ['ownerRecord' => $batch->refresh(), 'pageClass' => ViewDataImport::class])
        ->assertSee('Impor masih berjalan')->assertDontSee('Tidak ada baris yang salah')->assertSeeHtml('wire:poll.5s');

    app(ProcessImport::class)->execute($batch);
    $table->call('$refresh')->assertSee('Tanpa kode')->assertDontSeeHtml('wire:poll.5s');
});

it('hanya menaikkan batas waktu PHP, tidak memasangnya pada proses tanpa batas', function (int $before, int $after) {
    $original = (int) ini_get('max_execution_time');
    set_time_limit($before);

    try {
        app(PreviewImport::class)->execute(superAdmin(), ImportType::Divisions, importSheet(ImportType::Divisions, [['OPS', 'Operasional']]));
        expect((int) ini_get('max_execution_time'))->toBe($after);
    } finally {
        set_time_limit($original);
    }
})->with(['web' => [30, 180], 'seeder dan antrean' => [0, 0], 'batas server lebih longgar' => [300, 300]]);
