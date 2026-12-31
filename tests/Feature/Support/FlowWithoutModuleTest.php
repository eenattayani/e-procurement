<?php

use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Ordering\Actions\AcknowledgePurchaseOrder;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Requisition\Enums\ProcurementMethod;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Support\Modules\Module;
use App\Support\Modules\Modules;
use App\Support\Modules\SetModuleState;
use Illuminate\Support\Facades\Storage;
use Tests\Billing;
use Tests\Depot;
use Tests\Market;

/** PRD 9.4 butir 2. PR bernilai besar dipilih agar jalur pengganti E-Tendering (RFQ) ikut teruji. */
it('menjalankan alur PR sampai pembayaran', function (?Module $module) {
    Storage::fake('private');
    $market = new Market(3);

    if ($module !== null) {
        app(SetModuleState::class)->execute(superAdmin(), $module, false);
        expect(app(Modules::class)->isEnabled($module))->toBeFalse();
    }

    $isTender = $module !== Module::Tendering;

    if ($isTender) {
        $award = $market->tenderCompleted()->awards()->sole();
        $this->travelBack();
    } else {
        $requisition = $market->largeRequisition();
        expect($requisition->method)->toBe(ProcurementMethod::Rfq);
        $award = $market->awarded(requisition: $requisition);
        $this->travelBack();
    }

    $depot = new Depot($market);
    $depot->vendor = $award->vendor->users()->firstOrFail();
    $billing = new Billing($depot);
    $order = app(AcknowledgePurchaseOrder::class)->execute($depot->vendor, $market->sentOrder($market->order($award)))->refresh();
    $depot->posted($order, $order->items()->pluck('quantity')->all());
    $billing->verifiedBank();
    $invoice = $billing->approved($billing->submitted($order, $order->items()->pluck('quantity')->all()));
    $billing->pay($invoice, $invoice->payable);

    expect($invoice->refresh()->status)->toBe(InvoiceStatus::Paid)->and($order->refresh()->status)->toBe(OrderStatus::Closed)
        ->and($order->items()->firstOrFail()->allocations()->firstOrFail()->requisitionItem->requisition->status)->toBe(RequisitionStatus::Ordered);
    $this->artisan('budget:reconcile')->assertSuccessful();
})->with([
    'semua modul aktif' => [null], 'tanpa Perencanaan' => [Module::Planning], 'tanpa E-Tendering' => [Module::Tendering], 'tanpa Kontrak' => [Module::Contract], 'tanpa Kinerja Vendor' => [Module::VendorPerformance], 'tanpa REST API' => [Module::RestApi],
]);
