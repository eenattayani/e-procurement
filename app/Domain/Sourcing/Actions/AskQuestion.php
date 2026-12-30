<?php

namespace App\Domain\Sourcing\Actions;

use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\Models\SourcingQuestion;
use App\Domain\Sourcing\SourcingNotifier;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Templates\TemplateCode;
use Illuminate\Support\Facades\Validator;

class AskQuestion extends SourcingAction
{
    public function __construct(private readonly SourcingNotifier $notifier) {}

    public function execute(VendorUser $actor, SourcingPackage $package, ?string $question): SourcingQuestion
    {
        $this->authorize($actor, 'bid', $package);
        $validated = Validator::make(['question' => $question], ['question' => ['required', 'string', 'max:5000']], attributes: ['question' => __('Pertanyaan')])->validate();

        return $this->transact($actor, function () use ($actor, $package, $validated): SourcingQuestion {
            $package = $this->lock($package, SourcingStatus::Published);

            if (! $package->acceptsBids()) {
                throw new BusinessRuleException(__('Masa tanya jawab sudah berakhir.'));
            }

            $record = $package->questions()->make($validated);
            $record->forceFill(['participant_id' => $package->participants()->where('vendor_id', $actor->vendor_id)->firstOrFail()->id, 'asked_by' => $actor->id])->save();
            Audit::record('sourcing.question_asked', $package);
            $this->notifier->owner($package, TemplateCode::RfqQuestionAsked);

            return $record;
        });
    }
}
