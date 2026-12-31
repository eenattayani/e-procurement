<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Filament\Admin\Pages\PayablesAgingReport;
use App\Filament\Admin\Resources\Approvals\Pages\ViewApproval;
use App\Filament\Admin\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Admin\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Admin\Resources\PurchaseOrders\Pages\ViewPurchaseOrder;
use App\Filament\Vendor\Resources\Invoices\Pages\CreateInvoice;
use App\Filament\Vendor\Resources\Invoices\Pages\EditInvoice;
use App\Filament\Vendor\Resources\Invoices\Pages\ViewInvoice as VendorViewInvoice;
use App\Filament\Vendor\Resources\Orders\Pages\ViewOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Billing;
use Tests\Depot;
use Tests\Market;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Storage::fake('private');
    $this->market = new Market(1);
    $this->depot = new Depot($this->market);
    $this->billing = new Billing($this->depot);
    $this->order = $this->depot->order(['tax_id' => Billing::tax()->id]);
    $this->depot->posted($this->order, ['6', '4']);
});

it('vendor membuat, memperbaiki, dan mengajukan invoice', function () {
    actingInVendor($this->billing->vendor);
    [$chair, $table] = $this->order->items()->get()->all();
    $lines = fn (string $quantity): array => ["lines.{$chair->id}.quantity" => $quantity, "lines.{$chair->id}.unit_price" => '500.000', "lines.{$table->id}.quantity" => '0', "lines.{$table->id}.unit_price" => '1.000.000'];
    livewire(ViewOrder::class, ['record' => $this->order->id])->assertActionVisible('invoice');
    livewire(CreateInvoice::class, ['order' => $this->order->id])->assertFormSet(["lines.{$chair->id}.quantity" => '6'])
        ->fillForm([...$lines('11'), 'vendor_invoice_number' => 'V-001'])->call('create')->assertHasFormErrors(["lines.{$chair->id}.quantity"])
        ->fillForm([...$lines('5'), 'vendor_invoice_number' => 'V-001', 'file' => pdfUpload('tagihan.pdf')])->call('create')->assertHasNoFormErrors();
    $invoice = Invoice::query()->sole();
    livewire(VendorViewInvoice::class, ['record' => $invoice->id])->assertSee('tagihan.pdf')->callAction('submit');
    expect($invoice->refresh()->status)->toBe(InvoiceStatus::Draft);

    livewire(EditInvoice::class, ['record' => $invoice->id])->assertFormSet(['vendor_invoice_number' => 'V-001', "lines.{$chair->id}.quantity" => '5'])
        ->fillForm([...$lines('6'), 'tax_invoice_number' => '010-1', 'tax_file' => pdfUpload('faktur.pdf')])->call('save')->assertHasNoFormErrors();
    livewire(VendorViewInvoice::class, ['record' => $invoice->id])->callAction('submit')->assertHasNoActionErrors();
    expect($invoice->refresh()->status)->toBe(InvoiceStatus::Submitted)->and($invoice->total)->toBe('3330000.00');
    $this->get("/vendor/invoices/{$invoice->id}/edit")->assertForbidden();
    livewire(ViewOrder::class, ['record' => $this->order->id])->assertSee('V-001');
});

it('Finance memeriksa, menyetujui, dan membayar lewat layar', function () {
    $this->billing->verifiedBank();
    $invoice = $this->billing->submitted($this->order, ['7', '4']);
    actingInAdmin($this->billing->finance);
    $view = fn () => livewire(ViewInvoice::class, ['record' => $invoice->id]);
    livewire(ListInvoices::class)->assertCanSeeTableRecords([$invoice]);
    $view()->assertActionHidden('submit')->assertActionHidden('pay')->callAction('match')->assertHasNoActionErrors();
    $view()->assertSee('Jumlah lebih 1 dari yang dapat ditagih (6)')->callAction('submit', ['reason' => ''])->assertHasActionErrors(['reason' => 'required'])
        ->setActionData(['reason' => 'Sisa datang besok'])->callMountedAction()->assertHasNoActionErrors();
    $view()->assertActionVisible('approve')->assertActionHidden('return')->callAction('approve')->assertHasNoActionErrors();

    actingInAdmin($this->market->office->manager);
    livewire(ViewApproval::class, ['record' => $invoice->pendingApproval()->id])->assertSee('Sisa datang besok')->assertSee('Jumlah lebih 1')->callAction('approve')->assertHasNoActionErrors();

    actingInAdmin($this->billing->finance);
    livewire(PayablesAgingReport::class)->assertCanSeeTableRecords([$invoice])->filterTable('bucket', 'd30')->assertCanNotSeeTableRecords([$invoice]);
    $view()->callAction('pay', ['amount' => '99.000.000', 'reference' => 'TRF-9', 'file' => pdfUpload()])->assertHasActionErrors(['amount'])
        ->setActionData(['amount' => '1.000.000', 'reference' => 'TRF-9'])->callMountedAction()->assertHasNoActionErrors();
    $view()->assertSee('TRF-9');
    expect($invoice->refresh()->status)->toBe(InvoiceStatus::PartiallyPaid);
});

it('vendor melihat status bayar tanpa catatan internal', function () {
    $this->billing->verifiedBank();
    $invoice = $this->billing->submitted($this->order, ['7', '4']);
    $this->billing->matched($invoice);
    actingInVendor($this->billing->vendor);
    $this->get("/vendor/invoices/{$invoice->id}")->assertOk()->assertSee('Sedang diperiksa')->assertDontSee('Tidak cocok')->assertDontSee('Jumlah lebih');
    $invoice = $this->billing->approved($invoice, ['reason' => 'Catatan internal Finance']);
    $this->billing->pay($invoice, '1000000', ['reference' => 'TRF-88']);
    $this->get("/vendor/invoices/{$invoice->id}")->assertOk()->assertSee('TRF-88')->assertSee('Dibayar sebagian')->assertDontSee('Catatan internal Finance')->assertDontSee('bukti.pdf');
});

it('menutup PO lewat layar', function () {
    $this->billing->approved($this->billing->submitted($this->order, ['6', '4']));
    actingInAdmin($this->market->office->officer);
    livewire(ViewPurchaseOrder::class, ['record' => $this->order->id])->callAction('close', ['reason' => 'Vendor tidak sanggup'])->assertHasNoActionErrors();
    expect($this->order->refresh()->status)->toBe(OrderStatus::Closed);
});

it('dibatasi menurut izin', function () {
    $invoice = $this->billing->submitted($this->order, ['1']);
    actingInAdmin(internalUser(RoleName::Auditor));
    $this->get('/admin/payables-aging')->assertOk();
    livewire(ViewInvoice::class, ['record' => $invoice->id])->assertOk()->assertActionHidden('match')->assertActionHidden('refuse');
});

it('menolak peran tanpa izin', function () {
    $invoice = $this->billing->submitted($this->order, ['1']);
    actingInAdmin($this->depot->warehouse);
    $this->get('/admin/invoices')->assertForbidden();
    $this->get("/admin/invoices/{$invoice->id}")->assertForbidden();
    $this->get('/admin/payables-aging')->assertForbidden();
});

it('daftar invoice tidak menambah query per baris', function () {
    actingInAdmin($this->billing->finance);
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        livewire(ListInvoices::class);
        livewire(PayablesAgingReport::class);

        return count(DB::getQueryLog());
    };
    $this->billing->approved($this->billing->submitted($this->order, ['1']));
    $count();
    $before = $count();
    $this->billing->approved($this->billing->submitted($this->order, ['1']));
    $this->billing->approved($this->billing->submitted($this->order, ['1']));
    expect($count())->toBe($before);
});
