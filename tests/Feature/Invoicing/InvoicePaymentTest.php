<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Budget\BudgetLedger;
use App\Domain\Invoicing\Actions\RecordInvoicePayment;
use App\Domain\Invoicing\Actions\SubmitInvoiceApproval;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Invoicing\PayablesAging;
use App\Domain\Ordering\Actions\ClosePurchaseOrder;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Receiving\Actions\CancelReceipt;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Settings\UpdateSettings;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Billing;
use Tests\Depot;
use Tests\Market;

beforeEach(function () {
    Storage::fake('private');
    $this->market = new Market(1);
    $this->depot = new Depot($this->market);
    $this->billing = new Billing($this->depot);
});

it('membayar sebagian lalu lunas setelah PPh, dan PO ditutup sendiri', function () {
    Notification::fake();
    $order = $this->depot->order(['tax_id' => Billing::tax()->id]);
    $this->depot->posted($order);
    $this->billing->verifiedBank();
    $withholding = Billing::tax('withholding', '2', 1, 1);
    $invoice = $this->billing->matched($this->billing->submitted($order));
    expect(fn () => app(SubmitInvoiceApproval::class)->execute($this->billing->finance, $invoice, ['withholding_tax_id' => Billing::tax()->id]))->toThrow(ValidationException::class);
    app(SubmitInvoiceApproval::class)->execute($this->billing->finance, $invoice, ['withholding_tax_id' => $withholding->id]);
    decide($this->billing->finance, $invoice);
    // DPP 9.000.000, PPN 990.000, PPh 2% 180.000.
    expect($invoice->refresh()->only(['total', 'withholding_total', 'payable']))->toBe(['total' => '9990000.00', 'withholding_total' => '180000.00', 'payable' => '9810000.00']);

    $payment = $this->billing->pay($invoice, '4000000', ['reference' => 'TRF-1']);
    expect($invoice->refresh()->status)->toBe(InvoiceStatus::PartiallyPaid)->and($invoice->outstanding()->amount)->toBe('5810000.00')->and($order->refresh()->status)->toBe(OrderStatus::Received)->and($payment->file)->not->toBeNull();
    expect(fn () => $this->billing->pay($invoice, '5810001'))->toThrow(ValidationException::class)
        ->and(fn () => $this->billing->pay($invoice, '1000', ['reference' => 'TRF-1']))->toThrow(ValidationException::class)
        ->and(fn () => $this->billing->pay($invoice, '1000', ['file' => null]))->toThrow(ValidationException::class)
        ->and(fn () => $this->billing->pay($invoice, '1000', ['paid_at' => '2099-01-01']))->toThrow(ValidationException::class);

    $this->billing->pay($invoice, '810000');
    $this->billing->pay($invoice, '5000000');
    expect($invoice->refresh()->status)->toBe(InvoiceStatus::Paid)->and($order->refresh()->status)->toBe(OrderStatus::Closed)
        ->and($this->market->budget->refresh()->only(['reserved', 'committed', 'realized']))->toBe(['reserved' => '0.00', 'committed' => '0.00', 'realized' => '9990000.00'])
        ->and(app(BudgetLedger::class)->discrepancies())->toBe([]);
    $codes = Notification::sent($this->billing->vendor, TemplatedNotification::class)->countBy(fn (TemplatedNotification $sent): string => $sent->code->value);
    expect($codes->get(TemplateCode::InvoiceApproved->value))->toBe(1)->and($codes->get(TemplateCode::InvoicePaid->value))->toBe(3)->and($codes->get(TemplateCode::OrderClosed->value))->toBeNull();
    expect(fn () => $this->billing->pay($invoice, '1'))->toThrow(BusinessRuleException::class);

    // Bukti bayar adalah catatan internal.
    expect($this->billing->vendor->can('view', $payment))->toBeFalse()->and(internalUser(RoleName::Auditor)->can('view', $payment))->toBeTrue();
});

it('menolak pembayaran tanpa rekening terverifikasi, sebelum disetujui, dan oleh peran lain', function () {
    $order = $this->depot->order();
    $this->depot->posted($order);
    $invoice = $this->billing->submitted($order);
    expect(fn () => $this->billing->pay($invoice, '1000'))->toThrow(BusinessRuleException::class);
    $invoice = $this->billing->approved($invoice);
    expect(fn () => $this->billing->pay($invoice, '1000'))->toThrow(BusinessRuleException::class, 'rekening');
    $data = ['amount' => '1000', 'paid_at' => now()->toDateString(), 'reference' => 'X', 'file' => pdfUpload()];

    foreach ([RoleName::ProcurementManager, RoleName::Management, RoleName::Auditor, RoleName::Warehouse] as $role) {
        expect(fn () => app(RecordInvoicePayment::class)->execute(internalUser($role), $invoice, $data))->toThrow(AuthorizationException::class);
    }
});

it('menghitung jatuh tempo dan umur utang', function () {
    $order = $this->depot->order();
    $this->depot->posted($order);
    app(UpdateSettings::class)->execute(superAdmin(), ['invoice.due_basis' => 'invoice_date']);
    $invoice = $this->billing->approved($this->billing->submitted($order, ['4'], overrides: ['invoice_date' => now('Asia/Jakarta')->subDays(10)->toDateString()]));
    expect($invoice->due_at->toDateString())->toBe(now('Asia/Jakarta')->addDays(20)->toDateString())->and($invoice->isOverdue())->toBeFalse();
    $aging = app(PayablesAging::class);

    foreach ([20 => 'current', 21 => 'd30', 50 => 'd30', 51 => 'd60', 81 => 'd90', 110 => 'd90', 111 => 'over'] as $days => $bucket) {
        $this->travelTo(now('Asia/Jakarta')->startOfDay()->addHours(12)->utc());
        $this->travel($days)->days();
        $filled = array_filter($aging->summary(), fn (array $row): bool => $row['count'] > 0);
        expect(array_keys($filled))->toBe([$bucket], "hari {$days}")->and($filled[$bucket]['total']->amount)->toBe('2000000.00');
        $this->travelBack();
    }
});

it('menutup PO yang tidak dilanjutkan dan melepas sisa komitmen (PRD 4.3)', function () {
    $order = $this->depot->order();
    $officer = $this->market->office->officer;
    expect(fn () => app(ClosePurchaseOrder::class)->execute($officer, $order, 'Selesai'))->toThrow(BusinessRuleException::class);
    $this->depot->posted($order, ['4']);
    expect(fn () => app(ClosePurchaseOrder::class)->execute($officer, $order, 'Selesai'))->toThrow(BusinessRuleException::class, 'belum ditagih');
    $invoice = $this->billing->submitted($order, ['4']);
    expect(fn () => app(ClosePurchaseOrder::class)->execute($officer, $order, 'Selesai'))->toThrow(BusinessRuleException::class, 'belum diputuskan');
    $this->billing->approved($invoice);
    $draft = $this->depot->draft($order, ['1']);
    expect(fn () => app(ClosePurchaseOrder::class)->execute($officer, $order, 'Selesai'))->toThrow(BusinessRuleException::class, 'Penerimaan belum selesai');
    app(CancelReceipt::class)->execute($this->depot->warehouse, $draft, 'Tidak jadi');
    expect(fn () => app(ClosePurchaseOrder::class)->execute($officer, $order, ''))->toThrow(ValidationException::class)
        ->and(fn () => app(ClosePurchaseOrder::class)->execute($this->depot->warehouse, $order, 'x'))->toThrow(AuthorizationException::class);

    Notification::fake();
    app(ClosePurchaseOrder::class)->execute($officer, $order, 'Vendor berhenti memproduksi');
    expect($order->refresh()->status)->toBe(OrderStatus::Closed)->and($this->market->budget->refresh()->only(['reserved', 'committed', 'realized']))->toBe(['reserved' => '0.00', 'committed' => '0.00', 'realized' => '2000000.00'])
        ->and(app(BudgetLedger::class)->discrepancies())->toBe([]);
    Notification::assertSentTo($this->billing->vendor, TemplatedNotification::class, fn ($notification): bool => $notification->code === TemplateCode::OrderClosed);
    expect(fn () => $this->billing->draft($order, ['1']))->toThrow(BusinessRuleException::class);

    // Invoice yang sudah disetujui tetap dapat dibayar.
    $this->billing->verifiedBank();
    $this->billing->pay($invoice, '2000000');
    expect($invoice->refresh()->status)->toBe(InvoiceStatus::Paid);
});
