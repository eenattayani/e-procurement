<?php

use App\Domain\Ordering\Actions\CancelPurchaseOrder;
use App\Domain\Ordering\Actions\RecordDirectQuote;
use App\Domain\Ordering\Actions\RemoveDirectQuote;
use App\Domain\Ordering\Actions\SavePurchaseOrder;
use App\Domain\Ordering\Actions\SubmitPurchaseOrder;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\DirectQuote;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Files\PrivateFile;
use App\Support\Settings\UpdateSettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Market;

beforeEach(function () {
    Storage::fake('private');
    $this->market = new Market(2);
    $this->officer = $this->market->office->officer;
    $this->requisition = $this->market->requisition([['Kursi', '4', '1500000'], ['Meja', '1', '2000000']]);
});

it('membuat PO langsung setelah penawaran dicatat', function () {
    $order = $this->market->directOrder($this->requisition);
    expect($this->requisition->refresh()->status)->toBe(RequisitionStatus::InSourcing)
        ->and(fn () => app(SubmitPurchaseOrder::class)->execute($this->officer, $order))->toThrow(BusinessRuleException::class, 'Catat penawaran dari vendor');

    $this->market->quote($this->requisition);
    $this->market->approvedOrder($order);
    expect($order->refresh()->status)->toBe(OrderStatus::Approved)->and($this->requisition->refresh()->status)->toBe(RequisitionStatus::Ordered)
        ->and($order->approvalDetails())->toHaveKey('Penawaran yang dicatat');
});

it('memakai jumlah minimal penawaran dari pengaturan', function () {
    app(UpdateSettings::class)->execute(superAdmin(), ['procurement.direct_min_quotes' => 2]);
    $order = $this->market->directOrder($this->requisition);
    $this->market->quote($this->requisition);
    $this->market->quote($this->requisition, amount: '8100000');
    expect(fn () => app(SubmitPurchaseOrder::class)->execute($this->officer, $order))->toThrow(BusinessRuleException::class, 'minimal 2 vendor');
    $this->market->quote($this->requisition, 1);
    expect(app(SubmitPurchaseOrder::class)->execute($this->officer, $order)->status)->toBe(OrderStatus::PendingApproval);
});

it('tidak membiarkan total PO langsung melewati batas metode', function () {
    $this->market->quote($this->requisition);
    $this->market->approvedOrder($this->market->directOrder($this->requisition, [['4', '1500000'], ['0', null]]));
    $second = $this->market->directOrder($this->requisition, [['0', null], ['1', '4500000']]);
    expect(fn () => app(SubmitPurchaseOrder::class)->execute($this->officer, $second))->toThrow(BusinessRuleException::class, 'melebihi batas pembelian langsung');
});

it('menolak jumlah berlebih, harga kosong, dan item dari PR lain', function () {
    $other = $this->market->requisition([['Lampu', '1', '500000']]);
    expect(fn () => $this->market->directOrder($this->requisition, [['5', '1500000'], ['0', null]]))->toThrow(ValidationException::class)
        ->and(fn () => $this->market->directOrder($this->requisition, [['1', null], ['0', null]]))->toThrow(ValidationException::class)
        ->and(fn () => $this->market->directOrder($this->requisition, [['1.5', '1500000'], ['0', null]]))->toThrow(ValidationException::class)
        ->and(fn () => $this->market->directOrder($this->requisition, [['0', null], ['0', null]]))->toThrow(ValidationException::class)
        ->and(fn () => $this->market->directOrder($this->requisition, overrides: ['lines' => [['id' => $other->items()->first()->id, 'quantity' => '1', 'unit_price' => '1000']]]))->toThrow(BusinessRuleException::class, 'bukan bagian dari sumber');
});

it('menolak PR metode RFQ dan vendor yang tidak layak', function () {
    $rfq = $this->market->requisition();
    expect(fn () => $this->market->directOrder($rfq))->toThrow(BusinessRuleException::class, 'hasil pemenang')
        ->and(fn () => $this->market->quote($rfq))->toThrow(BusinessRuleException::class, 'pembelian langsung');
    $this->market->vendors[0]->vendor->forceFill(['status' => VendorStatus::Blacklisted])->save();
    expect(fn () => $this->market->directOrder($this->requisition))->toThrow(BusinessRuleException::class, 'Status vendor');
});

it('mengubah draft dan mengembalikan PR ke disetujui saat dibatalkan', function () {
    $order = $this->market->directOrder($this->requisition);
    $line = $order->items()->first()->id;
    $order = app(SavePurchaseOrder::class)->execute($this->officer, $this->market->directData($this->requisition, [['2', '1400000'], ['0', null]], 1), $order);
    expect($order->items()->sole()->id)->toBe($line)->and($order->total)->toBe('2800000.00')->and($order->vendor_id)->toBe($this->market->vendors[1]->vendor_id);
    app(CancelPurchaseOrder::class)->execute($this->officer, $order, 'Tidak jadi');
    expect($this->requisition->refresh()->status)->toBe(RequisitionStatus::Approved);
});

it('menghapus penawaran salah catat hanya sebelum PO diajukan', function () {
    $quote = $this->market->quote($this->requisition);
    $path = $quote->file()->sole()->path;
    expect(fn () => app(RemoveDirectQuote::class)->execute($this->market->office->requester, $quote))->toThrow(AuthorizationException::class)
        ->and(fn () => app(RecordDirectQuote::class)->execute($this->market->office->requester, $this->requisition, []))->toThrow(AuthorizationException::class)
        ->and(fn () => app(RecordDirectQuote::class)->execute($this->officer, $this->requisition, ['vendor_id' => 1, 'amount' => '1', 'quoted_at' => now()->toDateString()]))->toThrow(ValidationException::class);

    app(RemoveDirectQuote::class)->execute($this->officer, $quote);
    expect(DirectQuote::query()->count())->toBe(0)->and(PrivateFile::query()->where('collection', 'direct_quote')->count())->toBe(0);
    Storage::disk('private')->assertMissing($path);

    $quote = $this->market->quote($this->requisition);
    app(SubmitPurchaseOrder::class)->execute($this->officer, $this->market->directOrder($this->requisition));
    expect(fn () => app(RemoveDirectQuote::class)->execute($this->officer, $quote))->toThrow(BusinessRuleException::class, 'dasar PO');
});
