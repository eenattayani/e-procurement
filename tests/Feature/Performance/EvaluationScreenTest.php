<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Performance\Enums\EvaluationStatus;
use App\Domain\Performance\Models\PerformanceCriterion;
use App\Domain\Performance\Models\VendorEvaluation;
use App\Filament\Admin\Pages\ManagePerformanceCriteria;
use App\Filament\Admin\Resources\Approvals\Pages\ViewApproval;
use App\Filament\Admin\Resources\VendorEvaluations\Pages\EditVendorEvaluation;
use App\Filament\Admin\Resources\VendorEvaluations\Pages\ListVendorEvaluations;
use App\Filament\Admin\Resources\VendorEvaluations\Pages\ViewVendorEvaluation;
use App\Filament\Admin\Resources\VendorEvaluations\VendorEvaluationResource;
use App\Filament\Admin\Resources\VendorEvaluations\Widgets\ScoreTrendChart;
use App\Filament\Admin\Resources\Vendors\Pages\ViewVendor;
use App\Filament\Admin\Resources\Vendors\RelationManagers\EvaluationsRelationManager;
use App\Support\Modules\Module;
use App\Support\Modules\SetModuleState;
use Illuminate\Support\Facades\Storage;
use Tests\Depot;
use Tests\Market;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Storage::fake('private');
    $this->travelTo('2027-04-05 03:00:00');
    $this->market = new Market;
    $depot = new Depot($this->market);
    $depot->posted($depot->order());
    $this->travelTo('2027-07-02 03:00:00');
    $this->officer = $this->market->office->officer;
});

it('membuat, menilai, mengajukan, dan menyetujui dari layar', function () {
    actingInAdmin($this->officer);
    livewire(ListVendorEvaluations::class)->callAction('generate', ['period' => '2027-Q2'])->assertHasNoActionErrors()->assertNotified('1 penilaian dibuat')->assertSee('Triwulan II 2027');
    $evaluation = VendorEvaluation::query()->sole();

    $page = livewire(EditVendorEvaluation::class, ['record' => $evaluation->id]);
    $keys = array_keys($page->get('data.scores'));
    $page->set("data.scores.{$keys[0]}.score", '50')->call('save')->assertHasFormErrors(["scores.{$keys[0]}.note"]);
    $page->set("data.scores.{$keys[0]}.note", 'Cat mudah lepas');
    foreach ([2, 3, 4] as $index) {
        $page->set("data.scores.{$keys[$index]}.score", '80');
    }
    $page->call('save')->assertHasNoFormErrors();
    // 15 + 25 + 36
    expect($evaluation->refresh()->total_score)->toBe('76.0000');

    livewire(ViewVendorEvaluation::class, ['record' => $evaluation->id])->assertSee('76,00')->assertSee('B - Baik')->assertSee('Cat mudah lepas')->callAction('submit')->assertNotified('Penilaian diajukan');
    livewire(ViewVendorEvaluation::class, ['record' => $evaluation->id])->assertActionHidden('submit')->assertActionHidden('approve');
    actingInAdmin($this->market->office->manager);
    livewire(ViewApproval::class, ['record' => $evaluation->approvalRequests()->sole()->id])->assertSee('Triwulan II 2027')->assertActionVisible('open');
    livewire(ViewVendorEvaluation::class, ['record' => $evaluation->id])->callAction('approve');
    expect($evaluation->refresh()->status)->toBe(EvaluationStatus::Final);
    livewire(EvaluationsRelationManager::class, ['ownerRecord' => $evaluation->vendor, 'pageClass' => ViewVendor::class])->assertCanSeeTableRecords([$evaluation])->assertSee('76,00');
    expect((fn () => $this->getData())->call(livewire(ScoreTrendChart::class, ['vendorId' => $evaluation->vendor_id])->instance())['datasets'][0]['data'])->toBe(['76.00']);
});

it('mengatur kriteria dari layar administrator', function () {
    actingInAdmin(superAdmin());
    $page = livewire(ManagePerformanceCriteria::class)->assertSee('Kriteria dan bobot');
    $keys = array_keys($page->get('data.criteria'));
    $page->set("data.criteria.{$keys[0]}.weight", '35')->call('save')->assertHasFormErrors(['criteria']);
    $page->set("data.criteria.{$keys[2]}.weight", '10')->call('save')->assertHasNoFormErrors()->assertNotified('Kriteria disimpan');
    expect(PerformanceCriterion::query()->where('name', 'Kualitas')->value('weight'))->toBe('35.0000');
});

it('menolak layar tanpa izin dan saat modul mati', function () {
    actingInAdmin(internalUser(RoleName::Finance));
    $this->get(VendorEvaluationResource::getUrl('index'))->assertForbidden();
    $this->flushSession();
    actingInAdmin($this->officer);
    $this->get(VendorEvaluationResource::getUrl('index'))->assertOk();
    $this->get(ManagePerformanceCriteria::getUrl())->assertForbidden();
    app(SetModuleState::class)->execute(superAdmin(), Module::VendorPerformance, false);
    $this->flushSession();
    actingInAdmin($this->officer);
    expect($this->get(VendorEvaluationResource::getUrl('index'))->status())->toBeIn([403, 404]);
});
