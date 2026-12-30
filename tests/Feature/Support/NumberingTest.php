<?php

use App\Domain\Administration\Enums\RoleName;
use App\Filament\Admin\Resources\NumberFormats\Pages\EditNumberFormat;
use App\Support\Numbering\DocumentNumberFormat;
use App\Support\Numbering\DocumentNumberGenerator;
use App\Support\Numbering\DocumentType;
use App\Support\Numbering\SaveNumberFormat;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

use function Pest\Livewire\livewire;

function nextNumber(DocumentType $type = DocumentType::PurchaseRequisition): string
{
    return DB::transaction(fn () => app(DocumentNumberGenerator::class)->next($type));
}

function saveFormat(array $data): DocumentNumberFormat
{
    $format = DocumentNumberFormat::query()->where('document_type', 'pr')->sole();

    return app(SaveNumberFormat::class)->execute(superAdmin(), $format, ['pattern' => $format->pattern, 'reset_period' => $format->reset_period, 'padding' => $format->padding, ...$data]);
}

it('memakai format default, terpisah per dokumen, dan reset tahunan', function () {
    $this->travelTo('2027-01-15 03:00:00');
    expect([nextNumber(), nextNumber(), nextNumber(DocumentType::PurchaseOrder)])->toBe(['PR/2027/01/0001', 'PR/2027/01/0002', 'PO/2027/01/0001']);

    $this->travelTo('2027-02-01 03:00:00');
    expect(nextNumber())->toBe('PR/2027/02/0003');

    // 31 Desember 17:30 UTC sudah 1 Januari di Asia/Jakarta.
    $this->travelTo('2027-12-31 17:30:00');
    expect(nextNumber())->toBe('PR/2028/01/0001');
});

it('tidak memakai ulang nomor walau periode reset diubah', function () {
    $this->travelTo('2027-01-15 03:00:00');
    nextNumber();
    nextNumber();
    saveFormat(['reset_period' => 'monthly']);
    expect(nextNumber())->toBe('PR/2027/01/0003');
});

it('membatalkan nomor bila transaksi gagal sehingga tidak ada celah', function () {
    $this->travelTo('2027-01-15 03:00:00');
    try {
        DB::transaction(function () {
            app(DocumentNumberGenerator::class)->next(DocumentType::PurchaseRequisition);
            throw new RuntimeException;
        });
    } catch (RuntimeException) {
    }

    expect(nextNumber())->toBe('PR/2027/01/0001');
});

it('menolak format yang dapat menghasilkan nomor ganda', function (array $data) {
    saveFormat($data);
})->with([
    'tanpa urutan' => [['pattern' => 'PR/{YYYY}']],
    'tahunan tanpa tahun' => [['pattern' => 'PR/{SEQ}']],
    'bulanan tanpa bulan' => [['pattern' => 'PR/{YYYY}/{SEQ}', 'reset_period' => 'monthly']],
    'kode asing' => [['pattern' => 'PR/{YYYY}/{DD}/{SEQ}']],
    'karakter asing' => [['pattern' => 'PR {YYYY}<b>{SEQ}']],
])->throws(ValidationException::class);

it('diubah lewat layar dan ditolak tanpa izin', function () {
    $format = DocumentNumberFormat::query()->where('document_type', 'po')->sole();
    actingInAdmin(superAdmin());
    livewire(EditNumberFormat::class, ['record' => $format->id])->fillForm(['pattern' => 'SPK-{YY}{MM}-{SEQ}'])->call('save')->assertHasNoFormErrors();
    $this->travelTo('2027-03-01 03:00:00');
    expect(nextNumber(DocumentType::PurchaseOrder))->toBe('SPK-2703-0001')
        ->and(fn () => app(SaveNumberFormat::class)->execute(internalUser(RoleName::Auditor), $format, ['pattern' => 'X{YYYY}{SEQ}', 'reset_period' => 'yearly', 'padding' => 4]))->toThrow(AuthorizationException::class);
});
