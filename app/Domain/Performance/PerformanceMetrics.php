<?php

namespace App\Domain\Performance;

use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Performance\Enums\CriterionSource;
use App\Domain\Receiving\Enums\ReceiptStatus;
use App\Domain\Receiving\Models\Receipt;
use App\Domain\Receiving\Models\ReceiptItem;
use App\Domain\Vendor\Models\Vendor;
use App\Support\Money\Money;
use Illuminate\Database\Eloquent\Builder;

/** Nilai usulan dari penerimaan yang sudah disahkan (M14). Tanpa data, usulannya kosong dan penilai mengisi sendiri. */
class PerformanceMetrics
{
    /** @return array{score: string|null, basis: string|null} */
    public function suggest(CriterionSource $source, Vendor $vendor, EvaluationPeriod $period): array
    {
        return match ($source) {
            CriterionSource::Quality => $this->quality($vendor, $period),
            CriterionSource::Timeliness => $this->timeliness($vendor, $period),
            CriterionSource::Manual => ['score' => null, 'basis' => null],
        };
    }

    /** @return Builder<Vendor> Vendor yang menerima PO atau mengirim barang/jasa pada periode ini */
    public function vendors(EvaluationPeriod $period): Builder
    {
        $range = [$period->start()->toDateString(), $period->end()->toDateString()];

        return Vendor::query()->where(fn (Builder $active) => $active
            ->whereIn('id', PurchaseOrder::query()->select('vendor_id')->whereHas('receipts', fn (Builder $receipts) => $receipts->where('status', ReceiptStatus::Posted)->whereBetween('received_at', $range)))
            ->orWhereIn('id', PurchaseOrder::query()->select('vendor_id')->whereNotNull('sent_at')->where('status', '!=', OrderStatus::Cancelled)->whereBetween('delivery_at', $range)));
    }

    /**
     * Rata-rata per baris, karena satuan tiap barang berbeda. Barang yang diretur dihitung tidak sesuai.
     *
     * @return array{score: string|null, basis: string|null}
     */
    private function quality(Vendor $vendor, EvaluationPeriod $period): array
    {
        $row = ReceiptItem::query()
            ->whereIn('receipt_id', $this->receipts($vendor, $period)->select('receipts.id'))
            ->selectRaw('COUNT(*) as line_count, SUM(quantity_accepted - quantity_returned < quantity_received) as problem_count, AVG((quantity_accepted - quantity_returned) / quantity_received) * 100 as score')
            ->toBase()->first();
        $lines = (int) ($row->line_count ?? 0);

        return $lines === 0 ? ['score' => null, 'basis' => __('Tidak ada penerimaan pada periode ini.')] : [
            'score' => Money::of((string) $row->score)->amount,
            'basis' => __(':problems dari :lines baris penerimaan ditolak atau diretur sebagian atau seluruhnya.', ['problems' => (int) $row->problem_count, 'lines' => $lines]),
        ];
    }

    /**
     * Penerimaan tepat waktu dibagi semua penerimaan. PO yang jatuh tempo tanpa pengiriman dihitung satu kali terlambat.
     *
     * @return array{score: string|null, basis: string|null}
     */
    private function timeliness(Vendor $vendor, EvaluationPeriod $period): array
    {
        $row = $this->receipts($vendor, $period)->join('purchase_orders', 'purchase_orders.id', '=', 'receipts.purchase_order_id')->whereNotNull('purchase_orders.delivery_at')
            ->selectRaw('COUNT(*) as total, COALESCE(SUM(receipts.received_at <= purchase_orders.delivery_at), 0) as on_time')->toBase()->first();
        $missing = PurchaseOrder::query()->where('vendor_id', $vendor->id)->whereNotNull('sent_at')->where('status', '!=', OrderStatus::Cancelled)
            ->whereBetween('delivery_at', [$period->start()->toDateString(), $period->end()->toDateString()])
            ->whereDoesntHave('receipts', fn (Builder $receipts) => $receipts->where('status', ReceiptStatus::Posted)->where('received_at', '<=', $period->end()->toDateString()))
            ->count();
        $onTime = (int) ($row->on_time ?? 0);
        $total = (int) ($row->total ?? 0) + $missing;

        return $total === 0 ? ['score' => null, 'basis' => __('Tidak ada pengiriman berjadwal pada periode ini.')] : [
            'score' => Money::of('100')->portion((string) $onTime, (string) $total)->amount,
            'basis' => __(':on_time dari :total pengiriman tepat waktu.', ['on_time' => $onTime, 'total' => $total]).($missing === 0 ? '' : ' '.__(':missing PO lewat jadwal tanpa pengiriman.', ['missing' => $missing])),
        ];
    }

    /** @return Builder<Receipt> */
    private function receipts(Vendor $vendor, EvaluationPeriod $period): Builder
    {
        return Receipt::query()->where('receipts.status', ReceiptStatus::Posted)
            ->whereBetween('receipts.received_at', [$period->start()->toDateString(), $period->end()->toDateString()])
            ->whereIn('receipts.purchase_order_id', PurchaseOrder::query()->select('id')->where('vendor_id', $vendor->id));
    }
}
