<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Evaluation\Actions\DeclareConflict;
use App\Domain\Sourcing\Actions\FailPackage;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Enums\SourcingType;
use App\Domain\Sourcing\Models\Bid;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\SealedBidReader;
use App\Domain\Tendering\Enums\ScheduleStage;
use App\Domain\Tendering\Models\Guarantee;
use App\Domain\Tendering\Models\TenderObjection;
use App\Filament\Admin\Pages\ManageModules;
use App\Filament\Admin\Resources\Requisitions\Pages\ViewRequisition;
use App\Filament\Admin\Resources\Sourcing\Pages\ListPackages;
use App\Filament\Admin\Resources\Sourcing\Pages\ViewPackage;
use App\Filament\Admin\Resources\Tenders\Pages\CreateTender;
use App\Filament\Admin\Resources\Tenders\Pages\EditTender;
use App\Filament\Admin\Resources\Tenders\Pages\EvaluateTender;
use App\Filament\Admin\Resources\Tenders\Pages\ListTenders;
use App\Filament\Admin\Resources\Tenders\Pages\ViewTender;
use App\Filament\Admin\Resources\Tenders\RelationManagers\AddendaRelationManager;
use App\Filament\Admin\Resources\Tenders\RelationManagers\GuaranteesRelationManager;
use App\Filament\Admin\Resources\Tenders\RelationManagers\ObjectionsRelationManager;
use App\Filament\Admin\Resources\Tenders\TenderResource;
use App\Filament\Vendor\Resources\Opportunities\Pages\ListOpportunities;
use App\Filament\Vendor\Resources\Opportunities\Pages\PrepareBid;
use App\Filament\Vendor\Resources\Opportunities\Pages\ViewOpportunity;
use App\Support\Modules\Module;
use App\Support\Modules\SetModuleState;
use Filament\Forms\Components\Repeater;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Market;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Storage::fake('private');
    $this->market = new Market;
    $this->officer = $this->market->office->officer;
    $this->view = fn (SourcingPackage $package) => livewire(ViewTender::class, ['record' => $package->id]);
});

it('membuat, mengubah, dan memublikasikan tender dari layar', function () {
    $requisition = $this->market->largeRequisition();
    actingInAdmin($this->officer);
    livewire(ViewRequisition::class, ['record' => $requisition->id])->assertActionVisible('tender')->assertActionHidden('source');
    $local = fn (int $days): string => now()->addDays($days)->format('Y-m-d H:i:s');

    $undo = Repeater::fake();
    livewire(CreateTender::class)->fillForm([
        'title' => 'Laptop cabang', 'pr_item_ids' => $requisition->items()->pluck('id')->all(), 'access' => 'open', 'envelope_mode' => 'two', 'objection_days' => '2',
        'submission_deadline' => $local(7), 'registration_deadline' => $local(4), 'opening_at' => $local(8), 'evaluator_ids' => [$this->market->evaluator->id, $this->market->second->id],
        'administrative_criteria' => [['name' => 'Surat penawaran']], 'technical_criteria' => [['name' => 'Mutu', 'weight' => '100']],
    ])->fillForm(['chair_id' => $this->market->second->id])->call('create')->assertHasNoFormErrors();
    $package = SourcingPackage::query()->sole();
    expect($package->type)->toBe(SourcingType::Tender)->and($package->members()->where('role', 'chair')->sole()->user_id)->toBe($this->market->second->id);

    livewire(EditTender::class, ['record' => $package->id])->assertFormSet(['objection_days' => 2, 'chair_id' => $this->market->second->id, 'envelope_mode' => $package->envelope_mode->value])
        ->fillForm(['title' => 'Laptop kantor cabang'])->call('save')->assertHasNoFormErrors();
    $undo();
    expect($package->schedules()->count())->toBe(2);
    ($this->view)($package)->assertSee(['Siap dipublikasikan', 'Dua sampul'])->callAction('publish')->assertHasNoActionErrors();
    expect($package->refresh()->status)->toBe(SourcingStatus::Published);

    // Tender dan RFQ tidak tercampur.
    livewire(ListTenders::class)->assertCanSeeTableRecords([$package]);
    livewire(ListPackages::class)->assertCanNotSeeTableRecords([$package]);
    livewire(ViewPackage::class, ['record' => $package->id])->assertNotFound();
});

it('menjalankan aanwijzing, addendum, pembukaan, dan evaluasi dua sampul dari layar', function () {
    $package = $this->market->tender();
    foreach (['5000000', '4500000', '4800000'] as $vendor => $price) {
        $this->market->bid($package, $vendor, [$price], ['note' => "Catatan teknis {$vendor}", 'files' => [pdfUpload("harga-{$vendor}.pdf")]]);
    }
    actingInAdmin($this->officer);
    ($this->view)($package)->assertSee('masih tersegel')->assertActionHidden('aanwijzing')->assertActionHidden('confirmOpening')
        ->callAction('addendum', ['title' => 'Perubahan garansi', 'content' => 'Menjadi tiga tahun', 'files' => [pdfUpload('garansi.pdf')]])->assertHasNoActionErrors();
    livewire(AddendaRelationManager::class, ['ownerRecord' => $package, 'pageClass' => ViewTender::class])->assertSee(['Perubahan garansi', 'garansi.pdf']);

    $this->travelTo($package->scheduledAt(ScheduleStage::Aanwijzing)->addHour());
    ($this->view)($package)->callAction('aanwijzing', ['summary' => 'Penjelasan lingkup', 'participant_ids' => [$this->market->participant($package, 0)->id]])->assertHasNoActionErrors();
    ($this->view)($package)->assertSee(['Penjelasan lingkup', 'berita-acara-aanwijzing.pdf'])->assertActionHidden('aanwijzing');

    $this->travelTo($package->scheduledAt(ScheduleStage::Opening)->addMinute());
    ($this->view)($package)->assertActionHidden('confirmOpening');
    foreach ([[$this->market->evaluator, '0 dari 2'], [$this->market->second, '1 dari 2']] as [$member, $notice]) {
        actingInAdmin($member);
        app(DeclareConflict::class)->execute($member, $package, ['has_conflict' => false, 'note' => null]);
        ($this->view)($package)->assertSee($notice)->callAction('confirmOpening')->assertHasNoActionErrors();
    }
    ($this->view)($package)->assertSee(['berita-acara-pembukaan-sampul-teknis.pdf', 'Tersegel', 'Catatan teknis 1'])->assertDontSee(['225.000.000', '4.500.000', 'harga-1.pdf'])->callAction('startEvaluation')->assertHasNoActionErrors();
    livewire(EvaluateTender::class, ['record' => $package->id])->assertOk()->assertSee('Catatan teknis 1')->assertDontSee(['225.000.000', '4.500.000', 'harga-1.pdf']);

    $scores = [['80', '80'], ['80', '80'], ['60', '60']];
    $this->market->score($package->refresh(), $scores);
    $this->market->score($package, $scores, $this->market->second);
    actingInAdmin($this->officer);
    ($this->view)($package)->assertActionHidden('lock')->callAction('lockTechnical')->assertHasNoActionErrors();
    foreach ([$this->market->evaluator, $this->market->second] as $member) {
        actingInAdmin($member);
        ($this->view)($package)->assertSee('Sampul harga siap dibuka')->callAction('confirmOpening')->assertHasNoActionErrors();
    }

    actingInAdmin($this->officer);
    // Harga peserta yang gugur teknis tetap tersegel di layar.
    ($this->view)($package)->assertSee(['Rp225.000.000', 'Rp250.000.000', 'Tersegel', 'harga-1.pdf'])->assertDontSee(['240.000.000', 'harga-2.pdf'])->assertActionVisible('propose');
});

it('mengumumkan, menjawab sanggahan, mencatat jaminan, dan menyelesaikan dari layar', function () {
    $package = $this->market->tenderAwarded();
    actingInAdmin($this->officer);
    ($this->view)($package)->callAction('announce')->assertHasNoActionErrors();
    ($this->view)($package)->assertSee('Masa sanggah berjalan')->assertActionHidden('complete');

    actingInVendor($this->market->vendors[1]);
    livewire(ViewOpportunity::class, ['record' => $package->id])->assertSee('Penawaran Anda terpilih')->assertActionHidden('object');
    actingInVendor($this->market->vendors[0]);
    livewire(ViewOpportunity::class, ['record' => $package->id])->assertSee(['Belum terpilih', $this->market->vendors[1]->vendor->name])->assertDontSee(['225.000.000', $this->market->vendors[2]->vendor->name])
        ->callAction('object', ['content' => 'Isi keberatan kami'])->assertHasNoActionErrors();
    actingInVendor($this->market->vendors[2]);
    livewire(ViewOpportunity::class, ['record' => $package->id])->assertDontSee('Isi keberatan kami');

    $objection = TenderObjection::query()->sole();
    actingInAdmin($this->market->evaluator);
    $manager = fn (string $class) => livewire($class, ['ownerRecord' => $package->refresh(), 'pageClass' => ViewTender::class]);
    $manager(ObjectionsRelationManager::class)->assertTableActionHidden('respond', $objection);
    $manager(GuaranteesRelationManager::class)->assertTableActionHidden('record');
    actingInAdmin($this->officer);
    $manager(ObjectionsRelationManager::class)->assertSee('Isi keberatan kami')->callTableAction('respond', $objection, ['accepted' => 0, 'response' => 'Tidak terbukti'])->assertHasNoTableActionErrors();
    $manager(GuaranteesRelationManager::class)->callTableAction('record', data: [
        'type' => 'performance', 'vendor_id' => $this->market->vendors[1]->vendor_id, 'issuer' => 'Bank Contoh', 'number' => 'JP-1', 'amount' => '11.250.000', 'valid_until' => now()->addYear()->toDateString(),
    ])->assertHasNoTableActionErrors()->assertSee(['Rp11.250.000', $this->market->vendors[1]->vendor->name]);
    $manager(GuaranteesRelationManager::class)->callTableAction('settle', Guarantee::query()->sole(), ['status' => 'returned'])->assertHasNoTableActionErrors()->assertSee('Dikembalikan');

    $this->travelTo($package->tender()->sole()->objection_ends_at->addMinute());
    ($this->view)($package)->callAction('complete')->assertHasNoActionErrors();
    ($this->view)($package)->assertSee(['Tender selesai', 'Buat PO']);
    actingInVendor($this->market->vendors[0]);
    livewire(ViewOpportunity::class, ['record' => $package->id])->assertSee('Tidak terbukti');
});

it('memandu vendor mendaftar lalu mengisi dua sampul dari portal', function () {
    $package = $this->market->tender(registers: false);
    $item = $package->items()->sole();
    [$owner, $rival] = $this->market->vendors;
    actingInVendor($owner);
    livewire(ListOpportunities::class)->assertCanSeeTableRecords([$package])->assertSee('Tender terbuka');
    livewire(PrepareBid::class, ['record' => $package->id])->assertForbidden();
    livewire(ViewOpportunity::class, ['record' => $package->id])->assertSee('Daftar sebelum menawar')->assertActionHidden('bid')->callAction('register')->assertHasNoActionErrors();
    livewire(ViewOpportunity::class, ['record' => $package->id])->assertActionHidden('register')->assertActionVisible('bid')->assertDontSee([$rival->vendor->name, $this->market->evaluator->name]);

    livewire(PrepareBid::class, ['record' => $package->id])->assertSee(['Sampul teknis', 'Sampul harga'])
        ->fillForm(['delivery_days' => '14', 'valid_until' => now()->addDays(60)->toDateString(), 'technical_files' => [pdfUpload('brosur.pdf')], 'files' => [pdfUpload('harga.pdf')]])
        ->set("data.items.{$item->id}.unit_price", '4.500.000')->call('submit')->assertHasNoErrors()->assertNotified('Penawaran diterima');
    livewire(ViewOpportunity::class, ['record' => $package->id])->assertSee(['brosur.pdf (sampul teknis)', 'harga.pdf (sampul harga)', 'Rp225.000.000']);

    livewire(PrepareBid::class, ['record' => $package->id])->assertFormSet(['delivery_days' => 14])->set("data.items.{$item->id}.unit_price", '4.400.000')->call('submit')->assertHasNoErrors();
    expect(collect(app(SealedBidReader::class)->forVendor($owner, Bid::query()->latest('id')->firstOrFail())['files'])->pluck('kind', 'name')->all())->toBe(['brosur.pdf' => 'technical', 'harga.pdf' => 'price']);

    $this->travelTo($package->scheduledAt(ScheduleStage::Registration));
    actingInVendor($rival);
    livewire(ViewOpportunity::class, ['record' => $package->id])->assertSee('Pendaftaran ditutup')->assertActionHidden('register')->assertActionHidden('ask');
});

it('tidak menampilkan harga di layar, linimasa, dan notifikasi sebelum dibuka untuk peran mana pun', function () {
    $package = $this->market->tenderScored();
    foreach ([$this->officer, internalUser(RoleName::SuperAdmin, RoleName::ProcurementManager), internalUser(RoleName::Auditor), $this->market->evaluator, $this->market->office->manager] as $user) {
        actingInAdmin($user);
        ($this->view)($package)->assertOk()->assertDontSee(['225.000.000', '4.500.000', '4500000', 'harga-1.pdf']);
    }
    $notifications = DB::table('notifications')->pluck('data')->implode(' ');
    expect($notifications)->not->toContain('4500000', '4.500.000', '225000000', '225.000.000', 'harga-1.pdf');
});

it('menolak peran tanpa akses dan vendor lain', function () {
    $package = $this->market->tender();
    foreach ([RoleName::Requester, RoleName::Warehouse, RoleName::TenderCommittee] as $role) {
        actingInAdmin(internalUser($role));
        livewire(ViewTender::class, ['record' => $package->id])->assertForbidden();
    }
    actingInAdmin(internalUser(RoleName::Auditor));
    livewire(CreateTender::class)->assertForbidden();
    ($this->view)($package)->assertOk()->assertActionHidden('addendum')->assertActionHidden('publish')->assertActionHidden('cancel')->assertActionHidden('extend');
});

it('menyembunyikan menu, URL, dan peluang tender saat modul dimatikan', function () {
    $package = $this->market->tender();
    actingInAdmin(superAdmin());
    livewire(ManageModules::class)->mountAction('toggle', ['module' => 'tendering'])->assertMountedActionModalSee([$package->number, 'akan terhenti']);
    app(SetModuleState::class)->execute(superAdmin(), Module::Tendering, false);
    actingInAdmin($this->officer);
    expect(TenderResource::canAccess())->toBeFalse();
    $this->get(TenderResource::getUrl('index'))->assertNotFound();
    $this->get(TenderResource::getUrl('view', ['record' => $package]))->assertNotFound();
    livewire(ViewRequisition::class, ['record' => $package->requisitions()->sole()->id])->assertOk()->assertActionHidden('tender');
    actingInVendor($this->market->vendors[0]);
    livewire(ListOpportunities::class)->assertCanNotSeeTableRecords([$package]);
    livewire(ViewOpportunity::class, ['record' => $package->id])->assertNotFound();
});

it('membuat tender ulang dari layar setelah gagal', function () {
    $package = $this->market->tenderScored([['50', '50'], ['50', '50'], ['50', '50']]);
    app(FailPackage::class)->execute($this->officer, $package, SourcingStatus::Failed, 'Tidak lulus');
    actingInAdmin($this->officer);
    ($this->view)($package)->assertSee('Tidak lulus')->callAction('reissue')->assertHasNoActionErrors();
    $copy = SourcingPackage::query()->latest('id')->firstOrFail();
    ($this->view)($copy)->assertSee([$package->number, 'Belum dapat dipublikasikan']);
});
