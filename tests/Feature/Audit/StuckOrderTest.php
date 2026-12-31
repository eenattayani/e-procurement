<?php

use App\Domain\Ordering\Actions\CancelPurchaseOrder;
use App\Domain\Ordering\Actions\ClosePurchaseOrder;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Receiving\Actions\ReturnReceivedItem;
use App\Domain\Receiving\Models\Receipt;
use App\Filament\Admin\Resources\PurchaseOrders\Pages\ViewPurchaseOrder;
use App\Support\Exceptions\BusinessRuleException;
use Illuminate\Support\Facades\Storage;
use Tests\Depot;
use Tests\Market;

use function Pest\Livewire\livewire;

/** AUDIT A-01. PO yang barangnya ditolak atau diretur seluruhnya harus dapat diakhiri, dan komitmen anggarannya dilepas. */
beforeEach(function () {
    Storage::fake('private');
    $this->market = new Market(1);
    $this->depot = new Depot($this->market);
    $this->officer = $this->market->office->officer;
    $this->order = $this->depot->order();
});

function returnEverything(Depot $depot, Receipt $receipt): void
{
    foreach ($receipt->items()->get() as $item) {
        app(ReturnReceivedItem::class)->execute($depot->warehouse, $item, ['quantity' => $item->kept(), 'reason' => 'Rusak', 'returned_at' => now('Asia/Jakarta')->toDateString()]);
    }
}

dataset('tanpa barang tersisa', [
    'semua ditolak saat pemeriksaan' => [fn (Depot $depot, PurchaseOrder $order) => $depot->posted($order, accepted: ['0', '0'])],
    'semua diretur setelah diterima' => [fn (Depot $depot, PurchaseOrder $order) => returnEverything($depot, $depot->posted($order))],
]);

it('menutup PO yang semua barangnya ditolak atau diretur dan melepas komitmennya', function (Closure $receive) {
    $receive($this->depot, $this->order);
    expect($this->order->refresh()->status)->toBe(OrderStatus::Acknowledged)->and($this->market->budget->refresh()->committed)->toBe('9000000.00');

    // Pembatalan penuh tetap dilarang karena sudah ada penerimaan (PRD M10).
    expect(fn () => app(CancelPurchaseOrder::class)->execute($this->officer, $this->order, 'x'))->toThrow(BusinessRuleException::class);

    actingInAdmin($this->officer);
    livewire(ViewPurchaseOrder::class, ['record' => $this->order->id])->assertActionVisible('close')->callAction('close', ['reason' => 'Vendor gagal memenuhi'])->assertHasNoActionErrors();

    expect($this->order->refresh()->status)->toBe(OrderStatus::Closed)->and($this->market->budget->refresh()->committed)->toBe('0.00');
    $this->artisan('budget:reconcile')->assertSuccessful();
})->with('tanpa barang tersisa');

it('tidak menutup PO terkonfirmasi yang belum memiliki penerimaan, dan mengarahkan ke pembatalan', function () {
    expect(fn () => app(ClosePurchaseOrder::class)->execute($this->officer, $this->order, 'x'))->toThrow(BusinessRuleException::class);
    actingInAdmin($this->officer);
    livewire(ViewPurchaseOrder::class, ['record' => $this->order->id])->assertActionHidden('close');
    expect(app(CancelPurchaseOrder::class)->execute($this->officer, $this->order, 'Tidak jadi')->status)->toBe(OrderStatus::Cancelled);
});

it('tidak menutup PO selama penerimaannya masih dicatat', function () {
    $this->depot->draft($this->order);
    expect(fn () => app(ClosePurchaseOrder::class)->execute($this->officer, $this->order, 'x'))->toThrow(BusinessRuleException::class);
    expect($this->order->refresh()->status)->toBe(OrderStatus::Acknowledged);
});
