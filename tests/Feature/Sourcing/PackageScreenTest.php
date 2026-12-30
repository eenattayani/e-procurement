<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Evaluation\Enums\AwardStatus;
use App\Domain\Evaluation\Models\EvaluationScore;
use App\Domain\Sourcing\Actions\AskQuestion;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Filament\Admin\Resources\Sourcing\Pages\CreatePackage;
use App\Filament\Admin\Resources\Sourcing\Pages\EditPackage;
use App\Filament\Admin\Resources\Sourcing\Pages\EvaluatePackage;
use App\Filament\Admin\Resources\Sourcing\Pages\ListPackages;
use App\Filament\Admin\Resources\Sourcing\Pages\ViewPackage;
use App\Filament\Admin\Resources\Sourcing\RelationManagers\QuestionsRelationManager;
use Filament\Forms\Components\Repeater;
use Tests\Market;

use function Pest\Livewire\livewire;

beforeEach(fn () => $this->market = new Market);

it('membuat, mengubah, dan memublikasikan RFQ dari layar', function () {
    $requisition = $this->market->requisition();
    actingInAdmin($this->market->office->officer);
    $undo = Repeater::fake();
    livewire(CreatePackage::class)->fillForm([
        'title' => 'Perangkat', 'pr_item_ids' => $requisition->items()->pluck('id')->all(), 'submission_deadline' => now()->addDays(5)->format('Y-m-d H:i:s'),
        'vendor_ids' => array_map(fn ($account) => $account->vendor_id, $this->market->vendors), 'evaluator_ids' => [$this->market->evaluator->id], 'technical_weight' => '62,5',
        'administrative_criteria' => [['name' => 'Surat penawaran']], 'technical_criteria' => [['name' => 'Mutu', 'weight' => '100']],
    ])->call('create')->assertHasNoFormErrors();
    $package = SourcingPackage::query()->sole();
    expect($package->only(['technical_weight', 'price_weight']))->toBe(['technical_weight' => '62.5000', 'price_weight' => '37.5000']);

    livewire(EditPackage::class, ['record' => $package->id])->assertFormSet(['title' => 'Perangkat'])->fillForm(['title' => 'Perangkat kantor'])->call('save')->assertHasNoFormErrors();
    $undo();
    livewire(ViewPackage::class, ['record' => $package->id])->assertSee('Siap dipublikasikan')->assertActionHidden('open')->callAction('publish')->assertHasNoActionErrors();
    expect($package->refresh()->status)->toBe(SourcingStatus::Published)->and($package->title)->toBe('Perangkat kantor');
    livewire(EditPackage::class, ['record' => $package->id])->assertForbidden();
});

it('menolak publikasi sampai total bobot 100%', function () {
    $requisition = $this->market->requisition();
    actingInAdmin($this->market->office->officer);
    $undo = Repeater::fake();
    livewire(CreatePackage::class)->fillForm([
        'title' => 'Perangkat', 'pr_item_ids' => $requisition->items()->pluck('id')->all(),
        'administrative_criteria' => [], 'technical_criteria' => [['name' => 'Mutu', 'weight' => '90']],
    ])->call('create')->assertHasNoFormErrors();
    $undo();
    $package = SourcingPackage::query()->sole();
    livewire(ViewPackage::class, ['record' => $package->id])->assertSee('Belum dapat dipublikasikan')->assertSee('100%')->callAction('publish')->assertNotified('Tidak dapat diproses');
    expect($package->refresh()->status)->toBe(SourcingStatus::Draft);
});

it('hanya menampilkan jumlah penawaran sebelum dibuka, juga kepada Super Admin', function () {
    $package = $this->market->published();
    $bid = $this->market->bid($package, 1, ['4567890', '1234567'], ['note' => 'Garansi rahasia']);

    foreach ([$this->market->office->officer, internalUser(RoleName::SuperAdmin, RoleName::ProcurementManager), internalUser(RoleName::Auditor), $this->market->evaluator] as $user) {
        actingInAdmin($user);
        livewire(ViewPackage::class, ['record' => $package->id])->assertOk()->assertSee('masih tersegel')->assertSchemaStateSet(['bid_count' => '1'], 'infolist')
            ->assertDontSee(['4.567.890', '4567890', 'Garansi rahasia', $bid->receipt_code, 'Perbandingan penawaran'])->assertActionHidden('open');
    }

    actingInAdmin($this->market->evaluator);
    livewire(EvaluatePackage::class, ['record' => $package->id])->callAction('clear')->assertHasNoActionErrors();
    livewire(EvaluatePackage::class, ['record' => $package->id])->assertSee('Penawaran belum dibuka')->assertDontSee(['Garansi rahasia', $bid->receipt_code]);
});

it('menjalankan evaluasi sampai usulan pemenang dari layar', function () {
    $package = $this->market->published();
    foreach ([['5000000', '2000000'], ['4500000', '1900000'], ['4800000', '2100000']] as $vendor => $prices) {
        $this->market->bid($package, $vendor, $prices);
    }
    $this->travelTo($package->submission_deadline->addMinute());
    actingInAdmin($this->market->office->officer);
    livewire(ViewPackage::class, ['record' => $package->id])->assertSee('Siap dibuka')->callAction('open')->assertHasNoActionErrors();
    livewire(ViewPackage::class, ['record' => $package->id])->assertSee(['Perbandingan penawaran', 'Rp52.600.000', 'terendah'])->assertActionHidden('propose')->callAction('lock')->assertNotified('Tidak dapat diproses');

    actingInAdmin($this->market->evaluator);
    livewire(EvaluatePackage::class, ['record' => $package->id])->assertSee('Pernyataan konflik kepentingan')->callAction('clear');
    $page = livewire(EvaluatePackage::class, ['record' => $package->id]);
    $criteria = $package->criteria()->get();
    [$administrative, $first, $second] = [$criteria->firstWhere('stage.value', 'administrative'), $criteria->firstWhere('name', 'Spesifikasi'), $criteria->firstWhere('name', 'Layanan')];

    foreach ([0, 1, 2] as $vendor) {
        $id = $this->market->participant($package, $vendor)->id;
        $page->call('saveScores', $id)->assertHasErrors(["data.p{$id}.scores.{$first->id}.score"])
            ->set("data.p{$id}.scores.{$administrative->id}.passed", '1')->set("data.p{$id}.scores.{$first->id}.score", '87,5')->set("data.p{$id}.scores.{$second->id}.score", '80')
            ->call('saveScores', $id)->assertHasNoErrors();
    }
    expect(EvaluationScore::query()->where('score', '87.5')->count())->toBe(3);

    actingInAdmin($this->market->office->officer);
    livewire(ViewPackage::class, ['record' => $package->id])->callAction('lock')->assertHasNoActionErrors();
    $other = $this->market->participant($package, 0)->id;
    livewire(ViewPackage::class, ['record' => $package->id])->assertSee(['Peringkat 1', 'Rincian nilai evaluator'])
        ->callAction('propose', ['winners' => [0 => $other]])->assertHasActionErrors(['reason']);
    livewire(ViewPackage::class, ['record' => $package->id])->callAction('propose')->assertHasNoActionErrors();
    expect($package->refresh()->status)->toBe(SourcingStatus::AwardApproval);

    actingInAdmin($this->market->office->manager);
    livewire(ViewPackage::class, ['record' => $package->id])->callAction('approve')->assertHasNoActionErrors();
    $this->market->approve($package);
    expect($package->refresh()->status)->toBe(SourcingStatus::Awarded)->and($package->awards()->sole()->status)->toBe(AwardStatus::Approved);
    actingInAdmin($this->market->office->officer);
    livewire(ViewPackage::class, ['record' => $package->id])->assertActionVisible('order'.$package->awards()->sole()->id);
});

it('memperpanjang, menjawab pertanyaan, dan membatalkan dari layar', function () {
    $package = $this->market->published();
    $question = app(AskQuestion::class)->execute($this->market->vendors[0], $package, 'Apakah garansi 2 tahun?');
    actingInAdmin($this->market->office->officer);
    livewire(QuestionsRelationManager::class, ['ownerRecord' => $package, 'pageClass' => ViewPackage::class])
        ->callTableAction('answer', $question, ['published_question' => 'Berapa lama garansinya?', 'answer' => 'Dua tahun'])->assertHasNoTableActionErrors();
    expect($question->refresh()->answer)->toBe('Dua tahun');

    livewire(ViewPackage::class, ['record' => $package->id])->callAction('extend', ['deadline' => now()->addDay()->format('Y-m-d H:i'), 'reason' => 'Libur'])->assertNotified('Tidak dapat diproses');
    livewire(ViewPackage::class, ['record' => $package->id])->callAction('extend', ['deadline' => now()->addDays(10)->format('Y-m-d H:i'), 'reason' => 'Libur'])->assertHasNoActionErrors();
    livewire(ViewPackage::class, ['record' => $package->id])->assertSee('Libur')->callAction('cancel', ['reason' => 'Kebutuhan batal'])->assertHasNoActionErrors();
    livewire(ViewPackage::class, ['record' => $package->id])->assertSee('Kebutuhan batal')->callAction('reissue')->assertHasNoActionErrors();
    expect($package->refresh()->status)->toBe(SourcingStatus::Cancelled)->and(SourcingPackage::query()->where('parent_package_id', $package->id)->count())->toBe(1);
});

it('membatasi daftar dan halaman menurut izin serta penugasan', function () {
    [$assigned, $other] = [$this->market->published(), $this->market->published(['evaluator_ids' => [internalUser(RoleName::TenderCommittee)->id]])];

    actingInAdmin($this->market->office->officer);
    livewire(ListPackages::class)->assertCanSeeTableRecords([$assigned, $other]);
    livewire(EvaluatePackage::class, ['record' => $assigned->id])->assertForbidden();

    actingInAdmin($this->market->evaluator);
    livewire(ListPackages::class)->assertCanSeeTableRecords([$assigned])->assertCanNotSeeTableRecords([$other]);
    livewire(ViewPackage::class, ['record' => $assigned->id])->assertActionHidden('publish')->assertActionHidden('extend')->assertActionHidden('cancel')->assertActionVisible('evaluate');
    livewire(ViewPackage::class, ['record' => $other->id])->assertForbidden();
    livewire(EvaluatePackage::class, ['record' => $other->id])->assertForbidden();

    actingInAdmin($this->market->office->requester);
    livewire(ListPackages::class)->assertForbidden();
    livewire(ViewPackage::class, ['record' => $assigned->id])->assertForbidden();
});
