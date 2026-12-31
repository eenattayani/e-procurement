<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Invoicing\Actions\SubmitInvoice;
use App\Filament\Admin\Resources\Vendors\Pages\ViewVendor;
use App\Filament\Admin\Resources\Vendors\RelationManagers\ContractsRelationManager;
use App\Filament\Admin\Resources\Vendors\RelationManagers\InvoicesRelationManager;
use App\Filament\Admin\Resources\Vendors\RelationManagers\ParticipationsRelationManager;
use App\Filament\Admin\Resources\Vendors\RelationManagers\PurchaseOrdersRelationManager;
use App\Support\Modules\Module;
use App\Support\Modules\SetModuleState;
use Illuminate\Support\Facades\Storage;
use Tests\Agreement;
use Tests\Billing;
use Tests\Depot;
use Tests\Market;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Storage::fake('private');
    $this->market = new Market;
    $this->vendor = $this->market->vendors[0]->vendor;
});

function historyOf(string $manager, $vendor)
{
    return livewire($manager, ['ownerRecord' => $vendor, 'pageClass' => ViewVendor::class]);
}

it('menampilkan PO, kontrak, dan invoice vendor itu saja', function () {
    $depot = new Depot($this->market);
    $billing = new Billing($depot);
    $order = $depot->order();
    $depot->posted($order);
    $draft = $billing->draft($order, ['1', '0']);
    $contract = (new Agreement($this->market))->active(['vendor_id' => $this->vendor->id]);
    $foreign = (new Agreement($this->market))->active();
    actingInAdmin($this->market->office->officer);

    historyOf(PurchaseOrdersRelationManager::class, $this->vendor)->assertCanSeeTableRecords([$order]);
    historyOf(PurchaseOrdersRelationManager::class, $this->market->vendors[1]->vendor)->assertCanNotSeeTableRecords([$order]);
    historyOf(ContractsRelationManager::class, $this->vendor)->assertCanSeeTableRecords([$contract])->assertCanNotSeeTableRecords([$foreign]);
    // Draft vendor tidak terlihat petugas.
    historyOf(InvoicesRelationManager::class, $this->vendor)->assertCanNotSeeTableRecords([$draft]);
    app(SubmitInvoice::class)->execute($billing->vendor, $draft);
    historyOf(InvoicesRelationManager::class, $this->vendor)->assertCanSeeTableRecords([$draft]);
});

it('menampilkan keikutsertaan tanpa membocorkan siapa yang sudah menawar', function () {
    $package = $this->market->published();
    $this->market->bid($package, 0, ['5000000', '2000000']);
    actingInAdmin($this->market->office->officer);

    $submitted = historyOf(ParticipationsRelationManager::class, $this->vendor)->assertSee($package->number)->assertDontSee('Menang')->assertDontSee('5.000.000')->instance()->getTable()->getRecords()->first();
    $silent = historyOf(ParticipationsRelationManager::class, $this->market->vendors[1]->vendor)->instance()->getTable()->getRecords()->first();
    $visible = fn ($record): array => collect($record->getAttributes())->only(['package_id', 'status', 'won'])->all();
    expect($visible($submitted))->toBe($visible($silent));
});

it('menandai pemenang setelah disetujui', function () {
    $this->market->awarded();
    actingInAdmin($this->market->office->officer);

    historyOf(ParticipationsRelationManager::class, $this->market->vendors[1]->vendor)->assertSee('Menang');
    historyOf(ParticipationsRelationManager::class, $this->vendor)->assertDontSee('Menang');
});

it('menyembunyikan riwayat dari peran tanpa izin dan saat modul mati', function () {
    $sees = fn (string $manager): bool => $manager::canViewForRecord($this->vendor, ViewVendor::class);

    // Super admin melihat vendor, tetapi tidak melihat transaksi.
    actingInAdmin(superAdmin());
    expect([$sees(PurchaseOrdersRelationManager::class), $sees(ContractsRelationManager::class), $sees(InvoicesRelationManager::class), $sees(ParticipationsRelationManager::class)])->toBe([false, false, false, false]);

    actingInAdmin(internalUser(RoleName::Legal));
    expect([$sees(PurchaseOrdersRelationManager::class), $sees(ContractsRelationManager::class)])->toBe([false, true]);

    app(SetModuleState::class)->execute(superAdmin(), Module::Contract, false);
    expect($sees(ContractsRelationManager::class))->toBeFalse();
});

it('membatasi panitia pada paket yang ditugaskan', function () {
    $package = $this->market->published();
    actingInAdmin($this->market->evaluator);
    historyOf(ParticipationsRelationManager::class, $this->vendor)->assertSee($package->number);

    actingInAdmin(internalUser(RoleName::TenderCommittee));
    historyOf(ParticipationsRelationManager::class, $this->vendor)->assertDontSee($package->number);
});
