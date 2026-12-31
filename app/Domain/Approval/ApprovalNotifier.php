<?php

namespace App\Domain\Approval;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\Models\Approvable;
use App\Domain\Approval\Models\ApprovalDelegation;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Approval\Models\ApprovalStep;
use App\Support\Money\Money;
use App\Support\Settings\Settings;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/** Pesan dikirim lewat antrean setelah transaksi selesai. */
class ApprovalNotifier
{
    public function __construct(private readonly ApproverDirectory $directory, private readonly Settings $settings) {}

    public function requested(ApprovalStep $step): void
    {
        $this->send($this->recipients($step), $step->request, TemplateCode::ApprovalRequested, $this->stepData($step));
    }

    public function overdue(ApprovalStep $step): int
    {
        $recipients = $this->recipients($step);
        $this->send($recipients, $step->request, TemplateCode::ApprovalOverdue, $this->stepData($step));

        return $recipients->count();
    }

    public function decided(ApprovalRequest $request, ?string $note): void
    {
        $document = $request->approvable;
        $creators = $document instanceof Approvable ? $document->approvalCreatorIds() : [];
        $this->send(
            User::query()->whereKey([...$creators, $request->submitted_by])->where('is_active', true)->get(),
            $request, TemplateCode::ApprovalDecided, ['hasil' => $request->status->label(), 'catatan' => $note ?: '-'],
        );
    }

    /**
     * Pemegang jabatan dan penerima delegasinya yang benar-benar dapat memutuskan.
     *
     * @return Collection<int, User>
     */
    public function recipients(ApprovalStep $step): Collection
    {
        $eligible = $this->directory->eligible($step);
        $delegates = User::query()->where('is_active', true)
            ->whereNotIn('id', $this->directory->barred($step->request))
            ->whereIn('id', ApprovalDelegation::query()->inEffect()->whereIn('delegator_id', $eligible->pluck('id'))
                ->where(fn (Builder $query) => $query->whereNull('document_type')->orWhere('document_type', $step->request->document_type))
                ->select('delegate_id'))
            ->get();

        return $eligible->merge($delegates)->unique('id')->values();
    }

    /** @return array<string, string> */
    private function stepData(ApprovalStep $step): array
    {
        return ['batas' => (string) $step->due_at?->timezone($this->settings->timezone())->format('d/m/Y H:i')];
    }

    /**
     * @param  Collection<int, User>  $recipients
     * @param  array<string, string>  $data
     */
    private function send(Collection $recipients, ApprovalRequest $request, TemplateCode $code, array $data): void
    {
        Notification::send($recipients, new TemplatedNotification($code, [
            'jenis' => $request->document_type->label(),
            'dokumen' => $request->subject,
            'nominal' => $request->document_type->hasAmount() ? Money::of($request->amount)->format() : '-',
            ...$data,
        ], route('filament.admin.resources.approvals.view', $request), __('Buka persetujuan')));
    }
}
