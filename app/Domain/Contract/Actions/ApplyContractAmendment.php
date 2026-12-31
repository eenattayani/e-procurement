<?php

namespace App\Domain\Contract\Actions;

use App\Domain\Approval\Enums\ApprovalStatus;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Contract\ContractCeiling;
use App\Domain\Contract\ContractNotifier;
use App\Domain\Contract\Enums\AmendmentStatus;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Models\ContractAmendment;
use App\Domain\Contract\Models\ContractTerm;
use App\Domain\Contract\TermAmounts;
use App\Support\Audit\Audit;
use App\Support\Audit\AuditContext;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Money\Money;
use App\Support\Templates\TemplateCode;

/** Dijalankan mesin approval. Kontrak yang sudah berakhir aktif kembali bila tanggal barunya belum lewat. */
class ApplyContractAmendment extends ContractAction
{
    public function __construct(
        private readonly AuditContext $context,
        private readonly ContractCeiling $ceiling,
        private readonly TermAmounts $amounts,
        private readonly ContractNotifier $notifier,
    ) {}

    public function execute(ApprovalRequest $request, ContractAmendment $amendment): void
    {
        if ($request->status !== ApprovalStatus::Approved || ! $request->approvable()->is($amendment)) {
            throw new BusinessRuleException(__('Addendum belum disetujui.'));
        }

        $this->transact($this->context->actor(), function () use ($amendment): void {
            $contract = $this->lock($amendment->contract()->firstOrFail(), ContractStatus::Active, ContractStatus::Expired);
            $value = Money::of($contract->current_value)->add(Money::of($amendment->value_change));

            if ($value->compare($this->ceiling->ordered($contract)) < 0) {
                throw new BusinessRuleException(__('Nilai setelah addendum tidak boleh di bawah total PO sebesar :total.', ['total' => $this->ceiling->ordered($contract)->format()]));
            }

            if (! $value->equals(Money::of($contract->current_value))) {
                $terms = $contract->terms()->get()->toBase();
                $this->amounts->apply($value, $terms);
                $terms->each(fn (ContractTerm $term) => $term->save());
            }

            $contract->forceFill(['current_value' => $value->amount, 'ends_at' => $amendment->new_ends_at ?? $contract->ends_at])->save();
            $amendment->forceFill(['status' => AmendmentStatus::Approved, 'decided_at' => now()])->save();
            Audit::record('contract.amended', $contract, properties: ['note' => __('Addendum :number. Nilai :value, berakhir :date.', ['number' => $amendment->number, 'value' => $value->format(), 'date' => $contract->ends_at->format('d/m/Y')])]);

            if ($contract->status === ContractStatus::Expired && ! $contract->isPastEnd()) {
                $this->transition($contract, ContractStatus::Active, 'contract.extended');
            }

            $this->notifier->vendor($contract, TemplateCode::ContractAmended, ['addendum' => (string) $amendment->number, 'nilai' => $value->format()]);
        });
    }
}
