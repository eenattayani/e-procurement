<?php

namespace App\Domain\Requisition\Actions;

use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Support\Actions\Action;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;

/** Setiap perubahan mengunci baris PR lebih dulu, lalu anggaran. */
abstract class RequisitionAction extends Action
{
    protected function lock(PurchaseRequisition $requisition): PurchaseRequisition
    {
        return PurchaseRequisition::query()->lockForUpdate()->findOrFail($requisition->id);
    }

    protected function lockEditable(PurchaseRequisition $requisition): PurchaseRequisition
    {
        $requisition = $this->lock($requisition);

        if (! $requisition->status->isEditable()) {
            throw new BusinessRuleException(__('PR berstatus :status tidak dapat diubah.', ['status' => $requisition->status->label()]));
        }

        return $requisition;
    }

    /** @param array<string, mixed> $properties */
    protected function transition(PurchaseRequisition $requisition, RequisitionStatus $to, string $event, array $properties = []): void
    {
        $from = $requisition->status;

        if (! in_array($to, $from->allowedTransitions(), true)) {
            throw new BusinessRuleException(__('Status PR tidak dapat diubah dari :from menjadi :to.', ['from' => $from->label(), 'to' => $to->label()]));
        }

        $requisition->forceFill(['status' => $to])->save();
        Audit::record($event, $requisition, ['status' => $from->value], ['status' => $to->value], $properties);
    }
}
