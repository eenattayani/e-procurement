<?php

namespace App\Domain\Receiving;

use App\Domain\Receiving\Models\Receipt;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Support\Facades\Notification;

/** Pesan penerimaan untuk vendor, dikirim lewat antrean setelah transaksi selesai. */
class ReceiptNotifier
{
    /** @param array<string, string> $data */
    public function vendor(Receipt $receipt, TemplateCode $code, array $data = []): void
    {
        $order = $receipt->purchaseOrder()->with('vendor')->firstOrFail();
        $accounts = VendorUser::query()->where(['vendor_id' => $order->vendor_id, 'is_active' => true])->whereNotNull('email_verified_at')->get();
        Notification::send($accounts, new TemplatedNotification($code, [
            'nomor' => (string) $receipt->number, 'po' => (string) $order->number, 'vendor' => (string) $order->vendor?->name, 'tanggal' => $receipt->received_at->format('d/m/Y'), ...$data,
        ], route('filament.vendor.resources.orders.view', $order), __('Buka PO')));
    }
}
