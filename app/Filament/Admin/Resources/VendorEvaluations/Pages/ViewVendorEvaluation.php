<?php

namespace App\Filament\Admin\Resources\VendorEvaluations\Pages;

use App\Domain\Approval\Enums\ApprovalStatus;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Performance\Actions\RefreshEvaluationSuggestions;
use App\Domain\Performance\Actions\SubmitVendorEvaluation;
use App\Domain\Performance\Models\VendorEvaluation;
use App\Filament\Admin\Approvals\DecidesApprovals;
use App\Filament\Admin\Resources\VendorEvaluations\VendorEvaluationResource;
use App\Filament\Admin\Resources\VendorEvaluations\Widgets\ScoreTrendChart;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;

class ViewVendorEvaluation extends ViewRecord
{
    use DecidesApprovals;

    protected static string $resource = VendorEvaluationResource::class;

    public function getTitle(): string|Htmlable
    {
        return $this->evaluation()->approvalSubject();
    }

    protected function getHeaderActions(): array
    {
        return [
            ...$this->decisionActions(),
            Action::make('submit')->label(__('Ajukan'))->authorize('update')->requiresConfirmation()
                ->modalDescription(__('Nilai tidak dapat diubah selama menunggu persetujuan.'))
                ->action(fn (VendorEvaluation $record) => $this->perform(fn () => app(SubmitVendorEvaluation::class)->execute(auth()->user(), $record), __('Penilaian diajukan'))),
            EditAction::make()->label(__('Nilai')),
            Action::make('refresh')->label(__('Hitung ulang usulan'))->color('gray')->authorize('update')->requiresConfirmation()
                ->modalDescription(__('Usulan kualitas dan ketepatan waktu dihitung lagi dari penerimaan terbaru. Nilai yang sudah Anda ubah tidak ditimpa.'))
                ->action(fn (VendorEvaluation $record) => $this->perform(fn () => app(RefreshEvaluationSuggestions::class)->execute(auth()->user(), $record), __('Usulan diperbarui'))),
        ];
    }

    protected function getFooterWidgets(): array
    {
        return [ScoreTrendChart::make(['vendorId' => $this->evaluation()->vendor_id])];
    }

    public function getFooterWidgetsColumns(): int
    {
        return 1;
    }

    protected function decidableRequest(): ?ApprovalRequest
    {
        return $this->evaluation()->approvalRequests()->where('status', ApprovalStatus::Pending)->first();
    }

    private function evaluation(): VendorEvaluation
    {
        /** @var VendorEvaluation */
        return $this->getRecord();
    }

    /** @param Closure(): mixed $callback */
    private function perform(Closure $callback, string $message): void
    {
        self::runInModal($callback);
        Notification::make()->success()->title($message)->send();
        $this->redirect(VendorEvaluationResource::getUrl('view', ['record' => $this->getRecord()]));
    }
}
