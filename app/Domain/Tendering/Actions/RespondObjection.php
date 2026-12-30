<?php

namespace App\Domain\Tendering\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Evaluation\Enums\AwardStatus;
use App\Domain\Sourcing\Enums\ParticipantStatus;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\SourcingNotifier;
use App\Domain\Tendering\Enums\ObjectionStatus;
use App\Domain\Tendering\Models\TenderObjection;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Templates\TemplateCode;
use Illuminate\Support\Facades\Validator;

/**
 * Menjawab sanggahan. Sanggahan yang diterima mencabut pemenang dan mengembalikan tender ke evaluasi.
 * Nilai tetap terkunci: panitia memilih pemenang lain dengan alasan, atau menyatakan tender gagal lalu mengulangnya.
 */
class RespondObjection extends TenderAction
{
    public function __construct(private readonly SourcingNotifier $notifier) {}

    /** @param array<string, mixed> $data */
    public function execute(User $actor, TenderObjection $objection, array $data): TenderObjection
    {
        $package = $objection->package()->firstOrFail();
        $this->authorize($actor, 'manage', $package);
        $validated = Validator::make($data, ['accepted' => ['required', 'boolean'], 'response' => ['required', 'string', 'max:10000']], attributes: ['accepted' => __('Keputusan'), 'response' => __('Jawaban')])->validate();

        return $this->transact($actor, function () use ($actor, $package, $objection, $validated): TenderObjection {
            // Sanggahan lain yang masih terbuka tetap dijawab walau tender sudah kembali ke evaluasi.
            $package = $this->lock($package, SourcingStatus::Objection, SourcingStatus::Evaluation, SourcingStatus::AwardApproval, SourcingStatus::Awarded);
            $objection = $package->objections()->with('participant.vendor')->lockForUpdate()->findOrFail($objection->id);

            if ($objection->status !== ObjectionStatus::Submitted) {
                throw new BusinessRuleException(__('Sanggahan ini sudah dijawab.'));
            }

            $status = $validated['accepted'] ? ObjectionStatus::Accepted : ObjectionStatus::Rejected;
            $objection->forceFill(['status' => $status, 'response' => $validated['response'], 'responded_by' => $actor->id, 'responded_at' => now()])->save();
            $participant = $objection->participant ?? throw new BusinessRuleException(__('Peserta tidak ditemukan.'));
            $note = ['note' => "{$participant->vendor?->name}: {$objection->response}"];

            if ($status === ObjectionStatus::Accepted && $package->status === SourcingStatus::Objection) {
                $package->awards()->where('status', AwardStatus::Approved)->update(['status' => AwardStatus::Revoked]);
                $package->tender()->update(['objection_ends_at' => null, 'announced_at' => null]);
                $this->transition($package, SourcingStatus::Evaluation, 'sourcing.objection_accepted', $note);
                $package->participants()->with('vendor')->whereKeyNot($participant->id)->where('status', ParticipantStatus::Registered)->get()
                    ->each(fn ($other) => $this->notifier->participant($package, $other, TemplateCode::TenderReevaluated));
            } else {
                Audit::record("sourcing.objection_{$status->value}", $package, properties: $note);
            }

            $this->notifier->participant($package, $participant, TemplateCode::TenderObjectionAnswered, ['hasil' => $status->label()]);

            return $objection;
        });
    }
}
