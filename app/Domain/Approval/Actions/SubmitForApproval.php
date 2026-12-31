<?php

namespace App\Domain\Approval\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\ApprovalNotifier;
use App\Domain\Approval\ApproverDirectory;
use App\Domain\Approval\DocumentContributors;
use App\Domain\Approval\Enums\ApprovalStatus;
use App\Domain\Approval\Enums\ApprovalStepStatus;
use App\Domain\Approval\Models\Approvable;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Approval\Models\ApprovalRule;
use App\Domain\Approval\Models\ApprovalRuleStep;
use App\Domain\Approval\Models\ApprovalStep;
use App\Support\Actions\Action;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Money\Money;
use App\Support\Settings\Settings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/** Dipanggil Action pengajuan milik modul, yang sudah memeriksa izin dan mengunci dokumennya. */
class SubmitForApproval extends Action
{
    public function __construct(
        private readonly ApproverDirectory $directory,
        private readonly ApprovalNotifier $notifier,
        private readonly Settings $settings,
        private readonly DocumentContributors $contributors,
    ) {}

    /**
     * @param  list<ApprovalRuleStep>  $extraSteps  Tingkat tambahan setelah matriks, misalnya Finance saat anggaran terlampaui
     * @param  list<int>|null  $excluded  Yang tidak boleh memutuskan. Null berarti pembuat, penyunting, dan pengajunya. Invoice dibuat vendor, sehingga daftarnya ditentukan modulnya
     */
    public function execute(User $actor, Model&Approvable $document, array $extraSteps = [], ?array $excluded = null): ApprovalRequest
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Pengajuan persetujuan hanya boleh dibuat di dalam transaksi dokumennya.');
        }

        return $this->transact($actor, function () use ($actor, $document, $extraSteps, $excluded): ApprovalRequest {
            $rule = $this->rule($document);
            $steps = $this->steps($rule, $extraSteps);
            $excluded ??= array_values(array_unique([...$document->approvalCreatorIds(), ...$this->contributors->pending($document), $actor->id]));

            $this->directory->ensureAssignable($steps, $document->approvalDivisionId(), $excluded);

            $request = (new ApprovalRequest)->forceFill([
                'document_type' => $document->approvalDocumentType(),
                'approvable_type' => $document->getMorphClass(),
                'approvable_id' => $document->getKey(),
                'cycle' => (int) $document->approvalRequests()->max('cycle') + 1,
                'subject' => Str::limit($document->approvalSubject(), 250),
                'amount' => $document->approvalAmount(),
                'division_id' => $document->approvalDivisionId(),
                'status' => ApprovalStatus::Pending,
                'rule_snapshot' => $this->snapshot($rule, $steps),
                'excluded_user_ids' => $excluded,
                'submitted_by' => $actor->id,
            ]);
            $request->save();

            foreach ($steps as $index => $step) {
                $request->steps()->save((new ApprovalStep)->forceFill([
                    'sequence' => $index + 1,
                    'approver_type' => $step->approver_type,
                    'role_id' => $step->role_id,
                    'user_id' => $step->user_id,
                    'sla_days' => $step->sla_days ?? $this->settings->integer('approval.sla_days'),
                    'status' => ApprovalStepStatus::Waiting,
                ]));
            }

            $this->activate($request->steps()->firstOrFail());

            return $request;
        });
    }

    /** Membuka giliran sebuah tingkat dan memberi tahu penyetujunya. */
    public function activate(ApprovalStep $step): void
    {
        $step->forceFill(['status' => ApprovalStepStatus::Pending, 'due_at' => now()->addDays($step->sla_days)])->save();
        $this->notifier->requested($step);
    }

    private function rule(Approvable $document): ApprovalRule
    {
        $type = $document->approvalDocumentType();
        $amount = Money::of($document->approvalAmount());
        $covering = fn () => ApprovalRule::query()->with('steps')->where(['document_type' => $type, 'is_active' => true])->covering($amount);

        // Aturan khusus divisi didahulukan, lalu aturan umum.
        $rule = ($document->approvalDivisionId() === null ? null : $covering()->where('division_id', $document->approvalDivisionId())->first())
            ?? $covering()->whereNull('division_id')->first();

        if ($rule === null || $rule->steps->isEmpty()) {
            throw new BusinessRuleException($type->hasAmount()
                ? __('Belum ada aturan persetujuan :type untuk nilai :amount. Hubungi administrator.', ['type' => $type->label(), 'amount' => $amount->format()])
                : __('Belum ada aturan persetujuan :type. Hubungi administrator.', ['type' => $type->label()]));
        }

        return $rule;
    }

    /**
     * @param  list<ApprovalRuleStep>  $extraSteps
     * @return Collection<int, ApprovalRuleStep>
     */
    private function steps(ApprovalRule $rule, array $extraSteps): Collection
    {
        return $rule->steps->toBase()->concat($extraSteps)->values()
            ->map(fn (ApprovalRuleStep $step, int $index): ApprovalRuleStep => $step->replicate()->setAttribute('sequence', $index + 1));
    }

    /**
     * @param  Collection<int, ApprovalRuleStep>  $steps
     * @return array<string, mixed>
     */
    private function snapshot(ApprovalRule $rule, Collection $steps): array
    {
        return [
            'rule_id' => $rule->id,
            'name' => $rule->name,
            'division_id' => $rule->division_id,
            'min_amount' => $rule->min_amount,
            'max_amount' => $rule->max_amount,
            'steps' => $steps->map(fn (ApprovalRuleStep $step): string => $step->approverLabel())->all(),
        ];
    }
}
