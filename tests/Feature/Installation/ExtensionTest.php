<?php

use App\Domain\Reporting\ReportRegistry;
use App\Domain\Requisition\Actions\SubmitRequisition;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Filament\Admin\Pages\ManageSettings;
use App\Providers\AppServiceProvider;
use App\Support\Audit\AuditEntry;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Extensions\DocumentStatusChanged;
use App\Support\Extensions\StatusChange;
use App\Support\Settings\Settings;
use App\Support\Settings\UpdateSettings;
use App\Support\Version;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Extensions\OutdatedExtension;
use Tests\Fixtures\Extensions\SampleExtension;

function installExtension(string $provider): void
{
    config(['extensions.providers' => [$provider]]);
    (new AppServiceProvider(app()))->register();
}

it('menerima setiap perubahan status setelah tersimpan', function () {
    installExtension(SampleExtension::class);
    SampleExtension::$seen = [];
    $office = new Workplace;
    $budget = $office->budget();

    // Transaksi yang dibatalkan tidak mengirim peristiwa.
    try {
        DB::transaction(function () use ($office, $budget): never {
            $office->submitted($budget);
            throw new RuntimeException('batal');
        });
    } catch (RuntimeException) {
        expect(SampleExtension::$seen)->toBe([]);
    }

    $office->approved($budget);
    expect(SampleExtension::$seen)->toBe(['purchase_requisition:draft>submitted', 'purchase_requisition:submitted>approved']);
});

it('dapat menolak perubahan status dengan pesan yang tampil ke pengguna', function () {
    installExtension(SampleExtension::class);
    $office = new Workplace;
    $budget = $office->budget();
    $requisition = $office->requisition($budget);
    app(UpdateSettings::class)->execute(superAdmin(), ['sample.require_project' => true]);

    expect(fn () => app(SubmitRequisition::class)->execute($office->requester, $requisition))->toThrow(BusinessRuleException::class, 'kode proyek');
    expect($requisition->refresh()->status)->toBe(RequisitionStatus::Draft)->and((string) $budget->refresh()->reserved)->toBe('0.00')
        ->and(AuditEntry::query()->where('event', 'requisition.submitted')->exists())->toBeFalse();

    $valid = $office->requisition($budget, overrides: ['title' => 'PRJ-01 Laptop']);
    expect(app(SubmitRequisition::class)->execute($office->requester, $valid)->status)->toBe(RequisitionStatus::Submitted);
});

it('menambah pengaturan dan laporannya sendiri', function () {
    actingInAdmin(superAdmin());
    $this->get(ManageSettings::getUrl())->assertOk()->assertDontSee('Penyesuaian');

    installExtension(SampleExtension::class);
    expect(app(Settings::class)->boolean('sample.require_project'))->toBeFalse()->and(app(ReportRegistry::class)->find('sample'))->not->toBeNull();
    $this->get(ManageSettings::getUrl())->assertOk()->assertSee('Penyesuaian')->assertSee('Wajibkan kode proyek');
});

it('dapat diteruskan ke antrean', function () {
    $requisition = (new Workplace)->requisition(null);
    $event = unserialize(serialize(new DocumentStatusChanged(new StatusChange($requisition, 'draft', 'submitted', 'requisition.submitted', $requisition->requester))));

    expect($event->change->document->is($requisition))->toBeTrue()->and($event->change->actor?->is($requisition->requester))->toBeTrue()->and($event->change->to)->toBe('submitted');
});

it('menolak penyedia yang tidak cocok dengan pesan yang jelas', function (string $provider, string $message) {
    expect(fn () => installExtension($provider))->toThrow(RuntimeException::class, $message);
})->with([
    'versi inti lama' => [OutdatedExtension::class, '0.1.0'],
    'bukan Extension' => [AppServiceProvider::class, 'bukan turunan'],
    'tidak ada' => ['App\Extensions\Hilang\Provider', 'tidak ada'],
]);

it('mengikuti aturan versi semantik', function (string $minimum, string $current, bool $isAccepted) {
    expect(Version::satisfies($minimum, $current))->toBe($isAccepted);
})->with([
    ['0.7.0', '0.7.0', true], ['0.7.0', '0.7.9', true], ['0.7.0', '0.8.0', false], ['0.7.1', '0.7.0', false],
    ['1.2.0', '1.9.3', true], ['1.2.0', '2.0.0', false], ['1.2.0', '1.1.9', false],
]);

it('mencatat versi yang berjalan sebagai versi teratas di CHANGELOG', function () {
    preg_match('/^## \[(\d+\.\d+\.\d+)\] - \d{4}-\d{2}-\d{2}$/m', (string) file_get_contents(base_path('CHANGELOG.md')), $match);
    expect($match[1] ?? null)->toBe(Version::CURRENT);
});
