<?php

namespace App\Domain\Tendering\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Evaluation\Enums\AwardStatus;
use App\Domain\Evaluation\Models\Award;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\LatestOffers;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\Models\SourcingParticipant;
use App\Domain\Tendering\Enums\GuaranteeStatus;
use App\Domain\Tendering\Enums\GuaranteeType;
use App\Domain\Tendering\Models\Guarantee;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Files\StorePrivateFile;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Mencatat jaminan. Jaminan penawaran baru dapat dicatat setelah pembukaan,
 * karena catatan yang lebih awal menunjukkan siapa yang akan menawar (K-14).
 */
class RecordGuarantee extends TenderAction
{
    public function __construct(private readonly LatestOffers $offers, private readonly StorePrivateFile $files, private readonly Settings $settings) {}

    /** @param array<string, mixed> $data */
    public function execute(User $actor, SourcingPackage $package, array $data): Guarantee
    {
        $this->authorize($actor, 'manage', $package);
        $data['type'] = ($data['type'] ?? null) instanceof GuaranteeType ? $data['type']->value : ($data['type'] ?? null);
        $validated = Validator::make($data, [
            'type' => ['required', Rule::enum(GuaranteeType::class)], 'vendor_id' => ['required', 'integer'],
            'issuer' => ['required', 'string', 'max:255'],
            'number' => ['required', 'string', 'max:100', Rule::unique('guarantees')->where(fn ($query) => $query->where(['type' => $data['type'], 'issuer' => $data['issuer'] ?? null]))],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999999999'], 'valid_until' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now($this->settings->timezone())->toDateString()], 'file' => ['nullable', 'file'],
        ], attributes: [
            'type' => __('Jenis jaminan'), 'vendor_id' => __('Vendor'), 'issuer' => __('Penerbit'), 'number' => __('Nomor jaminan'), 'amount' => __('Nilai'), 'valid_until' => __('Berlaku sampai'), 'file' => __('Berkas'),
        ])->validate();

        return $this->transact($actor, function () use ($actor, $package, $validated): Guarantee {
            $type = GuaranteeType::from($validated['type']);
            $package = $this->lock($package, ...($type === GuaranteeType::Bid
                ? [SourcingStatus::Opened, SourcingStatus::Evaluation, SourcingStatus::AwardApproval, SourcingStatus::Awarded, SourcingStatus::Objection]
                : [SourcingStatus::Awarded, SourcingStatus::Objection, SourcingStatus::Completed]));
            $owner = $type === GuaranteeType::Bid ? $this->bidder($package, (int) $validated['vendor_id']) : $this->winner($package, (int) $validated['vendor_id']);

            $guarantee = $package->guarantees()->make([...collect($validated)->only(['type', 'issuer', 'number', 'amount', 'valid_until'])->all()]);
            $guarantee->owner()->associate($owner);
            $guarantee->forceFill(['status' => GuaranteeStatus::Active, 'recorded_by' => $actor->id])->save();

            if (isset($validated['file'])) {
                $this->files->execute($actor, $validated['file'], 'guarantee', $guarantee);
            }

            Audit::record('sourcing.guarantee_recorded', $package, properties: ['note' => "{$type->label()}: {$guarantee->issuer} {$guarantee->number}"]);

            return $guarantee;
        });
    }

    private function bidder(SourcingPackage $package, int $vendorId): SourcingParticipant
    {
        return $this->offers->openedBids($package)->firstWhere('participant.vendor_id', $vendorId)->participant
            ?? throw new BusinessRuleException(__('Jaminan penawaran hanya untuk peserta yang penawarannya sudah dibuka.'));
    }

    private function winner(SourcingPackage $package, int $vendorId): Award
    {
        return $package->awards()->where(['vendor_id' => $vendorId, 'status' => AwardStatus::Approved])->first()
            ?? throw new BusinessRuleException(__('Jaminan pelaksanaan hanya untuk pemenang yang sudah disetujui.'));
    }
}
