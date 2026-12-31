<?php

namespace App\Domain\Ordering;

use App\Domain\Approval\Enums\ApprovalStatus;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Approval\Models\ApprovalStep;
use App\Domain\Ordering\Models\DocumentTax;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Ordering\Models\PurchaseOrderItem;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Domain\Vendor\Models\Vendor;

/**
 * Isi PO sebagai data tetap untuk PDF, portal vendor, dan riwayat versi.
 *
 * @phpstan-type SnapshotLine array{description: string, specification: string|null, quantity: string, unit: string, unit_price: string, discount: string, line_total: string}
 * @phpstan-type SnapshotTax array{name: string, rate: string, base_factor: string|null, kind: string, amount: string}
 * @phpstan-type Snapshot array{number: string, version: int, vendor: array<string, string|null>, items: list<SnapshotLine>, subtotal: string, discount: string, tax_base: string, tax_total: string, total: string, taxes: list<SnapshotTax>, contract?: string|null, payment_term: string|null, delivery_at: string|null, delivery_address: string|null, note: string|null, requisitions: list<string>, approvers: list<array{name: string, time: string}>}
 */
class OrderSnapshot
{
    /** @return Snapshot */
    public function build(PurchaseOrder $order): array
    {
        /** @var Vendor $vendor */
        $vendor = $order->vendor()->firstOrFail();

        return [
            'number' => (string) $order->number,
            'version' => $order->version,
            'vendor' => $vendor->only(['name', 'number', 'npwp', 'address', 'city', 'province', 'postal_code', 'phone', 'email']),
            'items' => $order->items()->with('unit')->get()->toBase()->map(fn (PurchaseOrderItem $item): array => [
                'description' => $item->description, 'specification' => $item->specification, 'quantity' => $item->quantity, 'unit' => (string) $item->unit?->name,
                'unit_price' => $item->unit_price, 'discount' => $item->discount, 'line_total' => $item->line_total,
            ])->values()->all(),
            ...$order->only(['subtotal', 'discount', 'tax_base', 'tax_total', 'total', 'delivery_address', 'note']),
            'taxes' => $order->taxes()->orderBy('id')->get()->toBase()->map(fn (DocumentTax $tax): array => ['name' => $tax->name, 'rate' => $tax->rate, 'base_factor' => $tax->base_numerator === $tax->base_denominator ? null : "{$tax->base_numerator}/{$tax->base_denominator}", 'kind' => $tax->kind->value, 'amount' => $tax->tax_amount])->values()->all(),
            'contract' => $order->contract()->first()?->number,
            'payment_term' => $order->paymentTerm()->first()?->name,
            'delivery_at' => $order->delivery_at?->toDateString(),
            'requisitions' => $order->requisitions()->orderBy('id')->get()->toBase()->map(fn (PurchaseRequisition $requisition): string => (string) $requisition->number)->values()->all(),
            'approvers' => $this->approvers($order),
        ];
    }

    /** @return list<array{name: string, time: string}> */
    private function approvers(PurchaseOrder $order): array
    {
        /** @var ApprovalRequest|null $request */
        $request = $order->approvalRequests()->where('status', ApprovalStatus::Approved)->latest('cycle')->first();

        return $request === null ? [] : $request->steps()->with('actor')->whereNotNull('acted_at')->get()->toBase()
            ->map(fn (ApprovalStep $step): array => ['name' => (string) $step->actor?->name, 'time' => (string) $step->acted_at?->toIso8601String()])->values()->all();
    }
}
