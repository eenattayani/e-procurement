<?php

namespace App\Domain\Contract\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\Actions\SubmitForApproval;
use App\Domain\Contract\ContractCeiling;
use App\Domain\Contract\Enums\AmendmentStatus;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Models\Contract;
use App\Domain\Contract\Models\ContractAmendment;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Files\StorePrivateFile;
use App\Support\Money\Money;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Mengajukan perubahan nilai, perpanjangan, atau pemendekan masa berlaku. Kontrak baru berubah setelah disetujui. */
class SubmitContractAmendment extends ContractAction
{
    public function __construct(private readonly SubmitForApproval $submit, private readonly StorePrivateFile $files, private readonly ContractCeiling $ceiling) {}

    /** @param array<string, mixed> $data */
    public function execute(User $actor, Contract $contract, array $data): ContractAmendment
    {
        $this->authorize($actor, 'manage', $contract);
        $validated = Validator::make($data, [
            'value_change' => ['nullable', 'numeric', 'decimal:0,2', 'min:-9999999999999999', 'max:9999999999999999'], 'new_ends_at' => ['nullable', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:1000'], 'file' => ['required', 'file'],
        ], attributes: ['value_change' => __('Perubahan nilai'), 'new_ends_at' => __('Tanggal akhir baru'), 'reason' => __('Alasan'), 'file' => __('Dokumen addendum')])->validate();

        return $this->transact($actor, function () use ($actor, $contract, $validated): ContractAmendment {
            $contract = $this->lock($contract, ContractStatus::Active, ContractStatus::Expired);

            if ($contract->openAmendment() !== null) {
                throw new BusinessRuleException(__('Masih ada addendum yang menunggu persetujuan.'));
            }

            $endsAt = $validated['new_ends_at'] ?? null;
            $endsAt = $endsAt === $contract->ends_at->toDateString() ? null : $endsAt;
            $amendment = $contract->amendments()->make(['value_change' => Money::of((string) ($validated['value_change'] ?? '0'))->amount, 'new_ends_at' => $endsAt, 'reason' => $validated['reason']]);
            $amendment->forceFill([
                'number' => (int) $contract->amendments()->max('number') + 1, 'previous_value' => $contract->current_value, 'previous_ends_at' => $contract->ends_at,
                'status' => AmendmentStatus::PendingApproval, 'created_by' => $actor->id,
            ]);
            $this->ensureValid($contract, $amendment);
            $amendment->save();
            $this->files->execute($actor, $validated['file'], 'contract_amendment', $amendment);
            Audit::record('contract.amendment_submitted', $contract, properties: ['note' => __('Addendum :number. :reason', ['number' => $amendment->number, 'reason' => $amendment->reason])]);
            $this->submit->execute($actor, $amendment);

            return $amendment;
        });
    }

    private function ensureValid(Contract $contract, ContractAmendment $amendment): void
    {
        $change = Money::of($amendment->value_change);

        if ($change->equals(Money::zero()) && $amendment->new_ends_at === null) {
            throw ValidationException::withMessages(['value_change' => __('Isi perubahan nilai, tanggal akhir baru, atau keduanya.')]);
        }

        if ($amendment->new_ends_at !== null && $amendment->new_ends_at->toDateString() < max(Contract::today(), $contract->starts_at->toDateString())) {
            throw ValidationException::withMessages(['new_ends_at' => __('Tanggal akhir baru tidak boleh sebelum hari ini atau sebelum kontrak mulai.')]);
        }

        if ($contract->status === ContractStatus::Expired && $amendment->new_ends_at === null) {
            throw ValidationException::withMessages(['new_ends_at' => __('Kontrak ini sudah berakhir. Isi tanggal akhir baru untuk memperpanjangnya.')]);
        }

        if ($amendment->newValue()->compare(Money::zero()) <= 0 || $amendment->newValue()->compare($this->ceiling->ordered($contract)) < 0) {
            throw ValidationException::withMessages(['value_change' => __('Nilai setelah addendum tidak boleh di bawah total PO sebesar :total.', ['total' => $this->ceiling->ordered($contract)->format()])]);
        }
    }
}
