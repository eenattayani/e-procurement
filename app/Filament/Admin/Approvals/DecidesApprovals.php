<?php

namespace App\Filament\Admin\Approvals;

use App\Domain\Approval\Actions\DecideApproval;
use App\Domain\Approval\Enums\ApprovalDecision;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Approval\Models\ApprovalStep;
use App\Filament\Concerns\RunsActions;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;

/** Tombol keputusan yang sama untuk kotak masuk dan halaman dokumen. */
trait DecidesApprovals
{
    use RunsActions;

    /** Tingkat yang dilihat penyetuju saat halaman dibuka. Bila sudah berubah, keputusannya ditolak. */
    #[Locked]
    public ?int $decisionStepId = null;

    private ?bool $canDecide = null;

    abstract protected function decidableRequest(): ?ApprovalRequest;

    public function mountDecidesApprovals(): void
    {
        $this->decisionStepId = $this->decidableRequest()?->currentStep?->id;
    }

    /** @return list<Action> */
    protected function decisionActions(): array
    {
        $note = fn (string $label): Textarea => Textarea::make('note')->label($label)->rows(3)->maxLength(2000);

        return [
            $this->decision(ApprovalDecision::Approve, __('Setujui'), __('Disetujui'))->color('success')->icon(Heroicon::OutlinedCheck)
                ->modalDescription(__('Keputusan tidak dapat ditarik kembali.'))
                ->schema([$note(__('Catatan (opsional)'))]),
            $this->decision(ApprovalDecision::Revise, __('Minta revisi'), __('Permintaan revisi dikirim'))->color('warning')->icon(Heroicon::OutlinedArrowUturnLeft)
                ->visible(fn (): bool => $this->canDecide() && $this->decidableRequest()?->document_type->allowsRevision() === true)
                ->modalDescription(__('Dokumen dikembalikan. Setelah diajukan lagi, persetujuan diulang dari tingkat pertama.'))
                ->schema([$note(__('Yang perlu diperbaiki'))->required()]),
            $this->decision(ApprovalDecision::Reject, __('Tolak'), __('Ditolak'))->color('danger')->icon(Heroicon::OutlinedXMark)
                ->schema([$note(__('Alasan'))->required()]),
        ];
    }

    private function decision(ApprovalDecision $decision, string $label, string $message): Action
    {
        return Action::make($decision->value)->label($label)
            ->visible(fn (): bool => $this->canDecide())
            ->modalSubmitActionLabel($label)
            ->action(function (array $data) use ($decision, $message): void {
                self::runInModal(fn () => app(DecideApproval::class)->execute(
                    auth()->user(), ApprovalStep::query()->findOrFail($this->decisionStepId), $decision, $data['note'] ?? null,
                ));

                Notification::make()->success()->title($message)->send();
                $this->redirect(static::getUrl(['record' => $this->getRecord()]));
            });
    }

    private function canDecide(): bool
    {
        $request = $this->decidableRequest();

        return $this->canDecide ??= $request !== null && Gate::allows('decide', $request);
    }
}
