<?php

namespace App\Domain\Sourcing\Actions;

use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\BidClarification;
use App\Domain\Sourcing\SourcingNotifier;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Templates\TemplateCode;
use Illuminate\Support\Facades\Validator;

class AnswerClarification extends SourcingAction
{
    public function __construct(private readonly SourcingNotifier $notifier) {}

    public function execute(VendorUser $actor, BidClarification $clarification, ?string $answer): BidClarification
    {
        $this->authorize($actor, 'answer', $clarification);
        $validated = Validator::make(['answer' => $answer], ['answer' => ['required', 'string', 'max:5000']], attributes: ['answer' => __('Jawaban')])->validate();

        return $this->transact($actor, function () use ($actor, $clarification, $validated): BidClarification {
            $package = $this->lock($clarification->package()->firstOrFail(), SourcingStatus::Evaluation);
            $clarification = $package->clarifications()->lockForUpdate()->findOrFail($clarification->id);

            if ($clarification->answered_at !== null) {
                throw new BusinessRuleException(__('Klarifikasi ini sudah dijawab.'));
            }

            $clarification->forceFill([...$validated, 'answered_by' => $actor->id, 'answered_at' => now()])->save();
            Audit::record('sourcing.clarification_answered', $package, properties: ['note' => "{$actor->vendor?->name}: {$clarification->answer}"]);
            $this->notifier->owner($package, TemplateCode::ClarificationAnswered, ['vendor' => (string) $actor->vendor?->name]);

            return $clarification;
        });
    }
}
