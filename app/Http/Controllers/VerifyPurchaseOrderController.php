<?php

namespace App\Http\Controllers;

use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Support\Money\Money;
use App\Support\Settings\Settings;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Membandingkan PDF di tangan pembaca dengan catatan sistem. Hanya menampilkan identitas dan total PO. */
class VerifyPurchaseOrderController
{
    public function __invoke(Request $request, string $token, Settings $settings): Response
    {
        $order = PurchaseOrder::query()->where('verification_token', $token)->first();
        $latest = $order?->versions()->reorder('version', 'desc')->first();
        $version = $request->integer('v') > 0 ? $order?->versions()->where('version', $request->integer('v'))->first() : $latest;
        $state = match (true) {
            $order === null || $latest === null || $version === null => 'unknown',
            $order->status === OrderStatus::Cancelled => 'cancelled',
            $version->version < $latest->version => 'superseded',
            $order->version > $latest->version => 'revising',
            default => 'valid',
        };

        return response()->view('verify-order', [
            'state' => $state,
            'latest' => $latest?->version,
            'details' => $version === null || $state === 'unknown' ? [] : [
                __('Nomor PO') => $version->snapshot['number'],
                __('Versi') => (string) $version->version,
                __('Vendor') => $version->snapshot['vendor']['name'],
                __('Disetujui') => $version->approved_at?->timezone($settings->timezone())->format('d/m/Y'),
                __('Total termasuk pajak') => Money::of($version->snapshot['total'])->format(),
            ],
        ], $state === 'unknown' ? 404 : 200, ['X-Robots-Tag' => 'noindex', 'Cache-Control' => 'no-store']);
    }
}
