<?php

namespace App\Domain\Invoicing;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\User;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Money\Money;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Support\Facades\Notification;

/** Pesan invoice, dikirim lewat antrean setelah transaksi selesai. */
class InvoiceNotifier
{
    public function submitted(Invoice $invoice): void
    {
        $users = User::query()->permission(Permission::InvoicesVerify->value)->where('is_active', true)->get();
        Notification::send($users, new TemplatedNotification(TemplateCode::InvoiceSubmitted, $this->data($invoice), route('filament.admin.resources.invoices.view', $invoice), __('Buka invoice')));
    }

    /** @param array<string, string> $data */
    public function vendor(Invoice $invoice, TemplateCode $code, array $data = []): void
    {
        $accounts = VendorUser::query()->where(['vendor_id' => $invoice->vendor_id, 'is_active' => true])->whereNotNull('email_verified_at')->get();
        Notification::send($accounts, new TemplatedNotification($code, [...$this->data($invoice), ...$data], route('filament.vendor.resources.invoices.view', $invoice), __('Buka invoice')));
    }

    /** @return array<string, string> */
    private function data(Invoice $invoice): array
    {
        return [
            'nomor' => $invoice->vendor_invoice_number, 'po' => (string) $invoice->purchaseOrder()->first()?->number, 'vendor' => (string) $invoice->vendor()->first()?->name, 'total' => Money::of($invoice->total)->format(),
        ];
    }
}
