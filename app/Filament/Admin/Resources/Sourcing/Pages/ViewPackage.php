<?php

namespace App\Filament\Admin\Resources\Sourcing\Pages;

use App\Domain\Approval\Enums\ApprovalStatus;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Evaluation\Actions\AssignEvaluators;
use App\Domain\Evaluation\Actions\LockEvaluation;
use App\Domain\Evaluation\Actions\ProposeAward;
use App\Domain\Evaluation\Enums\AwardStatus;
use App\Domain\Evaluation\Enums\CommitteeRole;
use App\Domain\Evaluation\EvaluationProgress;
use App\Domain\Evaluation\Models\Award;
use App\Domain\Evaluation\Models\AwardItem;
use App\Domain\Evaluation\Models\EvaluationResult;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Ordering\OrderQuantities;
use App\Domain\Sourcing\Actions\ExtendDeadline;
use App\Domain\Sourcing\Actions\FailPackage;
use App\Domain\Sourcing\Actions\OpenBids;
use App\Domain\Sourcing\Actions\PublishPackage;
use App\Domain\Sourcing\Actions\ReissuePackage;
use App\Domain\Sourcing\Actions\RequestClarification;
use App\Domain\Sourcing\Actions\StartNegotiation;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\Models\SourcingParticipant;
use App\Domain\Sourcing\Models\SourcingRound;
use App\Filament\Admin\Approvals\DecidesApprovals;
use App\Filament\Admin\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Filament\Admin\Resources\Sourcing\PackageForm;
use App\Filament\Admin\Resources\Sourcing\SourcingResource;
use App\Support\Money\Quantity;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

class ViewPackage extends ViewRecord
{
    use DecidesApprovals;

    protected static string $resource = SourcingResource::class;

    private ?SourcingRound $round = null;

    protected function getHeaderActions(): array
    {
        return [
            ...$this->decisionActions(),
            Action::make('publish')->label(__('Publikasikan'))->authorize('manage')->visible(fn (SourcingPackage $record): bool => $record->status === SourcingStatus::Draft)->requiresConfirmation()
                ->modalDescription(__('Undangan dikirim ke semua vendor. Item, bobot, kriteria, dan dokumen tidak dapat diubah lagi.'))
                ->action(fn (SourcingPackage $record) => $this->perform($record, fn () => app(PublishPackage::class)->execute(auth()->user(), $record), __(':type dipublikasikan', ['type' => $record->type->label()]))),
            EditAction::make(),
            Action::make('evaluate')->label(__('Isi penilaian'))->authorize('evaluate')
                ->visible(fn (SourcingPackage $record): bool => $record->status->isCommitteePhase() && ! $record->isScoringLocked())
                ->url(fn (SourcingPackage $record): string => static::getResource()::getUrl('evaluate', ['record' => $record])),
            ...$this->phaseActions(),
            Action::make('propose')->label(__('Usulkan pemenang'))->authorize('manage')->visible(fn (SourcingPackage $record): bool => $this->isRanked($record))
                ->modalDescription(__('Usulan dikirim ke penyetuju. PO baru dapat dibuat setelah disetujui.'))
                ->schema(fn (SourcingPackage $record): array => [
                    ...$this->winnerFields($record),
                    Textarea::make('reason')->label(__('Alasan'))->helperText(__('Wajib bila memilih selain peringkat 1.'))->maxLength(1000),
                ])
                ->action(fn (SourcingPackage $record, array $data) => $this->perform($record, fn () => app(ProposeAward::class)->execute(auth()->user(), $record, $data), __('Usulan pemenang dikirim'))),
            ...$this->orderActions(),
            ActionGroup::make([
                ...$this->documentActions(),
                Action::make('extend')->label(__('Perpanjang batas waktu'))->authorize('manage')->visible(fn (SourcingPackage $record): bool => $record->acceptsBids())
                    ->modalDescription(__('Semua peserta diberi tahu beserta alasannya.'))
                    ->schema(fn (SourcingPackage $record): array => $this->extensionFields($record))
                    ->action(fn (SourcingPackage $record, array $data) => $this->perform($record, fn () => app(ExtendDeadline::class)->execute(auth()->user(), $record, $data), __('Batas waktu diperpanjang'))),
                Action::make('assign')->label(fn (SourcingPackage $record): string => $record->isTender() ? __('Ganti panitia') : __('Ganti evaluator'))->authorize('manage')
                    ->visible(fn (SourcingPackage $record): bool => $record->status->isCommitteePhase() && ! $record->isScoringLocked())
                    ->fillForm(fn (SourcingPackage $record): array => ['evaluator_ids' => $record->members()->pluck('user_id')->all(), 'chair_id' => $record->members()->where('role', CommitteeRole::Chair)->value('user_id')])
                    ->schema(fn (SourcingPackage $record): array => PackageForm::committeeFields($record->type, isRequired: true))
                    ->action(fn (SourcingPackage $record, array $data) => $this->perform($record, fn () => app(AssignEvaluators::class)->execute(auth()->user(), $record, array_values(array_map(intval(...), $data['evaluator_ids'])), isset($data['chair_id']) ? (int) $data['chair_id'] : null), __('Evaluator diperbarui'))),
                Action::make('clarify')->label(__('Minta klarifikasi'))->authorize('manage')->visible(fn (SourcingPackage $record): bool => $record->status === SourcingStatus::Evaluation)
                    ->modalDescription(__('Klarifikasi tidak dapat mengubah harga.'))
                    ->schema(fn (SourcingPackage $record): array => [
                        Select::make('participant_id')->label(__('Peserta'))->required()->options(fn (): array => $this->participants($record, app(EvaluationProgress::class)->participantIds($record))),
                        Textarea::make('question')->label(__('Pertanyaan'))->required()->maxLength(5000),
                    ])
                    ->action(fn (SourcingPackage $record, array $data) => $this->perform($record, fn () => app(RequestClarification::class)->execute(auth()->user(), $record, $data), __('Klarifikasi dikirim'))),
                Action::make('negotiate')->label(__('Mulai negosiasi harga'))->authorize('manage')->visible(fn (SourcingPackage $record): bool => $this->isRanked($record))
                    ->modalDescription(__('Peserta terpilih mengirim harga baru yang tersegel sampai batas waktu. Harga tidak boleh lebih tinggi dari sebelumnya.'))
                    ->schema(fn (SourcingPackage $record): array => [
                        CheckboxList::make('participant_ids')->label(__('Peserta'))->required()
                            ->options(fn (): array => $this->participants($record, array_values(array_map(intval(...), $record->results()->whereNotNull('rank')->distinct()->pluck('participant_id')->all())))),
                        DateTimePicker::make('deadline')->label(__('Batas waktu'))->seconds(false)->required(),
                        Textarea::make('note')->label(__('Pesan untuk peserta'))->maxLength(2000),
                    ])
                    ->action(fn (SourcingPackage $record, array $data) => $this->perform($record, fn () => app(StartNegotiation::class)->execute(auth()->user(), $record, $data), __('Negosiasi dimulai'))),
                Action::make('reissue')->label(fn (SourcingPackage $record): string => __('Buat :type ulang', ['type' => $record->type->label()]))->authorize('manage')->requiresConfirmation()
                    ->visible(fn (SourcingPackage $record): bool => in_array($record->status, [SourcingStatus::Failed, SourcingStatus::Cancelled, $record->type->orderableStatus()], true))
                    ->modalDescription(__('Draft baru dibuat dari sisa item PR yang belum dipesan, dengan vendor dan kriteria yang sama.'))
                    ->action(function (SourcingPackage $record): void {
                        $copy = self::runInModal(fn () => app(ReissuePackage::class)->execute(auth()->user(), $record));
                        Notification::make()->success()->title(__('Draft ulang dibuat'))->send();
                        $this->redirect(static::getResource()::getUrl('edit', ['record' => $copy]));
                    }),
                $this->stop('fail', __('Nyatakan gagal'), SourcingStatus::Failed, __('Paket dinyatakan gagal'))
                    ->visible(fn (SourcingPackage $record): bool => in_array(SourcingStatus::Failed, $record->status->allowedTransitions($record->type), true) || ($record->status === SourcingStatus::Published && ! $record->acceptsBids())),
                $this->stop('cancel', __('Batalkan paket'), SourcingStatus::Cancelled, __('Paket dibatalkan'))
                    ->visible(fn (SourcingPackage $record): bool => in_array(SourcingStatus::Cancelled, $record->status->allowedTransitions($record->type), true)),
            ])->label(__('Lainnya'))->button()->color('gray'),
        ];
    }

    /** @return list<Action> Langkah pembukaan dan penguncian, yang berbeda antara RFQ dan tender */
    protected function phaseActions(): array
    {
        return [
            Action::make('open')->label(__('Buka penawaran'))->authorize('manage')->visible(fn (SourcingPackage $record): bool => $this->canOpen($record))->requiresConfirmation()
                ->modalDescription(__('Semua penawaran dibuka sekaligus dan pembukaannya dicatat atas nama Anda.'))
                ->action(fn (SourcingPackage $record) => $this->perform($record, fn () => app(OpenBids::class)->execute(auth()->user(), $record), __('Penawaran dibuka'))),
            Action::make('lock')->label(__('Kunci hasil evaluasi'))->authorize('manage')->requiresConfirmation()
                ->visible(fn (SourcingPackage $record): bool => $record->status === SourcingStatus::Evaluation && $record->evaluation_locked_at === null)
                ->modalDescription(__('Peringkat dihitung dan nilai tidak dapat diubah lagi.'))
                ->action(fn (SourcingPackage $record) => $this->perform($record, fn () => app(LockEvaluation::class)->execute(auth()->user(), $record), __('Hasil evaluasi dikunci'))),
        ];
    }

    /** @return list<Action> */
    protected function documentActions(): array
    {
        return [];
    }

    /** @return list<Field> */
    protected function extensionFields(SourcingPackage $package): array
    {
        return [
            DateTimePicker::make('deadline')->label(__('Batas waktu baru'))->seconds(false)->required(),
            Textarea::make('reason')->label(__('Alasan'))->required()->maxLength(1000),
        ];
    }

    protected function decidableRequest(): ?ApprovalRequest
    {
        /** @var SourcingPackage $package */
        $package = $this->getRecord();

        return $package->approvalRequests()->where('status', ApprovalStatus::Pending)->first();
    }

    private function stop(string $name, string $label, SourcingStatus $outcome, string $message): Action
    {
        return Action::make($name)->label($label)->color('danger')->authorize('manage')
            ->modalDescription(__('Item PR kembali tersedia untuk pengadaan lain. Penawaran yang belum dibuka tetap tersegel.'))
            ->schema([Textarea::make('reason')->label(__('Alasan'))->required()->maxLength(1000)])
            ->action(fn (SourcingPackage $record, array $data) => $this->perform($record, fn () => app(FailPackage::class)->execute(auth()->user(), $record, $outcome, $data['reason']), $message));
    }

    /** @return list<Action> Satu tombol per pemenang yang jumlahnya belum habis dipesan */
    private function orderActions(): array
    {
        /** @var SourcingPackage $package */
        $package = $this->getRecord();

        if ($package->status !== $package->type->orderableStatus() || ! Gate::allows('create', PurchaseOrder::class)) {
            return [];
        }

        return array_values($package->awards()->where('status', AwardStatus::Approved)->with(['vendor', 'items'])->get()->toBase()
            ->filter(fn (Award $award): bool => $award->items->contains(fn (AwardItem $item): bool => Quantity::compare(app(OrderQuantities::class)->awardedTotal($item), '0') > 0))
            ->map(fn (Award $award): Action => Action::make("order{$award->id}")
                ->label(__('Buat PO :vendor', ['vendor' => $award->vendor?->name]))->url(PurchaseOrderResource::getUrl('create', ['award' => $award->id])))->all());
    }

    private function canOpen(SourcingPackage $package): bool
    {
        $round = $this->round ??= $package->currentRound()->first();

        return $round !== null && $round->opened_at === null && ! $round->isOpenForBids() && in_array($package->status, [SourcingStatus::Published, SourcingStatus::Closed, SourcingStatus::Evaluation], true);
    }

    protected function isRanked(SourcingPackage $package): bool
    {
        $this->round ??= $package->currentRound()->first();

        return $package->status === SourcingStatus::Evaluation && $package->evaluation_locked_at !== null && $this->round?->opened_at !== null;
    }

    /** @return list<Select> */
    private function winnerFields(SourcingPackage $package): array
    {
        $results = $package->results()->with(['item', 'participant.vendor'])->whereNotNull('rank')->orderBy('rank')->orderBy('id')->get()->toBase();

        return array_values($results->groupBy(fn (EvaluationResult $result): int => $result->sourcing_item_id ?? 0)->map(fn (Collection $candidates, int $scope): Select => Select::make("winners.{$scope}")
            ->label($scope === 0 ? __('Pemenang') : __('Pemenang :item', ['item' => $candidates->first()?->item?->description]))->required()
            ->options($candidates->mapWithKeys(fn (EvaluationResult $result): array => [$result->participant_id => __('Peringkat :rank: :vendor (nilai :score)', [
                'rank' => $result->rank, 'vendor' => $result->participant?->vendor?->name, 'score' => Quantity::score((string) $result->final_score),
            ])])->all())
            ->default($candidates->where('rank', 1)->count() === 1 ? $candidates->first()?->participant_id : null))->all());
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    protected function participants(SourcingPackage $package, array $ids): array
    {
        return $package->participants()->with('vendor')->whereKey($ids)->get()->toBase()->mapWithKeys(fn (SourcingParticipant $participant): array => [$participant->id => (string) $participant->vendor?->name])->all();
    }

    /** @param Closure(): mixed $callback */
    protected function perform(SourcingPackage $package, Closure $callback, string $message): void
    {
        self::runInModal($callback);
        Notification::make()->success()->title($message)->send();
        $this->redirect(static::getResource()::getUrl('view', ['record' => $package]));
    }
}
