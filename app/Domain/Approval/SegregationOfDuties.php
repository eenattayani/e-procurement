<?php

namespace App\Domain\Approval;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\Enums\ApprovalDocumentType;
use App\Domain\Approval\Enums\ApprovalStatus;
use App\Domain\Approval\Enums\ApprovalStepStatus;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Approval\Models\ApprovalStep;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Receiving\Models\Receipt;
use App\Domain\Receiving\Models\ReceiptReturn;
use App\Support\Exceptions\BusinessRuleException;
use Illuminate\Database\Eloquent\Builder;

/** Pemisahan wewenang antar dokumen (PRD 2 butir 2 dan 3). Butir 1 dijaga mesin approval lewat `excluded_user_ids`. */
class SegregationOfDuties
{
    public function __construct(private readonly DocumentContributors $contributors) {}

    /** @return string|null Alasan pengguna ini tidak boleh mencatat penerimaan PO tersebut */
    public function receivingProblem(User $user, PurchaseOrder $order): ?string
    {
        if ($order->created_by === $user->id || in_array($user->id, $this->contributors->ever($order->getMorphClass(), [$order->id]), true)
            || $order->approvalRequests()->where('submitted_by', $user->id)->exists()) {
            return __('Pembuat PO dan penyuntingnya tidak boleh mencatat penerimaan PO tersebut.');
        }

        $hasApproved = ApprovalStep::query()->where('status', ApprovalStepStatus::Approved)->where(fn (Builder $query) => $query->where('acted_by', $user->id)->orWhere('on_behalf_of_id', $user->id))
            ->whereHas('request', fn (Builder $request) => $request->where('document_type', ApprovalDocumentType::Invoice)->whereIn('approvable_id', Invoice::query()->where('purchase_order_id', $order->id)->select('id')))->exists();

        return $hasApproved ? __('Penyetuju invoice atas PO ini tidak boleh mencatat penerimaannya.') : null;
    }

    /** @return list<int> Semua yang pernah mencatat, mengubah, memeriksa, mengesahkan, meretur, atau membatalkan penerimaan PO ini */
    public function receiverIds(PurchaseOrder $order): array
    {
        $receipts = Receipt::query()->where('purchase_order_id', $order->id)->get();
        $returners = ReceiptReturn::query()->whereHas('item.receipt', fn (Builder $receipt) => $receipt->where('purchase_order_id', $order->id))->pluck('recorded_by');

        return $receipts->flatMap(fn (Receipt $receipt): array => [$receipt->created_by, $receipt->inspected_by, $receipt->posted_by])->concat($returners)
            ->concat($this->contributors->ever((new Receipt)->getMorphClass(), array_values($receipts->modelKeys())))->filter()->unique()->map(intval(...))->values()->all();
    }

    /** Pencatat baru juga dikecualikan dari persetujuan invoice PO ini yang sedang berjalan. */
    public function excludeFromRunningInvoices(User $user, PurchaseOrder $order): void
    {
        ApprovalRequest::query()->where('document_type', ApprovalDocumentType::Invoice)->where('status', ApprovalStatus::Pending)
            ->whereIn('approvable_id', Invoice::query()->where('purchase_order_id', $order->id)->select('id'))->lockForUpdate()->get()
            ->reject(fn (ApprovalRequest $request): bool => in_array($user->id, $request->excluded_user_ids, true))
            ->each(fn (ApprovalRequest $request) => $request->forceFill(['excluded_user_ids' => [...$request->excluded_user_ids, $user->id]])->save());
    }

    public function ensureMayReceive(User $user, PurchaseOrder $order): void
    {
        $problem = $this->receivingProblem($user, $order);

        if ($problem !== null) {
            throw new BusinessRuleException($problem);
        }
    }
}
