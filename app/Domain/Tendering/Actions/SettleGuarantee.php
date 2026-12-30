<?php

namespace App\Domain\Tendering\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Tendering\Enums\GuaranteeStatus;
use App\Domain\Tendering\Models\Guarantee;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Mengembalikan jaminan ke vendor atau mencairkannya. Keputusannya tidak dapat diubah. */
class SettleGuarantee extends TenderAction
{
    /** @param array<string, mixed> $data */
    public function execute(User $actor, Guarantee $guarantee, array $data): Guarantee
    {
        $package = $guarantee->package()->firstOrFail();
        $this->authorize($actor, 'manage', $package);
        $validated = Validator::make($data, [
            'status' => ['required', Rule::in([GuaranteeStatus::Returned->value, GuaranteeStatus::Claimed->value])], 'note' => ['required_if:status,'.GuaranteeStatus::Claimed->value, 'nullable', 'string', 'max:1000'],
        ], attributes: ['status' => __('Status'), 'note' => __('Catatan')])->validate();

        return $this->transact($actor, function () use ($actor, $package, $guarantee, $validated): Guarantee {
            $package = $this->lock($package);
            $guarantee = $package->guarantees()->lockForUpdate()->findOrFail($guarantee->id);

            if ($guarantee->status !== GuaranteeStatus::Active) {
                throw new BusinessRuleException(__('Jaminan ini sudah :status.', ['status' => mb_strtolower($guarantee->status->label())]));
            }

            $guarantee->forceFill(['status' => GuaranteeStatus::from($validated['status']), 'status_note' => $validated['note'] ?? null, 'settled_by' => $actor->id, 'settled_at' => now()])->save();
            Audit::record('sourcing.guarantee_settled', $package, properties: ['note' => trim("{$guarantee->issuer} {$guarantee->number}: {$guarantee->status->label()}. {$guarantee->status_note}")]);

            return $guarantee;
        });
    }
}
