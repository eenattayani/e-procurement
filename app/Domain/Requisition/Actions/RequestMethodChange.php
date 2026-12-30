<?php

namespace App\Domain\Requisition\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\Actions\SubmitForApproval;
use App\Domain\Requisition\Enums\MethodChangeStatus;
use App\Domain\Requisition\Enums\ProcurementMethod;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Requisition\Models\ProcurementMethodChange;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Domain\Requisition\ProcurementMethodSelector;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Mengusulkan metode selain default untuk PR yang sudah disetujui (PRD 3). */
class RequestMethodChange extends RequisitionAction
{
    public function __construct(private readonly SubmitForApproval $submit, private readonly ProcurementMethodSelector $methods) {}

    /** @param array<string, mixed> $data */
    public function execute(User $actor, PurchaseRequisition $requisition, array $data): ProcurementMethodChange
    {
        $this->authorize($actor, 'changeMethod', $requisition);

        $validated = Validator::make($data, [
            'method' => ['required', Rule::in(array_keys($this->methods->options()))],
            'reason' => ['required', 'string', 'max:1000'],
        ], attributes: ['method' => __('Metode'), 'reason' => __('Alasan')])->validate();

        return $this->transact($actor, function () use ($actor, $requisition, $validated): ProcurementMethodChange {
            $requisition = $this->lock($requisition);
            $method = ProcurementMethod::from($validated['method']);

            if ($requisition->status !== RequisitionStatus::Approved || $requisition->method === null) {
                throw new BusinessRuleException(__('Metode hanya dapat diganti setelah PR disetujui dan sebelum pengadaan dimulai.'));
            }

            if ($requisition->method === $method) {
                throw new BusinessRuleException(__('PR ini sudah memakai metode tersebut.'));
            }

            if ($requisition->methodChanges()->where('status', MethodChangeStatus::Proposed)->exists()) {
                throw new BusinessRuleException(__('Masih ada usulan metode yang belum diputuskan.'));
            }

            $change = $requisition->methodChanges()->make(['from_method' => $requisition->method, 'to_method' => $method, 'reason' => $validated['reason']]);
            $change->forceFill(['status' => MethodChangeStatus::Proposed, 'requested_by' => $actor->id])->save();

            Audit::record('requisition.method_change_requested', $requisition, ['method' => $requisition->method->value], ['method' => $method->value], ['note' => $validated['reason']]);
            $this->submit->execute($actor, $change);

            return $change;
        });
    }
}
