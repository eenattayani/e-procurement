<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Budget\BudgetLedger;
use App\Domain\Ordering\Actions\CancelPurchaseOrder;
use App\Domain\Ordering\Actions\RevisePurchaseOrder;
use App\Domain\Ordering\Actions\SavePurchaseOrder;
use App\Domain\Planning\PlanRealization;
use App\Domain\Requisition\Actions\CancelRequisition;
use App\Domain\Requisition\Actions\CloseRequisitionRemainder;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Domain\Sourcing\Actions\FailPackage;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\SourcingAllocation;
use App\Filament\Admin\Resources\Requisitions\Pages\ViewRequisition;
use App\Support\Exceptions\BusinessRuleException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Tests\Agreement;
use Tests\Integration;
use Tests\Market;

use function Pest\Livewire\livewire;

beforeEach(function () {
    $this->market = new Market;
    $this->office = $this->market->office;
    $this->close = fn (PurchaseRequisition $requisition, ?string $reason = 'Sudah cukup'): PurchaseRequisition => app(CloseRequisitionRemainder::class)->execute($this->office->officer, $requisition, $reason);
    $this->balances = fn (): array => $this->market->budget->refresh()->only(['reserved', 'committed']);
    // PR 10 kursi @500.000 yang dipesan langsung sebagian.
    $this->direct = function (string $quantity = '6'): PurchaseRequisition {
        $requisition = $this->market->requisition([['Kursi', '10', '500000']]);
        $this->market->quote($requisition);
        $this->order = $this->market->approvedOrder($this->market->directOrder($requisition, [[$quantity, '500000']]));

        return $requisition->refresh();
    };
});

afterEach(fn () => expect(app(BudgetLedger::class)->discrepancies())->toBe([]));

it('menutup sisa pembelian langsung, melepas cadangannya, dan mencatat alasannya', function () {
    $requisition = ($this->direct)();
    expect(($this->balances)())->toBe(['reserved' => '2000000.00', 'committed' => '3000000.00']);

    $closed = ($this->close)($requisition, 'Kebutuhan berkurang');
    $item = $closed->items()->sole();

    expect($closed->status)->toBe(RequisitionStatus::Ordered)->and($item->closed_quantity)->toBe('4.0000')->and($item->closed_amount)->toBe('2000000.00')
        ->and(($this->balances)())->toBe(['reserved' => '0.00', 'committed' => '3000000.00'])
        ->and(Activity::query()->where('event', 'requisition.remainder_closed')->sole()->getProperty('note'))->toBe('Kebutuhan berkurang')
        ->and(fn () => $this->market->directOrder($requisition->refresh(), [['1', '500000']]))->toThrow(BusinessRuleException::class)
        ->and(fn () => ($this->close)($requisition->refresh()))->toThrow(AuthorizationException::class);
});

it('melepas seluruh sisa tanpa selisih pembulatan', function () {
    $requisition = $this->market->requisition([['Kabel', '3', '33333.33']]);
    $this->market->quote($requisition);
    $this->market->approvedOrder($this->market->directOrder($requisition, [['1', '33333.33']]));
    ($this->close)($requisition->refresh());

    expect(($this->balances)()['reserved'])->toBe('0.00');
});

it('mengembalikan jumlah yang benar saat PO dibatalkan atau direvisi sesudah sisanya ditutup', function (bool $cancels) {
    $requisition = ($this->close)(($this->direct)());

    if ($cancels) {
        app(CancelPurchaseOrder::class)->execute($this->office->officer, $this->order, 'Vendor mundur');
        expect($requisition->refresh()->status)->toBe(RequisitionStatus::Approved)->and(($this->balances)())->toBe(['reserved' => '3000000.00', 'committed' => '0.00'])
            ->and(fn () => $this->market->directOrder($requisition, [['7', '500000']]))->toThrow(ValidationException::class);
        app(CancelRequisition::class)->execute($this->office->officer, $requisition, 'Tidak jadi');
        expect(($this->balances)())->toBe(['reserved' => '0.00', 'committed' => '0.00']);

        return;
    }

    $order = app(RevisePurchaseOrder::class)->execute($this->office->officer, $this->order, 'Kurangi jumlah');
    expect(fn () => ($this->close)($requisition->refresh()))->toThrow(BusinessRuleException::class, 'PO belum disetujui');
    app(SavePurchaseOrder::class)->execute($this->office->officer, $this->market->directData($requisition, [['5', '500000']]), $order->refresh());
    $this->market->approvedOrder($order->refresh());
    expect($requisition->refresh()->status)->toBe(RequisitionStatus::PartiallyOrdered)->and(($this->balances)())->toBe(['reserved' => '500000.00', 'committed' => '2500000.00']);

    // Penutupan kedua hanya melepas sisa yang baru.
    ($this->close)($requisition);
    expect($requisition->items()->sole()->closed_quantity)->toBe('5.0000')->and(($this->balances)())->toBe(['reserved' => '0.00', 'committed' => '2500000.00']);
})->with(['dibatalkan' => true, 'direvisi' => false]);

it('menutup sisa pemenang RFQ yang tidak jadi dipesan', function () {
    $award = $this->market->awarded();
    $this->market->approvedOrder($this->market->order($award, ['6', '0']));
    $requisition = PurchaseRequisition::query()->sole();
    ($this->close)($requisition);

    expect($requisition->refresh()->status)->toBe(RequisitionStatus::Ordered)->and(($this->balances)()['reserved'])->toBe('0.00')
        ->and($requisition->items()->pluck('closed_quantity')->all())->toBe(['4.0000', '4.0000'])
        ->and(app(SourcingAllocation::class)->availableItems()->count())->toBe(0)
        ->and(fn () => $this->market->order($award, ['1', '0']))->toThrow(ValidationException::class);
});

it('membatalkan PR yang pemenangnya tidak jadi dipakai sama sekali', function () {
    $this->market->awarded();
    $requisition = PurchaseRequisition::query()->sole();
    expect($requisition->status)->toBe(RequisitionStatus::InSourcing);
    ($this->close)($requisition, 'Proyek dihentikan');

    expect($requisition->refresh()->status)->toBe(RequisitionStatus::Cancelled)->and(($this->balances)())->toBe(['reserved' => '0.00', 'committed' => '0.00']);
});

it('menolak selama sisanya masih dipegang proses lain', function () {
    $package = $this->market->published();
    $requisition = PurchaseRequisition::query()->sole();
    expect(fn () => ($this->close)($requisition))->toThrow(BusinessRuleException::class, (string) $package->number);
    app(FailPackage::class)->execute($this->office->officer, $package, SourcingStatus::Cancelled, 'Batal');

    $requisition = ($this->direct)();
    $draft = $this->market->directOrder($requisition, [['2', '500000']]);
    expect(fn () => ($this->close)($requisition))->toThrow(BusinessRuleException::class, 'PO belum disetujui')
        ->and($requisition->refresh()->status)->toBe(RequisitionStatus::PartiallyOrdered);
    app(CancelPurchaseOrder::class)->execute($this->office->officer, $draft, 'Batal');
    expect(($this->close)($requisition->refresh())->status)->toBe(RequisitionStatus::Ordered);
});

it('menolak selama kontrak dari pemenangnya belum selesai', function () {
    $contract = (new Agreement($this->market))->draft(['award_id' => $this->market->awarded()->id]);
    $requisition = PurchaseRequisition::query()->whereHas('items', fn ($items) => $items->where('sourced_quantity', '>', 0))->sole();

    expect(fn () => ($this->close)($requisition))->toThrow(BusinessRuleException::class, 'Kontrak belum selesai')
        ->and($requisition->refresh()->status)->toBe(RequisitionStatus::InSourcing)->and($contract->exists)->toBeTrue();
});

it('hanya untuk tim pengadaan, dengan alasan, dan pada status yang sesuai', function () {
    $requisition = ($this->direct)();

    foreach ([$this->office->requester, $this->office->finance, $this->office->management, superAdmin(), internalUser(RoleName::Auditor)] as $user) {
        expect(fn () => app(CloseRequisitionRemainder::class)->execute($user, $requisition, 'Alasan'))->toThrow(AuthorizationException::class);
    }

    expect(fn () => ($this->close)($requisition, ' '))->toThrow(ValidationException::class)
        ->and(fn () => ($this->close)($this->market->requisition()))->toThrow(AuthorizationException::class)
        ->and(($this->balances)()['committed'])->toBe('3000000.00');
});

it('mengurangi pemakaian rencana sebesar sisa yang ditutup', function () {
    $requisition = ($this->direct)();
    $year = $requisition->needed_at->year;
    $unplanned = fn (): string => array_reduce(app(PlanRealization::class)->monthly($this->office->finance, $year), fn (string $sum, array $row): string => bcadd($sum, $row['unplanned']->amount, 2), '0');
    $before = $unplanned();
    ($this->close)($requisition);

    expect(bcsub($before, $unplanned(), 2))->toBe('2000000.00');
});

it('tersedia di halaman PR dan jumlahnya tampil di layar serta API', function () {
    $requisition = ($this->direct)();
    actingInAdmin($this->office->requester);
    livewire(ViewRequisition::class, ['record' => $requisition->id])->assertActionHidden('closeRemainder');
    actingInAdmin($this->office->officer);
    livewire(ViewRequisition::class, ['record' => $requisition->id])->callAction('closeRemainder', ['reason' => 'Cukup'])->assertHasNoActionErrors();
    livewire(ViewRequisition::class, ['record' => $requisition->id])->assertActionHidden('closeRemainder')->assertSee('4 tidak jadi dipesan')->assertSee('Sisa PR ditutup');

    (new Integration($this->office->finance))->get("purchase-requisitions/{$requisition->id}")->assertOk()->assertJsonPath('data.items.0.closed_quantity', '4.0000');
});

it('tidak menampilkan tombol saat pengadaan masih berjalan', function () {
    $this->market->published();
    actingInAdmin($this->office->officer);
    livewire(ViewRequisition::class, ['record' => PurchaseRequisition::query()->sole()->id])->assertActionHidden('closeRemainder');
});
