<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Receiving\Enums\ReceiptStatus;
use App\Domain\Receiving\Models\Receipt;
use App\Filament\Admin\Resources\PurchaseOrders\Pages\ViewPurchaseOrder;
use App\Filament\Admin\Resources\Receipts\Pages\CreateReceipt;
use App\Filament\Admin\Resources\Receipts\Pages\EditReceipt;
use App\Filament\Admin\Resources\Receipts\Pages\ListReceipts;
use App\Filament\Admin\Resources\Receipts\Pages\ViewReceipt;
use App\Filament\Admin\Resources\Receipts\RelationManagers\FilesRelationManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Depot;
use Tests\Market;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Storage::fake('private');
    $this->market = new Market(1);
    $this->depot = new Depot($this->market);
    $this->order = $this->depot->order();
});

it('mencatat, memeriksa, dan mengesahkan lewat layar', function () {
    actingInAdmin($this->depot->warehouse);
    [$chair, $table] = $this->order->items()->get()->all();
    livewire(ViewPurchaseOrder::class, ['record' => $this->order->id])->assertActionVisible('receive');
    livewire(CreateReceipt::class, ['order' => $this->order->id])
        ->assertFormSet(["lines.{$chair->id}.quantity" => '10'])
        ->fillForm(["lines.{$chair->id}.quantity" => '-1', "lines.{$table->id}.quantity" => '0'])->call('create')->assertHasFormErrors(["lines.{$chair->id}.quantity"])
        ->fillForm(["lines.{$chair->id}.quantity" => '1,5', "lines.{$table->id}.quantity" => '0'])->call('create')->assertHasFormErrors(["lines.{$chair->id}.quantity"])
        ->fillForm(["lines.{$chair->id}.quantity" => '8', "lines.{$table->id}.quantity" => '0', 'delivery_note_number' => 'SJ-77'])->call('create')->assertHasNoFormErrors();
    $receipt = Receipt::query()->sole();
    livewire(EditReceipt::class, ['record' => $receipt->id])->assertFormSet(["lines.{$chair->id}.quantity" => '8'])->fillForm(["lines.{$chair->id}.quantity" => '9', "lines.{$table->id}.quantity" => '0'])->call('save')->assertHasNoFormErrors();
    $item = $receipt->items()->sole();

    livewire(FilesRelationManager::class, ['ownerRecord' => $receipt, 'pageClass' => ViewReceipt::class])
        ->callTableAction('upload', data: ['kind' => 'receipt_photo', 'file' => UploadedFile::fake()->image('foto.jpg')])->assertHasNoTableActionErrors()->assertSee('foto.jpg');

    livewire(ViewReceipt::class, ['record' => $receipt->id])
        ->callAction('inspect', ['items' => [$item->id => ['accepted' => '8', 'nonconformity' => null]]])->assertHasActionErrors(["items.{$item->id}.nonconformity"])
        ->setActionData(['items' => [$item->id => ['accepted' => '8', 'nonconformity' => 'Kaki patah']]])->callMountedAction()->assertHasNoActionErrors();
    livewire(ViewReceipt::class, ['record' => $receipt->id])->assertSee('Kaki patah')->callAction('post')->assertHasNoActionErrors();
    expect($receipt->refresh()->status)->toBe(ReceiptStatus::Posted)->and($this->order->refresh()->status)->toBe(OrderStatus::PartiallyReceived);

    livewire(ViewReceipt::class, ['record' => $receipt->id])->assertActionHidden('post')->assertActionVisible('minutes')
        ->callAction('return', ['item_id' => $item->id, 'quantity' => '2', 'returned_at' => now('Asia/Jakarta')->toDateString(), 'reason' => 'Cat terkelupas'])->assertHasNoActionErrors();
    livewire(ViewReceipt::class, ['record' => $receipt->id])->assertSee('Cat terkelupas')->callAction('cancel', ['reason' => 'Salah PO'])->assertHasNoActionErrors();
    livewire(ListReceipts::class)->assertCanSeeTableRecords([$receipt]);
    expect($this->order->refresh()->status)->toBe(OrderStatus::Acknowledged);
});

it('dibaca peran lain tanpa tombol aksi', function (RoleName $role) {
    $receipt = $this->depot->draft($this->order, ['1']);
    actingInAdmin(internalUser($role));
    $this->get("/admin/receipts/{$receipt->id}")->assertOk();
    $this->get("/admin/receipts/{$receipt->id}/edit")->assertForbidden();
    $this->get('/admin/receipts/create?order='.$this->order->id)->assertForbidden();
    livewire(ViewReceipt::class, ['record' => $receipt->id])->assertActionHidden('inspect')->assertActionHidden('cancel');
})->with([RoleName::Finance, RoleName::Auditor]);

it('menolak peran tanpa izin dan pembuat PO', function () {
    $receipt = $this->depot->draft($this->order, ['1']);
    actingInAdmin(internalUser(RoleName::Requester));
    $this->get('/admin/receipts')->assertForbidden();
    $this->get("/admin/receipts/{$receipt->id}")->assertForbidden();

    $this->market->office->officer->assignRole(RoleName::Warehouse->value);
    actingInAdmin($this->market->office->officer->refresh());
    livewire(CreateReceipt::class, ['order' => $this->order->id])->assertForbidden();
    livewire(ViewReceipt::class, ['record' => $receipt->id])->assertActionHidden('inspect')->assertActionHidden('cancel');
});

it('vendor hanya melihat penerimaan yang sudah disahkan di halaman PO', function () {
    $posted = $this->depot->posted($this->order, ['5'], ['4']);
    $draft = $this->depot->draft($this->order, ['2']);
    actingInVendor($this->depot->vendor);
    $this->get("/vendor/orders/{$this->order->id}")->assertOk()->assertSee($posted->number)->assertSee('4 Buah baik')->assertSee('1 ditolak (Rusak)')->assertDontSee($draft->number);
});
