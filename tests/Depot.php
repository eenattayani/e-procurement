<?php

namespace Tests;

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Administration\Models\User;
use App\Domain\Ordering\Actions\AcknowledgePurchaseOrder;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Receiving\Actions\InspectReceipt;
use App\Domain\Receiving\Actions\PostReceipt;
use App\Domain\Receiving\Actions\SaveReceipt;
use App\Domain\Receiving\Models\Receipt;
use App\Domain\Vendor\Models\VendorUser;

/** Penerimaan atas PO pembelian langsung: 10 kursi @Rp500.000 dan 4 meja @Rp1.000.000 dari vendor pertama. */
final class Depot
{
    public User $warehouse;

    public VendorUser $vendor;

    public function __construct(public Market $market)
    {
        $this->warehouse = internalUser(RoleName::Warehouse);
        $this->vendor = $market->vendors[0];
    }

    /**
     * PO yang sudah dikonfirmasi vendor.
     *
     * @param  array<string, mixed>  $overrides
     * @param  list<array{string, string, string}>|null  $items
     */
    public function order(array $overrides = [], ?array $items = null): PurchaseOrder
    {
        $requisition = $this->market->requisition($items ?? [['Kursi', '10', '500000'], ['Meja', '4', '1000000']]);
        $this->market->quote($requisition);

        return app(AcknowledgePurchaseOrder::class)->execute($this->vendor, $this->market->sentOrder($this->market->directOrder($requisition, overrides: $overrides)), null)->refresh();
    }

    /**
     * @param  list<string>  $quantities  Berurutan menurut item PO
     * @param  array<string, mixed>  $overrides
     */
    public function data(PurchaseOrder $order, array $quantities, array $overrides = []): array
    {
        return [
            'type' => 'goods', 'received_at' => now('Asia/Jakarta')->toDateString(), 'delivery_note_number' => 'SJ-1', 'note' => null,
            'lines' => $order->items()->get()->values()->map(fn ($item, int $index): array => ['id' => $item->id, 'quantity' => $quantities[$index] ?? '0'])->all(), ...$overrides,
        ];
    }

    /** @param list<string> $quantities */
    public function draft(PurchaseOrder $order, array $quantities = ['10', '4'], array $overrides = []): Receipt
    {
        return app(SaveReceipt::class)->execute($this->warehouse, $this->data($order, $quantities, $overrides), $order);
    }

    /** @param list<string>|null $accepted Berurutan menurut item penerimaan */
    public function inspect(Receipt $receipt, ?array $accepted = null): Receipt
    {
        return app(InspectReceipt::class)->execute($this->warehouse, $receipt, ['items' => $receipt->items()->get()->values()
            ->mapWithKeys(fn ($item, int $index): array => [$item->id => ['accepted' => $accepted[$index] ?? $item->quantity_received, 'nonconformity' => isset($accepted[$index]) ? 'Rusak' : null]])->all()]);
    }

    /**
     * @param  list<string>  $quantities
     * @param  list<string>|null  $accepted
     */
    public function posted(PurchaseOrder $order, array $quantities = ['10', '4'], ?array $accepted = null, array $overrides = []): Receipt
    {
        return app(PostReceipt::class)->execute($this->warehouse, $this->inspect($this->draft($order, $quantities, $overrides), $accepted))->refresh();
    }
}
