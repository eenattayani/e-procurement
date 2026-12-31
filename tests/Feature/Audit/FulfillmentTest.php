<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Invoicing\Actions\SubmitInvoiceApproval;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Ordering\Actions\CancelPurchaseOrder;
use App\Domain\Ordering\Actions\ClosePurchaseOrder;
use App\Domain\Ordering\Actions\RevisePurchaseOrder;
use App\Domain\Ordering\Actions\SavePurchaseOrder;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Receiving\Actions\CancelReceipt;
use App\Domain\Receiving\Actions\ReturnReceivedItem;
use App\Domain\Receiving\Actions\SaveReceipt;
use App\Support\Exceptions\BusinessRuleException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Billing;
use Tests\Depot;
use Tests\Market;

/** AUDIT, uji khusus: penerimaan parsial, retur, invoice bertahap, dan perubahan PO di tengah penerimaan. */
beforeEach(function () {
    Storage::fake('private');
    $this->market = new Market(1);
    $this->depot = new Depot($this->market);
    $this->billing = new Billing($this->depot);
    $this->officer = $this->market->office->officer;
    // 10 kursi @Rp500.000 dan 4 meja @Rp1.000.000, total Rp9.000.000.
    $this->order = $this->depot->order();
    $this->balance = fn (): array => array_values($this->market->budget->refresh()->only(['reserved', 'committed', 'realized']));
    $this->chairs = fn (): array => array_values($this->order->items()->firstOrFail()->only(['received_quantity', 'invoiced_quantity']));
});

it('menjaga jumlah, tagihan, dan anggaran sepanjang penerimaan parsial, retur, dan invoice bertahap', function () {
    $this->billing->verifiedBank();
    $first = $this->depot->posted($this->order, ['6']);
    $invoice = $this->billing->approved($this->billing->submitted($this->order, ['4']));
    $this->billing->pay($invoice, $invoice->payable);
    expect(($this->chairs)())->toBe(['6.0000', '4.0000'])->and(($this->balance)())->toBe(['0.00', '7000000.00', '2000000.00']);

    // Dua yang belum ditagih rusak dan dikembalikan, sehingga tidak ada lagi yang dapat ditagih.
    app(ReturnReceivedItem::class)->execute($this->depot->warehouse, $first->items()->sole(), ['quantity' => '2', 'reason' => 'Rusak', 'returned_at' => now('Asia/Jakarta')->toDateString()]);
    expect(($this->chairs)())->toBe(['4.0000', '4.0000'])->and($this->billing->matched($this->billing->submitted($this->order, ['1']))->status)->toBe(InvoiceStatus::Mismatch);

    // Pengganti dan sisanya datang. Yang melebihi pesanan ditolak saat pemeriksaan.
    expect(fn () => $this->depot->posted($this->order->refresh(), ['7', '4']))->toThrow(Exception::class);
    $this->order->receipts()->where('status', 'draft')->get()->each(fn ($receipt) => app(CancelReceipt::class)->execute($this->depot->warehouse, $receipt, 'Salah jumlah'));
    $this->depot->posted($this->order->refresh(), ['6', '4']);
    expect($this->order->refresh()->status)->toBe(OrderStatus::Received);

    // Invoice yang tadi tidak cocok kini didukung penerimaan. Sisanya ditagih pada invoice ketiga.
    $second = $this->order->invoices()->where('status', InvoiceStatus::Mismatch)->sole();
    $this->billing->pay($this->billing->approved($second), '500000');
    $third = $this->billing->approved($this->billing->submitted($this->order, ['5', '4']));
    $this->billing->pay($third, '6500000');

    expect($this->order->refresh()->status)->toBe(OrderStatus::Closed)->and(($this->chairs)())->toBe(['10.0000', '10.0000'])->and(($this->balance)())->toBe(['0.00', '0.00', '9000000.00'])
        ->and($this->order->invoices()->sum('paid_total'))->toEqual('9000000.00');
    $this->artisan('budget:reconcile')->assertSuccessful();
});

it('menandai tagihan yang bila dijumlahkan melebihi penerimaan, dan hanya meluluskannya dengan alasan dan persetujuan khusus (PRD 4.7)', function () {
    $this->depot->posted($this->order);
    $this->billing->submitted($this->order, ['7']);
    $excess = $this->billing->matched($this->billing->submitted($this->order, ['4']));
    $submit = fn (array $data) => app(SubmitInvoiceApproval::class)->execute($this->billing->finance, $excess->refresh(), $data);

    expect($excess->status)->toBe(InvoiceStatus::Mismatch)->and(fn () => $submit([]))->toThrow(ValidationException::class);
    $submit(['reason' => 'Disepakati']);
    $names = $excess->approvalRequests()->sole()->steps()->with('role')->get()->pluck('role.name');
    expect($names)->toContain(RoleName::ProcurementManager->value)->and($excess->refresh()->status)->toBe(InvoiceStatus::Mismatch);
});

it('mengunci isi PO setelah sebagian diterima dan hanya menyediakan penutupan', function () {
    $this->depot->posted($this->order, ['6']);
    $before = $this->order->refresh()->only(['version', 'total', 'status']);
    $requisition = $this->order->requisition;

    expect(fn () => app(RevisePurchaseOrder::class)->execute($this->officer, $this->order, 'Kurangi'))->toThrow(BusinessRuleException::class, 'Diterima sebagian')
        ->and(fn () => app(CancelPurchaseOrder::class)->execute($this->officer, $this->order, 'Batal'))->toThrow(BusinessRuleException::class, 'penerimaan')
        ->and(fn () => app(SavePurchaseOrder::class)->execute($this->officer, $this->market->directData($requisition, [['6', '500000']]), $this->order))->toThrow(AuthorizationException::class)
        ->and($this->order->refresh()->only(['version', 'total', 'status']))->toBe($before);

    // Yang sudah diterima harus ditagih dulu, lalu penutupan melepas sisanya.
    expect(fn () => app(ClosePurchaseOrder::class)->execute($this->officer, $this->order, 'Sisa tidak dikirim'))->toThrow(BusinessRuleException::class, 'belum ditagih');
    $this->billing->approved($this->billing->submitted($this->order, ['6']));
    app(ClosePurchaseOrder::class)->execute($this->officer, $this->order, 'Sisa tidak dikirim');
    expect(($this->balance)())->toBe(['0.00', '0.00', '3000000.00'])
        ->and(fn () => app(SaveReceipt::class)->execute($this->depot->warehouse, $this->depot->data($this->order, ['1']), $this->order->refresh()))->toThrow(BusinessRuleException::class);
    $this->artisan('budget:reconcile')->assertSuccessful();
});

it('membatalkan persetujuan invoice bila barangnya diretur di tengah persetujuan', function () {
    $receipt = $this->depot->posted($this->order, ['6']);
    $invoice = $this->billing->requested($this->billing->submitted($this->order, ['6']));
    app(ReturnReceivedItem::class)->execute($this->depot->warehouse, $receipt->items()->sole(), ['quantity' => '6', 'reason' => 'Rusak', 'returned_at' => now('Asia/Jakarta')->toDateString()]);
    expect(fn () => decide($this->billing->finance, $invoice))->toThrow(BusinessRuleException::class)
        ->and(fn () => app(SubmitInvoiceApproval::class)->execute($this->billing->finance, $this->billing->matched($invoice->refresh()), []))->toThrow(Exception::class)
        ->and(($this->balance)())->toBe(['0.00', '9000000.00', '0.00']);
});
