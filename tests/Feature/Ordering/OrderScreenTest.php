<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Budget\Models\Budget;
use App\Domain\Ordering\Actions\AcknowledgePurchaseOrder;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\DirectQuote;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Filament\Admin\Resources\Approvals\Pages\ViewApproval;
use App\Filament\Admin\Resources\PurchaseOrders\Pages\CreatePurchaseOrder;
use App\Filament\Admin\Resources\PurchaseOrders\Pages\EditPurchaseOrder;
use App\Filament\Admin\Resources\PurchaseOrders\Pages\ListPurchaseOrders;
use App\Filament\Admin\Resources\PurchaseOrders\Pages\ViewPurchaseOrder;
use App\Filament\Admin\Resources\Requisitions\Pages\ViewRequisition;
use App\Filament\Admin\Resources\Requisitions\RelationManagers\DirectQuotesRelationManager;
use App\Filament\Admin\Resources\Sourcing\Pages\ViewPackage;
use Tests\Market;

use function Pest\Livewire\livewire;

beforeEach(fn () => $this->market = new Market);

it('menjalankan PO pemenang dari layar sampai revisi dan batal', function () {
    $award = $this->market->awarded();
    [$laptop, $printer] = $award->items->all();
    $terms = $this->market->orderData($award)['payment_term_id'];
    actingInAdmin($this->market->office->officer);

    livewire(CreatePurchaseOrder::class, ['award' => $award->id])->assertSee('Rp4.500.000')
        ->set("data.lines.{$laptop->id}.quantity", '11')->call('create')->assertHasFormErrors(["lines.{$laptop->id}.quantity"])
        ->set("data.lines.{$laptop->id}.quantity", '6')->set("data.lines.{$printer->id}.quantity", '0')->call('create')->assertHasNoFormErrors();
    $order = PurchaseOrder::query()->sole();
    expect($order->total)->toBe('27000000.00');

    livewire(ViewPurchaseOrder::class, ['record' => $order->id])->assertSee('Belum dapat diajukan')->callAction('submit')->assertNotified('Tidak dapat diproses');
    livewire(EditPurchaseOrder::class, ['record' => $order->id])->assertFormSet(["lines.{$laptop->id}.quantity" => '6', "lines.{$printer->id}.quantity" => '0'])
        ->fillForm(['payment_term_id' => $terms, 'delivery_at' => now()->addDays(20)->toDateString(), 'delivery_address' => 'Gudang utama'])->call('save')->assertHasNoFormErrors();
    livewire(ViewPurchaseOrder::class, ['record' => $order->id])->assertSee('Siap diajukan')->assertActionHidden('send')->callAction('submit')->assertHasNoActionErrors();
    expect($order->refresh()->status)->toBe(OrderStatus::PendingApproval);

    actingInAdmin($this->market->office->manager);
    livewire(ViewApproval::class, ['record' => ApprovalRequest::query()->latest('id')->firstOrFail()->id])->assertSee(['Laptop', 'Buka dokumen'])->callAction('approve')->assertHasNoActionErrors();
    $this->market->approve($order);
    actingInAdmin($this->market->office->officer);
    livewire(ViewPurchaseOrder::class, ['record' => $order->id])->callAction('send')->assertHasNoActionErrors();
    app(AcknowledgePurchaseOrder::class)->execute($this->market->vendors[1], $order->refresh(), 'Siap kirim');
    livewire(ViewPurchaseOrder::class, ['record' => $order->id])->assertSee(['Siap kirim', 'Versi yang disetujui'])->callAction('revise', ['reason' => 'Jumlah berubah'])->assertHasNoActionErrors();
    livewire(ViewPurchaseOrder::class, ['record' => $order->id])->assertSee(['Sedang direvisi', 'Jumlah berubah'])->callAction('cancel', ['reason' => 'Tidak jadi'])->assertHasNoActionErrors();
    expect($order->refresh()->only(['status', 'version']))->toBe(['status' => OrderStatus::Cancelled, 'version' => 2])->and(Budget::query()->findOrFail($this->market->budget->id)->committed)->toBe('0.00');
    livewire(ViewPurchaseOrder::class, ['record' => $order->id])->assertSee('Tidak jadi')->assertActionHidden('revise')->assertActionHidden('cancel')->assertActionHidden('edit');
});

it('mencatat penawaran dan membuat PO pembelian langsung dari halaman PR', function () {
    $requisition = $this->market->requisition([['Toner', '4', '2000000']]);
    $line = $requisition->items()->sole();
    actingInAdmin($this->market->office->officer);
    $quotes = livewire(DirectQuotesRelationManager::class, ['ownerRecord' => $requisition, 'pageClass' => ViewRequisition::class]);

    foreach ([0, 1, 2] as $vendor) {
        $quotes->callTableAction('record', data: ['vendor_id' => $this->market->vendors[$vendor]->vendor_id, 'amount' => '7.500.000', 'quoted_at' => now()->toDateString(), 'file' => pdfUpload()])->assertHasNoTableActionErrors();
    }
    expect(DirectQuote::query()->where('amount', '7500000')->count())->toBe(3);

    livewire(ViewRequisition::class, ['record' => $requisition->id])->assertActionVisible('order')->assertActionHidden('source');
    livewire(CreatePurchaseOrder::class, ['requisition' => $requisition->id])
        ->fillForm(['vendor_id' => $this->market->vendors[0]->vendor_id])->set("data.lines.{$line->id}.unit_price", '1.875.000')->call('create')->assertHasNoFormErrors();
    $order = PurchaseOrder::query()->sole();
    expect($order->only(['vendor_id', 'total']))->toBe(['vendor_id' => $this->market->vendors[0]->vendor_id, 'total' => '7500000.00']);
    livewire(ViewPurchaseOrder::class, ['record' => $order->id])->assertSee(['Pembelian langsung', 'Penawaran yang dicatat', 'berkas.pdf']);
    actingInAdmin($this->market->office->requester);
    livewire(ViewRequisition::class, ['record' => $requisition->id])->assertSee($order->number)->assertDontSee('purchase-orders/')->assertActionHidden('order');
});

it('menyembunyikan tombol buat PO setelah semua jumlah dipesan', function () {
    $award = $this->market->awarded();
    actingInAdmin($this->market->office->officer);
    $page = fn () => livewire(ViewPackage::class, ['record' => $award->package_id]);
    $this->market->order($award, ['6', '4']);
    $page()->assertActionVisible("order{$award->id}");
    $this->market->order($award, ['4', '0']);
    $page()->assertActionDoesNotExist("order{$award->id}");
});

it('menolak sumber PO yang tidak sah', function () {
    $package = $this->market->propose($this->market->evaluated());
    $requisition = $this->market->requisition();
    actingInAdmin($this->market->office->officer);
    foreach ([['award' => $package->awards()->sole()->id], ['requisition' => $requisition->id], []] as $source) {
        livewire(CreatePurchaseOrder::class, $source)->assertNotFound();
    }
});

it('membatasi layar PO menurut izin', function () {
    $order = $this->market->order($this->market->awarded());
    $other = $this->market->order($this->market->awarded());

    foreach ([RoleName::Finance, RoleName::Warehouse, RoleName::Auditor] as $role) {
        actingInAdmin(internalUser($role));
        livewire(ListPurchaseOrders::class)->assertCanSeeTableRecords([$order, $other]);
        livewire(ViewPurchaseOrder::class, ['record' => $order->id])->assertActionHidden('submit')->assertActionHidden('edit')->assertActionHidden('cancel')->assertActionHidden('revise')->assertActionHidden('approve');
        livewire(EditPurchaseOrder::class, ['record' => $order->id])->assertForbidden();
        livewire(CreatePurchaseOrder::class, ['award' => $order->award_id])->assertForbidden();
    }

    foreach ([$this->market->office->requester, $this->market->evaluator, superAdmin()] as $user) {
        actingInAdmin($user);
        livewire(ListPurchaseOrders::class)->assertForbidden();
        livewire(ViewPurchaseOrder::class, ['record' => $order->id])->assertForbidden();
    }
});
