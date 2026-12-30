<?php

use App\Domain\Approval\Enums\ApprovalDecision;
use App\Domain\Budget\BudgetLedger;
use App\Domain\Budget\Models\BudgetEntry;
use App\Domain\Evaluation\Actions\LockEvaluation;
use App\Domain\Master\Models\Tax;
use App\Domain\Ordering\Actions\AcknowledgePurchaseOrder;
use App\Domain\Ordering\Actions\CancelPurchaseOrder;
use App\Domain\Ordering\Actions\RevisePurchaseOrder;
use App\Domain\Ordering\Actions\SavePurchaseOrder;
use App\Domain\Ordering\Actions\SendPurchaseOrder;
use App\Domain\Ordering\Actions\SubmitPurchaseOrder;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\OrderSentNotification;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Sourcing\Actions\ReissuePackage;
use App\Domain\Sourcing\Actions\SubmitBid;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Support\CustomFields\CustomFieldDefinition;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Settings\UpdateSettings;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\Market;

beforeEach(function () {
    $this->market = new Market;
    $this->officer = $this->market->office->officer;
    $this->balances = fn (): array => array_values($this->market->budget->refresh()->only(['reserved', 'committed']));
    $this->tax = fn (string $kind = 'addition', string $rate = '12', int $numerator = 11, int $denominator = 12): Tax => Tax::query()->create([
        'code' => "PJK{$rate}", 'name' => "Pajak {$rate}", 'kind' => $kind, 'rate' => $rate, 'base_numerator' => $numerator, 'base_denominator' => $denominator, 'valid_from' => '2020-01-01',
    ]);
});

afterEach(fn () => expect(app(BudgetLedger::class)->discrepancies())->toBe([]));

it('membuat PO dari pemenang lengkap dengan pajak dan memindahkan cadangan menjadi komitmen', function () {
    $requisition = $this->market->requisition();
    $award = $this->market->awarded(requisition: $requisition);
    expect(($this->balances)())->toBe(['58000000.00', '0.00']);

    $order = $this->market->order($award, overrides: ['tax_id' => ($this->tax)()->id, 'withholding_tax_id' => ($this->tax)('withholding', '2', 1, 1)->id]);
    expect($order->number)->toStartWith('PO/')->and($order->tax_base)->toBe('52600000.00')->and($order->tax_total)->toBe('5786000.00')
        // PPh dicatat tetapi tidak mengubah total.
        ->and($order->total)->toBe('58386000.00')->and($order->taxes()->where('kind', 'withholding')->value('tax_amount'))->toBe('1052000.00')
        ->and($order->allocations()->sum('amount'))->toBe('58386000.00')
        ->and(($this->balances)())->toBe(['58000000.00', '0.00']);

    app(SubmitPurchaseOrder::class)->execute($this->officer, $order);
    expect($order->refresh()->approvalRequests()->sole()->amount)->toBe('58386000.00')->and($this->officer->can('decide', $order->approvalRequests()->sole()))->toBeFalse();
    $this->market->approve($order);

    expect($order->refresh()->status)->toBe(OrderStatus::Approved)->and(($this->balances)())->toBe(['0.00', '58386000.00'])
        ->and($requisition->refresh()->status)->toBe(RequisitionStatus::Ordered)
        ->and($order->versions()->sole()->snapshot['total'])->toBe('58386000.00');
});

it('menolak PO sebelum pemenang disetujui', function () {
    $package = $this->market->propose($this->market->evaluated());
    $award = $package->awards()->sole();
    expect(fn () => $this->market->order($award))->toThrow(BusinessRuleException::class, 'setelah pemenang disetujui');
});

it('memesan sebagian tanpa pernah melebihi sisa PR', function () {
    $requisition = $this->market->requisition();
    $award = $this->market->awarded(requisition: $requisition);
    $first = $this->market->order($award, ['4', '0']);

    // Draft ikut dihitung sebagai jumlah yang sudah dipakai.
    expect(fn () => $this->market->order($award, ['7', '4']))->toThrow(ValidationException::class);
    $this->market->approvedOrder($first);
    expect($requisition->refresh()->status)->toBe(RequisitionStatus::PartiallyOrdered)
        ->and(($this->balances)())->toBe(['38000000.00', '18000000.00']);

    $second = $this->market->order($award, ['6', '4']);
    $this->market->approvedOrder($second);
    expect($requisition->refresh()->status)->toBe(RequisitionStatus::Ordered)
        ->and(($this->balances)())->toBe(['0.00', '52600000.00'])
        ->and($requisition->items()->pluck('ordered_quantity')->all())->toBe(['10.0000', '4.0000'])
        ->and(fn () => $this->market->order($award, ['1', '0']))->toThrow(ValidationException::class);
});

it('membagi diskon pemenang tanpa selisih', function () {
    $package = $this->market->published();
    $data = $this->market->bidData($package, ['1000000', '1000000']);
    $data['items'][0]['discount'] = '100';
    app(SubmitBid::class)->execute($this->market->vendors[0], $package, $data);
    $package = $this->market->open($package);
    $this->market->score($package, [['80', '80']]);
    app(LockEvaluation::class)->execute($this->officer, $package);
    $this->market->approve($this->market->propose($package, 0));
    $award = $package->awards()->sole();

    $orders = array_map(fn (array $quantities) => $this->market->order($award, $quantities), [['3', '1'], ['3', '1'], ['4', '2']]);
    expect(array_map(fn ($order) => $order->discount, $orders))->toBe(['30.00', '30.00', '40.00'])
        ->and(bcadd(bcadd($orders[0]->total, $orders[1]->total, 2), $orders[2]->total, 2))->toBe($award->total);
});

it('mengisi beberapa PR lintas divisi dari satu PO', function () {
    $market = $this->market;
    $other = new Workplace;
    $budget = $other->budget('500000000');
    $first = $market->requisition([['Laptop', '4', '5000000']]);
    $second = $market->requisition([['Printer', '6', '5000000']], $budget, $other);
    $award = $market->awarded(['pr_item_ids' => [...$first->items()->pluck('id'), ...$second->items()->pluck('id')]]);
    $order = $market->approvedOrder($market->order($award));

    expect($order->approvalDivisionId())->toBeNull()
        ->and($first->refresh()->status)->toBe(RequisitionStatus::Ordered)->and($second->refresh()->status)->toBe(RequisitionStatus::Ordered)
        ->and($market->budget->refresh()->committed)->toBe('18000000.00')->and($budget->refresh()->committed)->toBe('11400000.00')
        ->and($budget->reserved)->toBe('0.00');
});

it('memeriksa kelengkapan sebelum diajukan', function (array $overrides, string $message) {
    $order = $this->market->order($this->market->awarded(), overrides: $overrides);
    expect(fn () => app(SubmitPurchaseOrder::class)->execute($this->officer, $order))->toThrow(BusinessRuleException::class, $message);
})->with([
    'tanpa syarat bayar' => [['payment_term_id' => null], 'syarat bayar'],
    'jadwal lewat' => [['delivery_at' => '2020-01-01'], 'sudah lewat'],
    'tanpa alamat' => [['delivery_address' => null], 'alamat pengiriman'],
]);

it('mewajibkan field tambahan dan tarif pajak terbaru', function () {
    CustomFieldDefinition::query()->create(['entity' => 'purchase_order', 'key' => 'cost_center', 'label' => 'Pusat biaya', 'type' => 'text', 'is_required' => true, 'is_active' => true]);
    $tax = ($this->tax)();
    $order = $this->market->order($this->market->awarded(), overrides: ['tax_id' => $tax->id, 'custom_fields' => ['cost_center' => 'CC-1']]);
    $tax->forceFill(['rate' => '13'])->save();
    expect(fn () => app(SubmitPurchaseOrder::class)->execute($this->officer, $order))->toThrow(BusinessRuleException::class, 'sudah berubah');
    expect($order->customFields()['cost_center'])->toBe('CC-1');
});

it('menolak vendor yang tidak lagi layak di setiap langkah', function () {
    $award = $this->market->awarded();
    $order = $this->market->order($award);
    app(SubmitPurchaseOrder::class)->execute($this->officer, $order);
    $vendor = $this->market->vendors[1]->vendor;
    $vendor->forceFill(['status' => VendorStatus::Inactive])->save();
    expect(fn () => decide($this->market->office->manager, $order))->toThrow(BusinessRuleException::class, 'Status vendor')
        ->and(($this->balances)())->toBe(['58000000.00', '0.00']);

    $vendor->forceFill(['status' => VendorStatus::Active])->save();
    $this->market->approve($order);
    $vendor->documents()->first()->forceFill(['expires_at' => now()->subDay()->toDateString()])->save();
    expect(fn () => app(SendPurchaseOrder::class)->execute($this->officer, $order))->toThrow(BusinessRuleException::class, 'kedaluwarsa')
        ->and(fn () => app(RevisePurchaseOrder::class)->execute($this->officer, $order, 'x'))->not->toThrow(Exception::class)
        ->and(fn () => app(SubmitPurchaseOrder::class)->execute($this->officer, $order->refresh()))->toThrow(BusinessRuleException::class, 'kedaluwarsa');
});

it('menolak atau meminta Finance saat harga melebihi anggaran', function () {
    $this->market->budget = $this->market->office->budget('58000000');
    $order = $this->market->order($this->market->awarded(), overrides: ['tax_id' => ($this->tax)()->id]);
    expect(fn () => app(SubmitPurchaseOrder::class)->execute($this->officer, $order))->toThrow(BusinessRuleException::class, 'tidak cukup');

    app(UpdateSettings::class)->execute(superAdmin(), ['budget.overrun_policy' => 'warn']);
    app(SubmitPurchaseOrder::class)->execute($this->officer, $order);
    $steps = $order->approvalRequests()->sole()->steps()->with('role')->get();
    expect($order->refresh()->is_over_budget)->toBeTrue()->and($steps->last()->role->name)->toBe('finance');
    $this->market->approve($order);
    expect($order->refresh()->status)->toBe(OrderStatus::Approved)->and(($this->balances)())->toBe(['0.00', '58386000.00']);
});

it('mengembalikan PO yang ditolak ke draft tanpa menyentuh anggaran', function () {
    $order = $this->market->order($this->market->awarded());
    app(SubmitPurchaseOrder::class)->execute($this->officer, $order);
    decide($this->market->office->manager, $order, ApprovalDecision::Reject, 'Jadwal terlalu lama');
    expect($order->refresh()->status)->toBe(OrderStatus::Draft)->and($order->version)->toBe(1)->and(($this->balances)())->toBe(['58000000.00', '0.00']);
    $this->market->approvedOrder($order);
    expect($order->refresh()->status)->toBe(OrderStatus::Approved);
});

it('mengirim PO ke portal dan email beserta PDF, lalu menerima konfirmasi vendor', function () {
    $order = $this->market->approvedOrder($this->market->order($this->market->awarded()));
    [$winner, $loser] = [$this->market->vendors[1], $this->market->vendors[0]];
    expect($winner->can('view', $order))->toBeFalse()->and(fn () => app(AcknowledgePurchaseOrder::class)->execute($winner, $order))->toThrow(AuthorizationException::class);

    Notification::fake();
    $order = app(SendPurchaseOrder::class)->execute($this->officer, $order);
    expect($order->status)->toBe(OrderStatus::Sent)->and($winner->can('view', $order))->toBeTrue()->and($loser->can('view', $order))->toBeFalse();
    Notification::assertSentTo($winner, OrderSentNotification::class, function (OrderSentNotification $sent) use ($winner, $order): bool {
        $mail = $sent->toMail($winner);

        return str_contains($mail->subject, $order->number) && str_starts_with($mail->rawAttachments[0]['data'], '%PDF') && str_ends_with($mail->rawAttachments[0]['name'], '-v1.pdf');
    });
    Notification::assertNothingSentTo($loser);

    expect(fn () => app(AcknowledgePurchaseOrder::class)->execute($loser, $order))->toThrow(AuthorizationException::class);
    app(AcknowledgePurchaseOrder::class)->execute($winner, $order, 'Siap kirim');
    expect($order->refresh()->status)->toBe(OrderStatus::Acknowledged)->and($order->acknowledged_by)->toBe($winner->id);
    Notification::assertSentTo($this->officer, TemplatedNotification::class, fn (TemplatedNotification $sent): bool => $sent->code === TemplateCode::OrderAcknowledged);
});

it('merevisi PO sebagai versi baru dengan approval ulang', function () {
    $requisition = $this->market->requisition();
    $award = $this->market->awarded(requisition: $requisition);
    $order = $this->market->sentOrder($this->market->order($award));
    expect(fn () => app(RevisePurchaseOrder::class)->execute($this->officer, $order, ''))->toThrow(ValidationException::class);

    Notification::fake();
    $order = app(RevisePurchaseOrder::class)->execute($this->officer, $order, 'Jumlah dikurangi');
    Notification::assertSentTo($this->market->vendors[1], TemplatedNotification::class, fn (TemplatedNotification $sent): bool => $sent->code === TemplateCode::OrderRevising);
    expect($order->version)->toBe(2)->and($order->status)->toBe(OrderStatus::Draft)->and(($this->balances)())->toBe(['58000000.00', '0.00'])
        ->and($requisition->refresh()->status)->toBe(RequisitionStatus::InSourcing);

    $order = app(SavePurchaseOrder::class)->execute($this->officer, $this->market->orderData($award, ['5', '4']), $order);
    // Vendor tetap melihat versi yang terakhir dikirim.
    expect($this->market->vendors[1]->can('view', $order))->toBeTrue()->and($order->sentVersion()->version)->toBe(1)
        ->and($order->sentVersion()->snapshot['items'][0]['quantity'])->toBe('10.0000');

    $this->market->sentOrder($order);
    expect($order->refresh()->versions()->count())->toBe(2)->and($order->sentVersion()->snapshot['items'][0]['quantity'])->toBe('5.0000')
        ->and(($this->balances)())->toBe(['25000000.00', '30100000.00'])
        ->and(BudgetEntry::query()->where('source_type', 'purchase_order')->count())->toBe(6);
});

it('membatalkan PO dan membuka lagi jumlahnya', function () {
    $requisition = $this->market->requisition();
    $award = $this->market->awarded(requisition: $requisition);
    $order = $this->market->sentOrder($this->market->order($award));
    Notification::fake();
    app(CancelPurchaseOrder::class)->execute($this->officer, $order, 'Vendor mundur');
    Notification::assertSentTo($this->market->vendors[1], TemplatedNotification::class, fn (TemplatedNotification $sent): bool => $sent->code === TemplateCode::OrderCancelled);
    expect($order->refresh()->status)->toBe(OrderStatus::Cancelled)->and(($this->balances)())->toBe(['58000000.00', '0.00'])
        ->and($requisition->refresh()->status)->toBe(RequisitionStatus::InSourcing)
        ->and($requisition->items()->pluck('ordered_quantity')->all())->toBe(['0.0000', '0.0000']);

    // Jumlahnya dapat dipesan lagi, atau diadakan ulang lewat RFQ baru.
    $again = $this->market->order($award, ['2', '0']);
    expect($again->number)->not->toBe($order->number);
    $package = app(ReissuePackage::class)->execute($this->officer, $award->package);
    expect($package->items()->pluck('quantity')->all())->toBe(['8.0000', '4.0000'])
        ->and(fn () => $this->market->order($award, ['1', '0']))->toThrow(ValidationException::class);
});

it('menolak pembatalan dan revisi setelah ada penerimaan', function () {
    $order = $this->market->sentOrder();
    $order->items()->first()->forceFill(['received_quantity' => '1'])->save();
    foreach ([CancelPurchaseOrder::class, RevisePurchaseOrder::class] as $action) {
        expect(fn () => app($action)->execute($this->officer, $order, 'x'))->toThrow(BusinessRuleException::class, 'sudah memiliki penerimaan');
    }
    expect($order->refresh()->status)->toBe(OrderStatus::Sent);
});

it('membatasi pengelolaan PO kepada petugas pengadaan', function () {
    $award = $this->market->awarded();
    $order = $this->market->order($award);

    foreach ([superAdmin(), $this->market->office->finance, $this->market->office->requester, $this->market->evaluator] as $user) {
        expect(fn () => app(SavePurchaseOrder::class)->execute($user, $this->market->orderData($award), $award))->toThrow(AuthorizationException::class)
            ->and(fn () => app(SubmitPurchaseOrder::class)->execute($user, $order))->toThrow(AuthorizationException::class)
            ->and(fn () => app(CancelPurchaseOrder::class)->execute($user, $order, 'x'))->toThrow(AuthorizationException::class);
    }

    expect($this->market->office->finance->can('view', $order))->toBeTrue()->and($this->market->office->requester->can('view', $order))->toBeFalse();
});
