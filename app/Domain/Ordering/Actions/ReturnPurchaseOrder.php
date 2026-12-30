<?php

namespace App\Domain\Ordering\Actions;

use App\Domain\Approval\Enums\ApprovalStatus;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Support\Audit\AuditContext;
use App\Support\Exceptions\BusinessRuleException;

/** Dijalankan mesin approval saat PO ditolak atau diminta revisi. PO kembali ke draft (K-08). */
class ReturnPurchaseOrder extends OrderAction
{
    public function __construct(private readonly AuditContext $context) {}

    public function execute(ApprovalRequest $request, PurchaseOrder $order): void
    {
        if (! in_array($request->status, [ApprovalStatus::Rejected, ApprovalStatus::Revision], true) || ! $request->approvable()->is($order)) {
            throw new BusinessRuleException(__('PO belum diputuskan.'));
        }

        $this->transact($this->context->actor(), fn () => $this->transition($order, OrderStatus::Draft, 'order.returned'));
    }
}
