<?php

namespace App\Domain\Ordering;

use App\Domain\Master\Models\Tax;
use App\Domain\Ordering\Enums\OrderSource;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\DirectQuote;
use App\Domain\Ordering\Models\DocumentTax;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Support\CustomFields\CustomFieldDefinition;
use App\Support\CustomFields\CustomFieldType;
use App\Support\Money\Money;
use App\Support\Settings\Settings;

/** Kelengkapan PO sebelum diajukan. Kelayakan vendor dan anggaran diperiksa terpisah. */
class OrderReadiness
{
    public function __construct(private readonly Settings $settings) {}

    /** @return list<string> */
    public function problems(PurchaseOrder $order): array
    {
        $today = now($this->settings->timezone())->toDateString();

        return array_values(array_filter([
            $order->items()->doesntExist() ? __('Tambahkan minimal satu item.') : null,
            $order->payment_term_id === null ? __('Pilih syarat bayar.') : null,
            $order->delivery_at === null ? __('Isi jadwal kirim.') : null,
            $order->delivery_at !== null && $order->delivery_at->toDateString() < $today ? __('Jadwal kirim sudah lewat.') : null,
            blank($order->delivery_address) ? __('Isi alamat pengiriman.') : null,
            ...$order->taxes()->get()->map(fn (DocumentTax $tax): ?string => $this->isCurrent($tax, $today) ? null : __('Tarif :name sudah berubah. Buka dan simpan ulang PO ini lebih dulu.', ['name' => $tax->name]))->all(),
            ...($order->source === OrderSource::Direct ? $this->directProblems($order) : []),
            ...$this->customFieldProblems($order),
        ]));
    }

    private function isCurrent(DocumentTax $copy, string $today): bool
    {
        $tax = Tax::query()->validOn($today)->find($copy->tax_id);

        return $tax !== null && $tax->rate === $copy->rate && $tax->base_numerator === $copy->base_numerator && $tax->base_denominator === $copy->base_denominator;
    }

    /** @return list<string|null> */
    private function directProblems(PurchaseOrder $order): array
    {
        /** @var PurchaseRequisition $requisition */
        $requisition = $order->requisition()->firstOrFail();
        $quoted = $requisition->directQuotes()->get()->map(fn (DirectQuote $quote): int => $quote->vendor_id)->unique();
        $minimum = $this->settings->integer('procurement.direct_min_quotes');
        $limit = Money::of($this->settings->string('procurement.direct_max'));
        $total = Money::of((string) PurchaseOrder::query()->where('requisition_id', $requisition->id)->where('status', '!=', OrderStatus::Cancelled)->sum('total'));

        return [
            $quoted->contains($order->vendor_id) ? null : __('Catat penawaran dari vendor PO ini di halaman PR.'),
            $quoted->count() < $minimum ? __('Pembelian langsung membutuhkan penawaran dari minimal :min vendor. Saat ini :count.', ['min' => $minimum, 'count' => $quoted->count()]) : null,
            // Metode yang diganti lewat persetujuan tidak lagi dibatasi nilai.
            $requisition->method_override_reason === null && $total->compare($limit) > 0
                ? __('Total PO dari PR ini :total, melebihi batas pembelian langsung :limit. Usulkan penggantian metode.', ['total' => $total->format(), 'limit' => $limit->format()]) : null,
        ];
    }

    /** @return list<string> */
    private function customFieldProblems(PurchaseOrder $order): array
    {
        $values = $order->customFields();

        return CustomFieldDefinition::query()->activeFor($order::customFieldEntity())->where('is_required', true)->get()
            ->filter(fn (CustomFieldDefinition $field): bool => $field->type === CustomFieldType::Checkbox ? ($values[$field->key] ?? null) !== true : blank($values[$field->key] ?? null))
            ->map(fn (CustomFieldDefinition $field): string => __('Isi :field.', ['field' => $field->label]))
            ->values()->all();
    }
}
