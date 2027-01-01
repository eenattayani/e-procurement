<?php

namespace App\Domain\Contract\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Models\Contract;
use App\Domain\Tendering\Enums\GuaranteeStatus;
use App\Domain\Tendering\Enums\GuaranteeType;
use App\Domain\Tendering\Models\Guarantee;
use App\Support\Audit\Audit;
use App\Support\Files\StorePrivateFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Jaminan pelaksanaan pada kontrak. Jaminan yang sudah dicatat di tender asalnya tampil sendiri dan tidak perlu diulang. */
class RecordContractGuarantee extends ContractAction
{
    public function __construct(private readonly StorePrivateFile $files) {}

    /** @param array<string, mixed> $data */
    public function execute(User $actor, Contract $contract, array $data): Guarantee
    {
        $this->authorize($actor, 'manage', $contract);
        $type = GuaranteeType::Performance;
        $validated = Validator::make($data, [
            'issuer' => ['required', 'string', 'max:255'],
            'number' => ['required', 'string', 'max:100', Rule::unique('guarantees')->where(fn ($query) => $query->where(['type' => $type->value, 'issuer' => $data['issuer'] ?? null]))],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999999999'], 'valid_until' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.Contract::today()], 'file' => ['nullable', 'file'],
        ], attributes: ['issuer' => __('Penerbit'), 'number' => __('Nomor jaminan'), 'amount' => __('Nilai'), 'valid_until' => __('Berlaku sampai'), 'file' => __('Berkas')])->validate();

        return $this->transact($actor, function () use ($actor, $contract, $type, $validated): Guarantee {
            $contract = $this->lock($contract, ContractStatus::Draft, ContractStatus::PendingApproval, ContractStatus::Active, ContractStatus::Expired);
            $guarantee = new Guarantee([...collect($validated)->only(['issuer', 'number', 'amount', 'valid_until'])->all(), 'type' => $type]);
            $guarantee->owner()->associate($contract);
            $guarantee->forceFill(['package_id' => null, 'contract_id' => $contract->id, 'status' => GuaranteeStatus::Active, 'recorded_by' => $actor->id])->save();

            if (isset($validated['file'])) {
                $this->files->execute($actor, $validated['file'], 'guarantee', $guarantee);
            }

            Audit::record('contract.guarantee_recorded', $contract, properties: ['note' => "{$guarantee->issuer} {$guarantee->number}"]);

            return $guarantee;
        });
    }
}
