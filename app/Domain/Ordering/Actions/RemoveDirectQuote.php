<?php

namespace App\Domain\Ordering\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\DirectQuote;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Files\PrivateFile;
use App\Support\Money\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Menghapus penawaran yang salah catat, selama belum menjadi dasar PO yang diajukan. */
class RemoveDirectQuote extends OrderAction
{
    public function execute(User $actor, DirectQuote $quote): void
    {
        $this->authorize($actor, 'delete', $quote);

        $this->transact($actor, function () use ($quote): void {
            $requisition = PurchaseRequisition::query()->lockForUpdate()->findOrFail($quote->requisition_id);
            $quote = $requisition->directQuotes()->with(['vendor', 'file'])->findOrFail($quote->id);

            if (PurchaseOrder::query()->where('requisition_id', $requisition->id)->whereNotIn('status', [OrderStatus::Draft, OrderStatus::Cancelled])->exists()) {
                throw new BusinessRuleException(__('Penawaran tidak dapat dihapus karena sudah menjadi dasar PO.'));
            }

            Audit::record('requisition.quote_removed', $requisition, properties: ['note' => $quote->vendor?->name.' ('.Money::of($quote->amount)->format().')']);
            $file = $quote->file;
            $file?->delete();
            $quote->delete();

            if ($file instanceof PrivateFile) {
                DB::afterCommit(fn () => Storage::disk($file->disk)->delete($file->path));
            }
        });
    }
}
