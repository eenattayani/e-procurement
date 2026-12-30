<?php

namespace App\Domain\Sourcing\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\LatestOffers;
use App\Domain\Sourcing\Models\BidClarification;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\SourcingNotifier;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Templates\TemplateCode;
use Illuminate\Support\Facades\Validator;

/** Meminta penjelasan atas penawaran yang sudah dibuka. Klarifikasi tidak dapat mengubah harga. */
class RequestClarification extends SourcingAction
{
    public function __construct(private readonly LatestOffers $offers, private readonly SourcingNotifier $notifier) {}

    /** @param array<string, mixed> $data */
    public function execute(User $actor, SourcingPackage $package, array $data): BidClarification
    {
        $this->authorize($actor, 'manage', $package);
        $validated = Validator::make($data, ['participant_id' => ['required', 'integer'], 'question' => ['required', 'string', 'max:5000']],
            attributes: ['participant_id' => __('Peserta'), 'question' => __('Pertanyaan')])->validate();

        return $this->transact($actor, function () use ($actor, $package, $validated): BidClarification {
            $package = $this->lock($package, SourcingStatus::Evaluation);
            $participant = $package->participants()->with('vendor')->find($validated['participant_id']);

            if ($participant === null || ! $this->offers->openedBids($package)->contains('participant_id', $participant->id)) {
                throw new BusinessRuleException(__('Klarifikasi hanya untuk peserta yang penawarannya sudah dibuka.'));
            }

            $record = $package->clarifications()->make(['question' => $validated['question']]);
            $record->forceFill(['participant_id' => $participant->id, 'asked_by' => $actor->id])->save();
            Audit::record('sourcing.clarification_requested', $package, properties: ['note' => "{$participant->vendor?->name}: {$record->question}"]);
            $this->notifier->participant($package, $participant, TemplateCode::ClarificationRequested);

            return $record;
        });
    }
}
