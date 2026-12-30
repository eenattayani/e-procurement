<?php

namespace App\Domain\Approval\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\ApprovalInbox;
use App\Domain\Approval\ApprovalNotifier;
use App\Domain\Approval\ApproverDirectory;
use App\Domain\Approval\Enums\ApprovalDecision;
use App\Domain\Approval\Enums\ApprovalStatus;
use App\Domain\Approval\Enums\ApprovalStepStatus;
use App\Domain\Approval\Models\Approvable;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Approval\Models\ApprovalStep;
use App\Support\Actions\Action;
use App\Support\Audit\Audit;
use App\Support\Audit\AuditContext;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Modules\Modules;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;

/**
 * Pintu tunggal keputusan untuk semua dokumen. Tingkat yang dituju disebut jelas, sehingga klik ganda
 * tidak pernah memutuskan tingkat berikutnya.
 */
class DecideApproval extends Action
{
    public function __construct(
        private readonly ApprovalInbox $inbox,
        private readonly ApproverDirectory $directory,
        private readonly ApprovalNotifier $notifier,
        private readonly SubmitForApproval $submission,
        private readonly Modules $modules,
        private readonly AuditContext $context,
    ) {}

    public function execute(User $actor, ApprovalStep $step, ApprovalDecision $decision, ?string $note = null): ApprovalRequest
    {
        $this->authorize($actor, 'view', $step->request);

        if ($module = $step->request->document_type->module()) {
            $this->modules->ensureEnabled($module);
        }

        $note = Validator::make(['note' => $note], [
            'note' => [$decision === ApprovalDecision::Approve ? 'nullable' : 'required', 'string', 'max:2000'],
        ], attributes: ['note' => $decision === ApprovalDecision::Reject ? __('Alasan') : __('Catatan')])->validate()['note'] ?? null;

        return $this->transact($actor, function () use ($actor, $step, $decision, $note): ApprovalRequest {
            $document = $step->request->approvable;

            if (! $document instanceof Model || ! $document instanceof Approvable) {
                throw new BusinessRuleException(__('Dokumen tidak ditemukan.'));
            }

            // Urutan kunci: dokumen, permintaan, lalu tingkat.
            $document = $document->lockForApproval();
            $request = ApprovalRequest::query()->lockForUpdate()->findOrFail($step->request_id);
            $step = $request->steps()->lockForUpdate()->findOrFail($step->id);
            $step->setRelation('request', $request);

            if ($request->status !== ApprovalStatus::Pending || $step->status !== ApprovalStepStatus::Pending) {
                throw new BusinessRuleException(__('Tingkat ini sudah diputuskan atau belum mendapat giliran. Muat ulang halaman.'));
            }

            $principal = $this->inbox->capacity($actor, $step)
                ?? throw new AuthorizationException(__('Anda tidak berwenang memutuskan tingkat ini.'));

            if ($decision === ApprovalDecision::Revise && ! $request->document_type->allowsRevision()) {
                throw new BusinessRuleException(__('Dokumen ini hanya dapat disetujui atau ditolak.'));
            }

            $onBehalfOf = $principal === $actor->id ? null : $principal;

            return $this->context->actingAs(
                $actor,
                fn (): ApprovalRequest => $this->decide($actor, $document, $request, $step, $decision, $note, $onBehalfOf),
                $onBehalfOf,
            );
        });
    }

    private function decide(User $actor, Model&Approvable $document, ApprovalRequest $request, ApprovalStep $step, ApprovalDecision $decision, ?string $note, ?int $onBehalfOf): ApprovalRequest
    {
        $step->forceFill([
            'status' => $decision->stepStatus(), 'acted_by' => $actor->id, 'on_behalf_of_id' => $onBehalfOf, 'acted_at' => now(), 'note' => $note,
        ])->save();

        Audit::record($decision->event(), $document, properties: ['step' => $step->sequence, 'approver' => $step->approverLabel(), 'note' => $note]);

        $remaining = $request->steps()->where('status', ApprovalStepStatus::Waiting)->get();

        if ($decision === ApprovalDecision::Approve && $remaining->isNotEmpty()) {
            $this->directory->ensureAssignable($remaining, $request->division_id, $this->directory->barred($request));
            $this->submission->activate($remaining->firstOrFail()->setRelation('request', $request));

            return $request;
        }

        $request->steps()->where('status', ApprovalStepStatus::Waiting)->update(['status' => ApprovalStepStatus::Skipped]);
        $request->forceFill(['status' => match ($decision) {
            ApprovalDecision::Approve => ApprovalStatus::Approved,
            ApprovalDecision::Reject => ApprovalStatus::Rejected,
            ApprovalDecision::Revise => ApprovalStatus::Revision,
        }, 'decided_at' => now()])->save();

        match ($decision) {
            ApprovalDecision::Approve => $document->onApproved($request),
            ApprovalDecision::Reject => $document->onRejected($request),
            ApprovalDecision::Revise => $document->onRevisionRequested($request),
        };

        $this->notifier->decided($request, $note);

        return $request;
    }
}
