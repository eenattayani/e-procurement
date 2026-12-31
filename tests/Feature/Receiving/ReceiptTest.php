<?php

use App\Domain\Ordering\Actions\CancelPurchaseOrder;
use App\Domain\Ordering\Actions\RevisePurchaseOrder;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Receiving\Actions\CancelReceipt;
use App\Domain\Receiving\Actions\InspectReceipt;
use App\Domain\Receiving\Actions\PostReceipt;
use App\Domain\Receiving\Actions\ReopenReceipt;
use App\Domain\Receiving\Actions\ReturnReceivedItem;
use App\Domain\Receiving\Actions\SaveReceipt;
use App\Domain\Receiving\Enums\ReceiptStatus;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Depot;
use Tests\Market;

beforeEach(function () {
    Storage::fake('private');
    $this->market = new Market(1);
    $this->depot = new Depot($this->market);
});

function received($order): array
{
    return $order->items()->get()->map(fn ($item): string => (string) (int) $item->received_quantity)->all();
}

describe('penerimaan parsial', function () {
    it('baru menambah jumlah PO saat disahkan, lalu PO diterima penuh', function () {
        Notification::fake();
        $order = $this->depot->order();
        $receipt = $this->depot->draft($order, ['6', '4']);
        expect($receipt->number)->toStartWith('GR/')->and($receipt->status)->toBe(ReceiptStatus::Draft)->and(received($order))->toBe(['0', '0']);

        $receipt = $this->depot->inspect($receipt, ['5', '4']);
        expect($receipt->status)->toBe(ReceiptStatus::Inspected)->and(received($order))->toBe(['0', '0']);

        app(PostReceipt::class)->execute($this->depot->warehouse, $receipt);
        expect(received($order))->toBe(['5', '4'])->and($order->refresh()->status)->toBe(OrderStatus::PartiallyReceived)
            ->and($receipt->items()->first()->only(['quantity_rejected', 'nonconformity']))->toBe(['quantity_rejected' => '1.0000', 'nonconformity' => 'Rusak']);
        Notification::assertSentTo($this->depot->vendor, TemplatedNotification::class, fn ($notification): bool => $notification->code === TemplateCode::ReceiptPosted);

        $this->depot->posted($order, ['5', '0']);
        expect(received($order))->toBe(['10', '4'])->and($order->refresh()->status)->toBe(OrderStatus::Received);
        expect(fn () => $this->depot->draft($order, ['1']))->toThrow(BusinessRuleException::class);
    });

    it('menolak jumlah baik yang melebihi sisa PO, saat pemeriksaan maupun pengesahan', function () {
        $order = $this->depot->order();
        $excess = $this->depot->draft($order, ['12']);
        expect(fn () => $this->depot->inspect($excess))->toThrow(ValidationException::class);
        $this->depot->inspect($excess, ['10']);

        $first = $this->depot->inspect($this->depot->draft($order, ['6']));
        app(PostReceipt::class)->execute($this->depot->warehouse, $first);
        expect(fn () => app(PostReceipt::class)->execute($this->depot->warehouse, $excess))->toThrow(BusinessRuleException::class, 'sisa PO 4')->and(received($order))->toBe(['6', '0']);

        // Hasil pemeriksaan dapat dibuka lagi untuk disesuaikan.
        $excess = app(ReopenReceipt::class)->execute($this->depot->warehouse, $excess->refresh());
        app(PostReceipt::class)->execute($this->depot->warehouse, $this->depot->inspect($excess, ['4']));
        expect(received($order))->toBe(['10', '0']);
    });

    it('memeriksa isian', function (array $overrides, string $error) {
        $order = $this->depot->order();

        try {
            app(SaveReceipt::class)->execute($this->depot->warehouse, $this->depot->data($order, ['1'], value($overrides, $order)), $order);
            $this->fail('Seharusnya ditolak.');
        } catch (ValidationException $exception) {
            expect($exception->errors())->toHaveKey($error);
        }
    })->with([
        'tanggal mendatang' => [['received_at' => '2099-01-01'], 'received_at'],
        'tanpa jumlah' => [['lines' => []], 'lines'],
        'jenis asing' => [['type' => 'lain'], 'type'],
        'termin asing' => [['contract_term_id' => 999], 'contract_term_id'],
    ]);

    it('menolak pecahan untuk satuan bulat, item PO lain, dan alasan kosong saat ada yang ditolak', function () {
        $order = $this->depot->order();
        expect(fn () => $this->depot->draft($order, ['1.5']))->toThrow(ValidationException::class);
        expect(fn () => $this->depot->draft($order, ['1'], ['lines' => [['id' => $this->depot->order()->items()->first()->id, 'quantity' => '1']]]))->toThrow(BusinessRuleException::class);

        $receipt = $this->depot->draft($order, ['2']);
        $item = $receipt->items()->sole();
        expect(fn () => app(InspectReceipt::class)->execute($this->depot->warehouse, $receipt, ['items' => [$item->id => ['accepted' => '1', 'nonconformity' => ' ']]]))->toThrow(ValidationException::class);
        expect(fn () => app(InspectReceipt::class)->execute($this->depot->warehouse, $receipt, ['items' => [$item->id => ['accepted' => '3']]]))->toThrow(ValidationException::class);
        expect(fn () => app(PostReceipt::class)->execute($this->depot->warehouse, $receipt))->toThrow(BusinessRuleException::class);
    });

    it('hanya untuk PO yang sudah dikonfirmasi vendor', function () {
        $requisition = $this->market->requisition([['Kursi', '1', '500000']]);
        $this->market->quote($requisition);
        $order = $this->market->sentOrder($this->market->directOrder($requisition));
        expect(fn () => $this->depot->draft($order, ['1']))->toThrow(BusinessRuleException::class, 'dikonfirmasi vendor');
    });

    it('menolak penyimpanan dari jendela lama', function () {
        $receipt = $this->depot->draft($order = $this->depot->order(), ['1']);
        app(SaveReceipt::class)->execute($this->depot->warehouse, $this->depot->data($order, ['2'], ['lock_version' => 1]), $receipt);
        expect(fn () => app(SaveReceipt::class)->execute($this->depot->warehouse, $this->depot->data($order, ['3'], ['lock_version' => 1]), $receipt))->toThrow(BusinessRuleException::class);
        expect($receipt->items()->sole()->quantity_received)->toBe('2.0000');
    });

    it('menolak pembatalan dan revisi PO selama ada penerimaan yang berlaku', function () {
        $order = $this->depot->order();
        $receipt = $this->depot->draft($order, ['1']);
        expect(fn () => app(CancelPurchaseOrder::class)->execute($this->market->office->officer, $order, 'Batal'))->toThrow(BusinessRuleException::class)
            ->and(fn () => app(RevisePurchaseOrder::class)->execute($this->market->office->officer, $order, 'Revisi'))->toThrow(BusinessRuleException::class);

        app(CancelReceipt::class)->execute($this->depot->warehouse, $receipt, 'Salah catat');
        expect(app(CancelPurchaseOrder::class)->execute($this->market->office->officer, $order, 'Batal')->status)->toBe(OrderStatus::Cancelled);
    });

    it('menjaga jumlahnya di database', function () {
        $receipt = $this->depot->draft($this->depot->order(), ['2']);
        expect(fn () => DB::table('receipt_items')->where('receipt_id', $receipt->id)->update(['quantity_accepted' => '3']))->toThrow(QueryException::class);
    });
});

describe('retur dan pembatalan', function () {
    it('retur mengurangi jumlah diterima dan penggantinya dapat dikirim lagi', function () {
        Notification::fake();
        $order = $this->depot->order();
        $receipt = $this->depot->posted($order);
        $item = $receipt->items()->first();
        $data = ['quantity' => '3', 'reason' => 'Cacat tersembunyi', 'returned_at' => now('Asia/Jakarta')->toDateString()];
        app(ReturnReceivedItem::class)->execute($this->depot->warehouse, $item, $data);

        expect(received($order))->toBe(['7', '4'])->and($order->refresh()->status)->toBe(OrderStatus::PartiallyReceived)->and($item->refresh()->kept())->toBe('7.0000');
        Notification::assertSentTo($this->depot->vendor, TemplatedNotification::class, fn ($notification): bool => $notification->code === TemplateCode::ReceiptReturned);
        expect(fn () => app(ReturnReceivedItem::class)->execute($this->depot->warehouse, $item, [...$data, 'quantity' => '8']))->toThrow(ValidationException::class)
            ->and(fn () => app(ReturnReceivedItem::class)->execute($this->depot->warehouse, $item, [...$data, 'reason' => '']))->toThrow(ValidationException::class)
            ->and(fn () => app(ReturnReceivedItem::class)->execute($this->depot->warehouse, $item, [...$data, 'returned_at' => '2020-01-01']))->toThrow(ValidationException::class);

        $this->depot->posted($order, ['3']);
        expect($order->refresh()->status)->toBe(OrderStatus::Received);
    });

    it('pembatalan mengembalikan jumlah, kecuali sudah ditagih', function () {
        $order = $this->depot->order();
        $receipt = $this->depot->posted($order, ['4']);
        app(CancelReceipt::class)->execute($this->depot->warehouse, $receipt, 'Salah PO');
        expect(received($order))->toBe(['0', '0'])->and($order->refresh()->status)->toBe(OrderStatus::Acknowledged)->and($receipt->refresh()->status)->toBe(ReceiptStatus::Cancelled);

        $receipt = $this->depot->posted($order, ['4']);
        $order->items()->first()->forceFill(['invoiced_quantity' => '1'])->save();
        expect(fn () => app(CancelReceipt::class)->execute($this->depot->warehouse, $receipt, 'Salah PO'))->toThrow(BusinessRuleException::class, 'sudah ditagih')
            ->and(fn () => app(CancelReceipt::class)->execute($this->depot->warehouse, $receipt, null))->toThrow(ValidationException::class);
    });
});
