<?php

use App\Domain\Budget\BudgetLedger;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
use Illuminate\Support\Facades\Storage;
use Tests\Agreement;
use Tests\Billing;
use Tests\Depot;
use Tests\Market;

// Tanpa RefreshDatabase karena proses lain harus melihat data yang sudah di-commit.
beforeEach(function () {
    $this->artisan('migrate', ['--force' => true]);
    wipeTestDatabase();
    Storage::fake('private');
    $this->depot = new Depot(new Market(1));
    $this->billing = new Billing($this->depot);
    $this->order = $this->depot->order(items: [['Kursi', '10', '500000']]);
});

afterEach(fn () => wipeTestDatabase());

it('tidak menerima lebih dari pesanan saat dua penerimaan disahkan bersamaan (M12)', function () {
    $receipts = [$this->depot->inspect($this->depot->draft($this->order, ['7'])), $this->depot->inspect($this->depot->draft($this->order, ['7']))];
    $results = runTogether('post-receipt.php', array_map(fn ($receipt): array => [(string) $this->depot->warehouse->id, (string) $receipt->id], $receipts));

    expect(array_keys($results, 'disahkan', true))->toHaveCount(1, implode(' | ', $results))
        ->and($this->order->items()->sole()->received_quantity)->toBe('7.0000')
        ->and($this->order->refresh()->status)->toBe(OrderStatus::PartiallyReceived);
});

it('tidak membayar melebihi tagihan saat beberapa pembayaran dicatat bersamaan', function () {
    $this->depot->posted($this->order, ['10']);
    $this->billing->verifiedBank();
    $invoice = $this->billing->approved($this->billing->submitted($this->order, ['10']));
    $results = runTogether('record-payment.php', array_map(fn (int $index): array => [(string) $this->billing->finance->id, (string) $invoice->id, bcdiv(bcmul($invoice->payable, '6', 2), '10', 2), "TRF-{$index}"], [1, 2, 3]));

    expect(array_keys($results, 'dibayar', true))->toHaveCount(1, implode(' | ', $results))
        ->and($invoice->payments()->count())->toBe(1)
        ->and($invoice->refresh()->status)->toBe(InvoiceStatus::PartiallyPaid);
});

it('membukukan realisasi dua invoice yang disetujui bersamaan', function () {
    $this->depot->posted($this->order, ['10']);
    $invoices = [$this->billing->requested($this->billing->submitted($this->order, ['5'])), $this->billing->requested($this->billing->submitted($this->order, ['5']))];
    $results = runTogether('decide-approval.php', array_map(fn ($invoice): array => [(string) $this->billing->finance->id, (string) currentStep($invoice)->id], $invoices));

    expect($results)->toBe(['disetujui', 'disetujui'])
        ->and($this->order->items()->sole()->invoiced_quantity)->toBe('10.0000')
        ->and($this->depot->market->budget->refresh()->committed)->toBe('0.00')
        ->and($this->depot->market->budget->realized)->toBe($this->order->refresh()->total)
        ->and(app(BudgetLedger::class)->discrepancies())->toBe([]);
});

it('tidak melewati nilai kontrak saat beberapa PO dibuat bersamaan (M11)', function () {
    $market = $this->depot->market;
    $contract = (new Agreement($market))->active(['value' => '3000000']);
    $requisition = $market->requisition([['Lampu', '4', '1000000']]);
    $call = [(string) $market->office->officer->id, (string) $requisition->id, base64_encode((string) json_encode($market->directData($requisition, [['2', '1000000']], overrides: ['contract_id' => $contract->id])))];
    $results = runTogether('save-order.php', [$call, $call]);

    expect(array_keys($results, 'dibuat', true))->toHaveCount(1, implode(' | ', $results))
        ->and((string) PurchaseOrder::query()->where('contract_id', $contract->id)->sum('total'))->toBe('2000000.00');
});
