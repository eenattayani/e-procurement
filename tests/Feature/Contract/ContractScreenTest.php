<?php

use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Models\Contract;
use App\Filament\Admin\Pages\ManageModules;
use App\Filament\Admin\Resources\Approvals\Pages\ViewApproval;
use App\Filament\Admin\Resources\Contracts\ContractResource;
use App\Filament\Admin\Resources\Contracts\Pages\CreateContract;
use App\Filament\Admin\Resources\Contracts\Pages\EditContract;
use App\Filament\Admin\Resources\Contracts\Pages\ListContracts;
use App\Filament\Admin\Resources\Contracts\Pages\ViewContract;
use App\Filament\Admin\Resources\Contracts\RelationManagers\DocumentsRelationManager;
use App\Filament\Admin\Resources\PurchaseOrders\Pages\CreatePurchaseOrder;
use App\Filament\Vendor\Resources\Contracts\ContractResource as VendorContractResource;
use App\Filament\Vendor\Resources\Contracts\Pages\ListContracts as VendorListContracts;
use App\Support\Modules\Module;
use App\Support\Modules\SetModuleState;
use Illuminate\Support\Facades\Storage;
use Tests\Agreement;
use Tests\Market;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Storage::fake('private');
    $this->market = new Market;
    $this->deal = new Agreement($this->market);
});

it('menyusun, mengajukan, menyetujui, dan membuat PO dari layar', function () {
    $award = $this->market->awarded();
    // Livewire menghapus berkas sementara yang berumur lebih dari 24 jam, jadi waktunya dikembalikan sebelum mengunggah.
    test()->travelBack();
    actingInAdmin($this->deal->legal);
    livewire(CreateContract::class)->fillForm([
        'award_id' => $award->id, 'title' => 'Pengadaan laptop', 'value' => '55000000', 'starts_at' => now()->toDateString(), 'ends_at' => now()->addYear()->toDateString(),
        'terms' => [['name' => 'Uang muka', 'percentage' => '30,5'], ['name' => 'Akhir', 'percentage' => '69,5']], 'obligations' => [['description' => 'Garansi satu tahun', 'due_at' => null]],
    ])->call('create')->assertHasNoFormErrors();
    $contract = Contract::query()->sole();
    expect($contract->terms()->pluck('percentage')->all())->toBe(['30.5000', '69.5000']);

    livewire(ViewContract::class, ['record' => $contract->id])->assertSee('Unggah dokumen kontrak')->assertSee('Garansi satu tahun');
    livewire(DocumentsRelationManager::class, ['ownerRecord' => $contract, 'pageClass' => ViewContract::class])->callTableAction('upload', data: ['file' => pdfUpload('kontrak.pdf')])->assertHasNoTableActionErrors()->assertSee('kontrak.pdf');
    livewire(EditContract::class, ['record' => $contract->id])->assertSchemaStateSet(['title' => 'Pengadaan laptop'])->fillForm(['title' => 'Laptop kantor'])->call('save')->assertHasNoFormErrors();
    livewire(ViewContract::class, ['record' => $contract->id])->callAction('submit')->assertNotified('Kontrak diajukan');

    // Management membaca isi dan dokumennya dari halaman persetujuan.
    actingInAdmin($this->deal->reviewer);
    livewire(ViewContract::class, ['record' => $contract->id])->callAction('approve')->assertHasNoActionErrors();
    actingInAdmin($this->market->office->management);
    $request = $contract->approvalRequests()->sole();
    livewire(ViewApproval::class, ['record' => $request->id])->assertSee('Uang muka')->assertSee('kontrak.pdf')->callAction('approve');
    expect($contract->refresh()->status)->toBe(ContractStatus::Active);

    actingInAdmin($this->market->office->officer);
    livewire(ViewContract::class, ['record' => $contract->id])->assertActionVisible('order')->assertActionHidden('terminate');
    livewire(CreatePurchaseOrder::class, ['award' => $award->id])->assertSchemaStateSet(['contract_id' => $contract->id])
        ->fillForm(['delivery_at' => now()->addWeek()->toDateString()])->call('create')->assertHasNoFormErrors();
    livewire(ViewContract::class, ['record' => $contract->id])->assertSee('Rp52.600.000')->assertSee('Rp2.400.000');
});

it('mengajukan addendum, menandai kewajiban, dan menghentikan dari layar', function () {
    $contract = $this->deal->active(['obligations' => [['description' => 'Pelatihan', 'due_at' => null]]]);
    actingInAdmin($this->deal->legal);
    $page = fn () => livewire(ViewContract::class, ['record' => $contract->id]);
    $page()->callAction('amend', ['direction' => 'subtract', 'amount' => '1.000.000', 'new_ends_at' => null, 'reason' => 'Volume turun', 'file' => pdfUpload('addendum.pdf')])->assertHasNoActionErrors();
    expect($contract->amendments()->sole()->value_change)->toBe('-1000000.00');
    $page()->assertSee('addendum.pdf')->assertActionHidden('amend');
    $page()->callAction('obligation', ['obligation_id' => $contract->obligations()->sole()->id])->assertHasNoActionErrors();
    $page()->callAction('guarantee', ['issuer' => 'Bank Contoh', 'number' => 'JP-9', 'amount' => '2.000.000', 'valid_until' => now()->addYear()->toDateString()])->assertHasNoActionErrors();
    $page()->callAction('settle', ['guarantee_id' => $contract->guarantees()->sole()->id, 'status' => 'returned'])->assertHasNoActionErrors()->assertNotified('Jaminan diperbarui');
    $page()->callAction('terminate', ['reason' => 'Wanprestasi'])->assertHasNoActionErrors();
    $page()->assertSee('Wanprestasi')->assertActionHidden('terminate');
});

it('membatasi kontrak di portal vendor pada miliknya yang sudah berlaku', function () {
    $own = $this->deal->active(['title' => 'Kontrak sendiri']);
    $draft = $this->deal->draft(['title' => 'Masih draft']);
    $other = $this->deal->active(['title' => 'Milik lain', 'vendor_id' => $this->market->vendors[0]->vendor_id]);
    actingInVendor($this->market->vendors[1]);
    livewire(VendorListContracts::class)->assertCanSeeTableRecords([$own])->assertCanNotSeeTableRecords([$draft, $other]);
    $this->get(VendorContractResource::getUrl('view', ['record' => $own]))->assertOk()->assertSee('kontrak.pdf');
    $this->get(VendorContractResource::getUrl('view', ['record' => $draft]))->assertNotFound();
    $this->get(VendorContractResource::getUrl('view', ['record' => $other]))->assertNotFound();
    $this->get($own->attachments()->sole()->url())->assertOk();
    $this->get($other->attachments()->sole()->url())->assertNotFound();
});

it('menolak layar tanpa izin dan saat modul mati', function () {
    $contract = $this->deal->active();
    actingInAdmin($this->market->office->requester);
    $this->get(ContractResource::getUrl())->assertForbidden();
    actingInAdmin(superAdmin());
    livewire(ManageModules::class)->mountAction('toggle', ['module' => 'contract'])->assertMountedActionModalSee((string) $contract->number);
});

it('menghilang dari kedua panel saat modul mati', function () {
    $contract = $this->deal->active();
    app(SetModuleState::class)->execute(superAdmin(), Module::Contract, false);
    actingInAdmin($this->deal->legal);
    $this->get(ContractResource::getUrl())->assertNotFound();
    actingInVendor($this->market->vendors[1]);
    $this->get(VendorContractResource::getUrl('view', ['record' => $contract]))->assertNotFound();
});

it('tidak menjalankan query per baris di daftar kontrak', function () {
    foreach (range(1, 4) as $number) {
        $this->deal->draft(['title' => "Kontrak {$number}"]);
    }
    actingInAdmin($this->deal->legal);
    DB::enableQueryLog();
    livewire(ListContracts::class)->assertSee('Kontrak 4');
    expect(collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'from `vendors`'))->count())->toBeLessThanOrEqual(1);
});
