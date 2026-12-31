<?php

namespace App\Domain\Contract\Actions;

use App\Domain\Contract\Enums\TermStatus;
use App\Domain\Contract\Models\ContractTerm;
use App\Domain\Receiving\Enums\ReceiptStatus;
use App\Domain\Receiving\Models\Receipt;
use App\Support\Audit\AuditContext;
use App\Support\Modules\Module;

/** Termin selesai bila semua PO kontrak yang diterima per termin sudah mengesahkan termin itu. Kontrak sudah dikunci pemanggil. */
class SyncTermProgress extends ContractAction
{
    public function __construct(private readonly AuditContext $context) {}

    /** Pembatalan penerimaan tetap boleh setelah modul Kontrak dimatikan. */
    protected function module(): ?Module
    {
        return null;
    }

    public function execute(Receipt $receipt): void
    {
        $contractId = $receipt->term()->first()?->contract_id;

        if ($contractId === null) {
            return;
        }

        $this->transact($this->context->actor(), function () use ($contractId): void {
            $terms = ContractTerm::query()->where('contract_id', $contractId)->orderBy('sequence')->get();
            $receipts = Receipt::query()->whereIn('contract_term_id', $terms->pluck('id'))->where('status', '!=', ReceiptStatus::Cancelled)->get();
            $orders = $receipts->pluck('purchase_order_id')->unique();

            foreach ($terms as $term) {
                $posted = $receipts->where('contract_term_id', $term->id)->where('status', ReceiptStatus::Posted)->pluck('purchase_order_id')->unique();
                $status = $orders->isNotEmpty() && $posted->count() === $orders->count() ? TermStatus::Received : TermStatus::Pending;

                if ($term->status !== $status) {
                    $term->forceFill(['status' => $status])->save();
                }
            }
        });
    }
}
