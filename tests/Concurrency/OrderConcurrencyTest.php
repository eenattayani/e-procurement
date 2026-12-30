<?php

use App\Domain\Budget\BudgetLedger;
use App\Domain\Ordering\Actions\SubmitPurchaseOrder;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Ordering\Models\PurchaseOrderAllocation;
use Tests\Market;

// Tanpa RefreshDatabase karena proses lain harus melihat data yang sudah di-commit.
beforeEach(function () {
    $this->artisan('migrate', ['--force' => true]);
    wipeTestDatabase();
    $this->market = new Market(1);
    $this->requisition = $this->market->requisition([['Kursi', '4', '1000000']]);
});

afterEach(fn () => wipeTestDatabase());

it('tidak memesan melebihi sisa PR saat beberapa PO dibuat bersamaan', function () {
    $call = [(string) $this->market->office->officer->id, (string) $this->requisition->id, base64_encode((string) json_encode($this->market->directData($this->requisition, [['3', '1000000']])))];
    $results = runTogether('save-order.php', array_fill(0, 4, $call));

    expect(array_keys($results, 'dibuat', true))->toHaveCount(1, implode(' | ', $results))
        ->and(PurchaseOrder::query()->count())->toBe(1)
        ->and((string) PurchaseOrderAllocation::query()->sum('quantity'))->toBe('3.0000');
});

it('membukukan komitmen beberapa PO dari satu PR yang disetujui bersamaan', function () {
    $this->market->quote($this->requisition);
    $orders = array_map(fn (): PurchaseOrder => app(SubmitPurchaseOrder::class)->execute($this->market->office->officer, $this->market->directOrder($this->requisition, [['2', '900000']])), [1, 2]);
    $results = runTogether('decide-approval.php', array_map(fn (PurchaseOrder $order): array => [(string) $this->market->office->manager->id, (string) currentStep($order)->id], $orders));

    expect($results)->toBe(['disetujui', 'disetujui'])
        ->and(PurchaseOrder::query()->where('status', OrderStatus::Approved)->count())->toBe(2)
        ->and($this->requisition->items()->sole()->ordered_quantity)->toBe('4.0000')
        ->and($this->requisition->refresh()->status->value)->toBe('ordered')
        ->and($this->market->budget->refresh()->only(['reserved', 'committed']))->toBe(['reserved' => '0.00', 'committed' => '3600000.00'])
        ->and(app(BudgetLedger::class)->discrepancies())->toBe([]);
});
