<?php

namespace App\Domain\Sourcing\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingQuestion;
use App\Domain\Sourcing\SourcingNotifier;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Templates\TemplateCode;
use Illuminate\Support\Facades\Validator;

/** Jawaban dibagikan ke semua peserta. Kalimat pertanyaannya dapat disunting agar tidak menunjukkan penanyanya. */
class AnswerQuestion extends SourcingAction
{
    public function __construct(private readonly SourcingNotifier $notifier) {}

    /** @param array<string, mixed> $data */
    public function execute(User $actor, SourcingQuestion $question, array $data): SourcingQuestion
    {
        $package = $question->package()->firstOrFail();
        $this->authorize($actor, 'conduct', $package);
        $validated = Validator::make($data, ['published_question' => ['required', 'string', 'max:5000'], 'answer' => ['required', 'string', 'max:5000']],
            attributes: ['published_question' => __('Pertanyaan yang ditampilkan'), 'answer' => __('Jawaban')])->validate();

        return $this->transact($actor, function () use ($actor, $package, $question, $validated): SourcingQuestion {
            $package = $this->lock($package, SourcingStatus::Published);
            $question = $package->questions()->lockForUpdate()->findOrFail($question->id);

            if ($question->published_at !== null) {
                throw new BusinessRuleException(__('Pertanyaan ini sudah dijawab.'));
            }

            if (! $package->acceptsBids()) {
                throw new BusinessRuleException(__('Batas waktu sudah lewat. Jawaban tidak lagi berguna bagi peserta.'));
            }

            $question->forceFill([...$validated, 'answered_by' => $actor->id, 'published_at' => now()])->save();
            Audit::record('sourcing.question_answered', $package);
            $this->notifier->participants($package, TemplateCode::RfqQuestionAnswered);

            return $question;
        });
    }
}
