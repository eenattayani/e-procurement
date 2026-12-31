<?php

use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Performance\Actions\CreateVendorEvaluations;
use App\Domain\Performance\Enums\EvaluationStatus;
use App\Domain\Performance\EvaluationPeriod;
use App\Domain\Requisition\Enums\ProcurementMethod;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Filament\Admin\Resources\VendorEvaluations\VendorEvaluationResource;
use App\Support\Exceptions\ModuleDisabledException;
use App\Support\Modules\Module;
use App\Support\Modules\Modules;
use App\Support\Modules\SetModuleState;
use Tests\Integration;
use Tests\Journey;
use Tests\Market;

/** PRD 9.4 butir 2. PR bernilai besar dipilih agar jalur pengganti E-Tendering (RFQ) ikut teruji. */
it('menjalankan alur PR sampai pembayaran dan penilaian vendor', function (?Module $module) {
    $market = new Market(3);
    $api = new Integration($market->office->finance);

    if ($module !== null) {
        app(SetModuleState::class)->execute(superAdmin(), $module, false);
        expect(app(Modules::class)->isEnabled($module))->toBeFalse();
    }

    $journey = new Journey($market);
    $order = $journey->invoice->purchaseOrder;

    expect($journey->method)->toBe($module === Module::Tendering ? ProcurementMethod::Rfq : ProcurementMethod::Tender)
        ->and($journey->invoice->status)->toBe(InvoiceStatus::Paid)->and($order->status)->toBe(OrderStatus::Closed)
        ->and($order->items()->firstOrFail()->allocations()->firstOrFail()->requisitionItem->requisition->status)->toBe(RequisitionStatus::Ordered);
    $this->artisan('budget:reconcile')->assertSuccessful();

    // Hasil alurnya terbaca lewat API, kecuali modulnya yang dimatikan.
    $response = $api->get("invoices/{$journey->invoice->id}");
    $module === Module::RestApi ? $response->assertNotFound() : $response->assertOk()->assertJsonPath('data.status', 'paid');
    $api->get('contracts')->assertStatus(in_array($module, [Module::RestApi, Module::Contract], true) ? 404 : 200);

    if ($module === Module::VendorPerformance) {
        expect(fn () => app(CreateVendorEvaluations::class)->execute($market->office->officer, ['period' => array_key_first(EvaluationPeriod::options())]))->toThrow(ModuleDisabledException::class);
        actingInAdmin($market->office->officer);
        $this->get(VendorEvaluationResource::getUrl())->assertNotFound();
    } else {
        expect($journey->evaluation()->status)->toBe(EvaluationStatus::Final);
    }
})->with([
    'semua modul aktif' => [null], 'tanpa Perencanaan' => [Module::Planning], 'tanpa E-Tendering' => [Module::Tendering], 'tanpa Kontrak' => [Module::Contract], 'tanpa Kinerja Vendor' => [Module::VendorPerformance], 'tanpa REST API' => [Module::RestApi],
]);
