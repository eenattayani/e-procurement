<?php

namespace App\Domain\Ordering;

use App\Domain\Administration\Models\User;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Ordering\Models\PurchaseOrderVersion;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Money\Money;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Notification;

/** Pesan PO, dikirim lewat antrean setelah transaksi selesai. */
class OrderNotifier
{
    public function sent(PurchaseOrder $order, PurchaseOrderVersion $version): void
    {
        Notification::send($this->accounts($order), new OrderSentNotification($version->id, TemplateCode::OrderSent, [
            ...$this->data($order), 'versi' => (string) $version->version, 'total' => Money::of($order->total)->format(), 'kirim' => (string) $order->delivery_at?->format('d/m/Y'),
        ], $this->vendorUrl($order), __('Buka PO')));
    }

    /** @param array<string, string> $data */
    public function vendor(PurchaseOrder $order, TemplateCode $code, array $data = []): void
    {
        Notification::send($this->accounts($order), new TemplatedNotification($code, [...$this->data($order), ...$data], $this->vendorUrl($order), __('Buka PO')));
    }

    public function acknowledged(PurchaseOrder $order): void
    {
        $creator = User::query()->whereKey($order->created_by)->where('is_active', true)->get();

        Notification::send($creator, new TemplatedNotification(TemplateCode::OrderAcknowledged, [...$this->data($order), 'catatan' => $order->acknowledgement_note ?: '-'],
            route('filament.admin.resources.purchase-orders.view', $order), __('Buka PO')));
    }

    /** @return array<string, string> */
    private function data(PurchaseOrder $order): array
    {
        return ['nomor' => (string) $order->number, 'vendor' => (string) $order->vendor()->first()?->name];
    }

    /** @return Collection<int, VendorUser> */
    private function accounts(PurchaseOrder $order): Collection
    {
        return VendorUser::query()->where(['vendor_id' => $order->vendor_id, 'is_active' => true])->whereNotNull('email_verified_at')->get();
    }

    private function vendorUrl(PurchaseOrder $order): string
    {
        return route('filament.vendor.resources.orders.view', $order);
    }
}
