<?php

namespace App\Domain\Sourcing\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Sourcing\Enums\RoundType;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\Models\SourcingRound;
use App\Domain\Sourcing\SourcingNotifier;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Templates\TemplateCode;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Validator;

/** Putaran harga baru yang tersegel untuk peserta yang lulus evaluasi (K-25). */
class StartNegotiation extends SourcingAction
{
    public function __construct(private readonly SourcingNotifier $notifier) {}

    /** @param array<string, mixed> $data */
    public function execute(User $actor, SourcingPackage $package, array $data): SourcingRound
    {
        $this->authorize($actor, 'manage', $package);
        $validated = Validator::make($data, [
            'participant_ids' => ['required', 'array', 'min:1'], 'participant_ids.*' => ['integer', 'distinct'], 'deadline' => ['required', 'date', 'after:now'], 'note' => ['nullable', 'string', 'max:2000'],
        ], attributes: ['participant_ids' => __('Peserta'), 'deadline' => __('Batas waktu'), 'note' => __('Pesan untuk peserta')])->validate();

        return $this->transact($actor, function () use ($actor, $package, $validated): SourcingRound {
            $package = $this->lock($package, SourcingStatus::Evaluation);
            $previous = $this->lockCurrentRound($package);

            if ($package->evaluation_locked_at === null) {
                throw new BusinessRuleException(__('Kunci hasil evaluasi lebih dulu sebelum negosiasi.'));
            }

            if ($previous->opened_at === null) {
                throw new BusinessRuleException(__('Putaran negosiasi sebelumnya belum dibuka.'));
            }

            $qualified = $package->results()->whereNotNull('rank')->distinct()->pluck('participant_id')->map(intval(...))->all();
            $invited = array_values(array_map(intval(...), $validated['participant_ids']));

            if (array_diff($invited, $qualified) !== []) {
                throw new BusinessRuleException(__('Negosiasi hanya untuk peserta yang lulus evaluasi.'));
            }

            $round = $package->rounds()->make(['sequence' => $previous->sequence + 1, 'type' => RoundType::Negotiation, 'deadline' => Date::parse($validated['deadline'])->utc(), 'note' => $validated['note'] ?? null]);
            $round->forceFill(['created_by' => $actor->id])->save();
            $round->participants()->sync($invited);
            $participants = $round->participants()->with('vendor')->get();
            Audit::record('sourcing.negotiation_started', $package, properties: ['note' => $participants->map(fn ($participant): string => (string) $participant->vendor?->name)->implode(', ')]);

            foreach ($participants as $participant) {
                $this->notifier->participant($package, $participant, TemplateCode::NegotiationInvited, ['batas' => $this->notifier->time($round->deadline)]);
            }

            return $round;
        });
    }
}
