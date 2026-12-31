<?php

namespace App\Domain\Invoicing\Actions;

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Administration\Models\Role;
use App\Domain\Administration\Models\User;
use App\Domain\Approval\Actions\SubmitForApproval;
use App\Domain\Approval\Enums\ApproverType;
use App\Domain\Approval\Models\ApprovalRuleStep;
use App\Domain\Approval\SegregationOfDuties;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Invoicing\InvoiceMatching;
use App\Domain\Invoicing\InvoiceTotals;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Master\Enums\TaxKind;
use App\Domain\Master\Models\Tax;
use App\Domain\Ordering\Models\DocumentTax;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Finance menetapkan PPh lalu mengajukan persetujuan. Invoice yang tidak cocok wajib beralasan dan melewati Procurement Manager (PRD 3).
 * Pencatat penerimaan PO tidak boleh memutuskan (PRD 2 butir 2).
 */
class SubmitInvoiceApproval extends InvoiceAction
{
    public function __construct(
        private readonly InvoiceMatching $matching,
        private readonly InvoiceTotals $totals,
        private readonly SegregationOfDuties $duties,
        private readonly SubmitForApproval $submit,
    ) {}

    /** @param array<string, mixed> $data */
    public function execute(User $actor, Invoice $invoice, array $data): Invoice
    {
        $this->authorize($actor, 'verify', $invoice);
        $validated = Validator::make($data, ['withholding_tax_id' => ['nullable', 'integer'], 'reason' => ['nullable', 'string', 'max:1000']], attributes: ['withholding_tax_id' => __('PPh'), 'reason' => __('Alasan')])->validate();

        return $this->transact($actor, function () use ($actor, $invoice, $validated): Invoice {
            [$order, $invoice] = $this->lock($invoice, InvoiceStatus::Verification, InvoiceStatus::Mismatch);
            $this->ensureNoPendingApproval($invoice);
            $isMismatch = $invoice->status === InvoiceStatus::Mismatch;

            if ($this->matching->hasWorsened($invoice, $order)) {
                throw new BusinessRuleException(__('Penerimaan berubah sejak pencocokan terakhir. Cocokkan ulang sebelum mengajukan.'));
            }

            if ($isMismatch && blank($validated['reason'] ?? null)) {
                throw ValidationException::withMessages(['reason' => __('Jelaskan mengapa invoice yang tidak cocok ini tetap diajukan.')]);
            }

            $additions = $invoice->taxes()->where('kind', TaxKind::Addition)->get()->toBase()->all();
            $this->totals->storeTaxes($invoice, [...$additions, ...$this->withholding($invoice, $validated['withholding_tax_id'] ?? null)]);
            $invoice->forceFill(['mismatch_reason' => $isMismatch ? $validated['reason'] : null])->save();
            Audit::record('invoice.approval_requested', $invoice, properties: $isMismatch ? ['note' => $validated['reason']] : []);
            $this->submit->execute($actor, $invoice, $isMismatch ? [$this->managerStep()] : [], $this->duties->receiverIds($order));

            return $invoice;
        });
    }

    /** @return list<DocumentTax> */
    private function withholding(Invoice $invoice, mixed $id): array
    {
        if ($id === null) {
            return [];
        }

        // PPh yang sama dengan salinan PO tetap memakai tarif saat PO dibuat (PRD 4.4).
        $copy = $invoice->taxes()->where('kind', TaxKind::Withholding)->where('tax_id', (int) $id)->first();

        if ($copy !== null) {
            return [$copy];
        }

        $tax = Tax::query()->where('kind', TaxKind::Withholding)->validOn(Invoice::today())->find((int) $id)
            ?? throw ValidationException::withMessages(['withholding_tax_id' => __('Pajak ini tidak berlaku hari ini.')]);

        return [(new DocumentTax)->forceFill(['tax_id' => $tax->id, ...$tax->only(['code', 'name', 'kind', 'rate', 'base_numerator', 'base_denominator'])])];
    }

    private function managerStep(): ApprovalRuleStep
    {
        return new ApprovalRuleStep([
            'approver_type' => ApproverType::Role, 'role_id' => Role::query()->where('name', RoleName::ProcurementManager->value)->firstOrFail()->id,
        ]);
    }
}
