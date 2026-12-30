<?php

namespace App\Filament\Admin\Resources\Tenders\Pages;

use App\Domain\Evaluation\Actions\LockEvaluation;
use App\Domain\Sourcing\Enums\ParticipantStatus;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Tendering\Actions\AnnounceWinner;
use App\Domain\Tendering\Actions\CompleteTender;
use App\Domain\Tendering\Actions\ConfirmOpening;
use App\Domain\Tendering\Actions\LockTechnicalEvaluation;
use App\Domain\Tendering\Actions\PublishAddendum;
use App\Domain\Tendering\Actions\RecordAanwijzing;
use App\Domain\Tendering\Actions\StartEvaluation;
use App\Domain\Tendering\Enums\OpeningStatus;
use App\Domain\Tendering\Enums\ScheduleStage;
use App\Domain\Tendering\Models\BidOpening;
use App\Domain\Tendering\OpeningPlan;
use App\Filament\Admin\Resources\Sourcing\Pages\ViewPackage;
use App\Filament\Admin\Resources\Tenders\TenderResource;
use App\Filament\Shared\Vendors\VendorForm;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;

class ViewTender extends ViewPackage
{
    protected static string $resource = TenderResource::class;

    protected function phaseActions(): array
    {
        return [
            Action::make('confirmOpening')->label(__('Konfirmasi pembukaan'))->authorize('evaluate')->requiresConfirmation()
                ->visible(fn (SourcingPackage $record): bool => $this->awaitsConfirmation($record))
                ->modalDescription(__('Sampul terbuka setelah dua anggota panitia yang berbeda mengonfirmasi. Nama Anda dicatat di berita acara.'))
                ->action(function (SourcingPackage $record): void {
                    $opening = self::runInModal(fn (): BidOpening => app(ConfirmOpening::class)->execute(auth()->user(), $record));
                    $this->perform($record, fn () => null, $opening->status === OpeningStatus::Completed ? __('Penawaran dibuka dan berita acara dibuat') : __('Konfirmasi dicatat, menunggu anggota panitia lain'));
                }),
            Action::make('startEvaluation')->label(__('Mulai evaluasi'))->authorize('conduct')->requiresConfirmation()->visible(fn (SourcingPackage $record): bool => $record->status === SourcingStatus::Opened)
                ->modalDescription(__('Panitia dapat mulai memberi nilai.'))
                ->action(fn (SourcingPackage $record) => $this->perform($record, fn () => app(StartEvaluation::class)->execute(auth()->user(), $record), __('Evaluasi dimulai'))),
            Action::make('lockTechnical')->label(__('Kunci evaluasi teknis'))->authorize('manage')->requiresConfirmation()
                ->visible(fn (SourcingPackage $record): bool => $record->isTwoEnvelope() && $record->status === SourcingStatus::Evaluation && ! $record->isScoringLocked())
                ->modalDescription(__('Nilai teknis tidak dapat diubah lagi. Setelah ini sampul harga peserta yang lulus boleh dibuka.'))
                ->action(fn (SourcingPackage $record) => $this->perform($record, fn () => app(LockTechnicalEvaluation::class)->execute(auth()->user(), $record), __('Evaluasi teknis dikunci'))),
            Action::make('lock')->label(__('Kunci hasil evaluasi'))->authorize('manage')->requiresConfirmation()
                ->visible(fn (SourcingPackage $record): bool => ! $record->isTwoEnvelope() && $record->status === SourcingStatus::Evaluation && ! $record->isScoringLocked())
                ->modalDescription(__('Peringkat dihitung dan nilai tidak dapat diubah lagi.'))
                ->action(fn (SourcingPackage $record) => $this->perform($record, fn () => app(LockEvaluation::class)->execute(auth()->user(), $record), __('Hasil evaluasi dikunci'))),
            Action::make('announce')->label(__('Umumkan pemenang'))->authorize('manage')->requiresConfirmation()->visible(fn (SourcingPackage $record): bool => $record->status === SourcingStatus::Awarded)
                ->modalDescription(fn (SourcingPackage $record): string => (int) $record->tender()->value('objection_days') === 0
                    ? __('Nama pemenang dikirim ke semua peserta tanpa nilai penawaran. Tender langsung selesai karena tidak memakai masa sanggah.')
                    : __('Nama pemenang dikirim ke semua peserta tanpa nilai penawaran, lalu masa sanggah :days hari kerja dimulai.', ['days' => $record->tender()->value('objection_days')]))
                ->action(fn (SourcingPackage $record) => $this->perform($record, fn () => app(AnnounceWinner::class)->execute(auth()->user(), $record), __('Pemenang diumumkan'))),
            Action::make('complete')->label(__('Selesaikan tender'))->authorize('manage')->requiresConfirmation()
                ->visible(fn (SourcingPackage $record): bool => $record->status === SourcingStatus::Objection && $record->tender()->first()?->acceptsObjections() === false)
                ->modalDescription(__('PO dapat dibuat setelah tender selesai. Item tanpa pemenang kembali ke PR.'))
                ->action(fn (SourcingPackage $record) => $this->perform($record, fn () => app(CompleteTender::class)->execute(auth()->user(), $record), __('Tender selesai'))),
        ];
    }

    protected function documentActions(): array
    {
        return [
            Action::make('aanwijzing')->label(__('Terbitkan berita acara aanwijzing'))->authorize('conduct')
                ->visible(fn (SourcingPackage $record): bool => $record->acceptsBids() && $record->scheduledAt(ScheduleStage::Aanwijzing)?->isPast() === true && ! $record->aanwijzing()->exists())
                ->modalDescription(__('Berita acara dikirim ke semua peserta dan tidak dapat diubah. Tanya jawab yang sudah dijawab ikut dimuat. Daftar hadir hanya terlihat oleh petugas.'))
                ->fillForm(fn (SourcingPackage $record): array => [
                    'held_at' => $record->scheduledAt(ScheduleStage::Aanwijzing)?->toDateTimeString(), 'place' => $record->schedules()->where('stage', ScheduleStage::Aanwijzing)->value('place'),
                ])
                ->schema(fn (SourcingPackage $record): array => [
                    DateTimePicker::make('held_at')->label(__('Waktu pelaksanaan'))->seconds(false)->required(),
                    TextInput::make('place')->label(__('Tempat'))->required()->maxLength(255),
                    Textarea::make('summary')->label(__('Penjelasan'))->rows(6)->required()->maxLength(20000),
                    CheckboxList::make('participant_ids')->label(__('Peserta hadir'))
                        ->options(fn (): array => $this->participants($record, array_values(array_map(intval(...), $record->participants()->where('status', ParticipantStatus::Registered)->pluck('id')->all())))),
                ])
                ->action(fn (SourcingPackage $record, array $data) => $this->perform($record, fn () => app(RecordAanwijzing::class)->execute(auth()->user(), $record, $data), __('Berita acara aanwijzing diterbitkan'))),
            Action::make('addendum')->label(__('Terbitkan addendum'))->authorize('manage')->visible(fn (SourcingPackage $record): bool => $record->acceptsBids())
                ->modalDescription(__('Addendum dikirim ke semua peserta dan tidak dapat diubah.'))
                ->schema([
                    TextInput::make('title')->label(__('Judul'))->required()->maxLength(255),
                    Textarea::make('content')->label(__('Isi perubahan'))->rows(5)->required()->maxLength(20000),
                    DateTimePicker::make('deadline')->label(__('Batas penawaran baru'))->seconds(false)->helperText(__('Kosongkan bila batas penawaran tidak berubah.')),
                    VendorForm::upload(__('Berkas'))->name('files')->statePath('files')->multiple()->maxFiles(10)->required(false),
                ])
                ->action(fn (SourcingPackage $record, array $data) => $this->perform($record, fn () => app(PublishAddendum::class)->execute(auth()->user(), $record, $data), __('Addendum diterbitkan'))),
        ];
    }

    protected function extensionFields(SourcingPackage $package): array
    {
        return [
            ...parent::extensionFields($package),
            DateTimePicker::make('registration_deadline')->label(__('Batas pendaftaran baru'))->seconds(false)
                ->helperText(__('Kosongkan bila tidak berubah. Jadwal pembukaan ikut mundur bila mendahului batas penawaran baru.')),
        ];
    }

    private function awaitsConfirmation(SourcingPackage $package): bool
    {
        $round = $package->currentRound()->first();
        $plan = app(OpeningPlan::class);

        if ($round === null || ! in_array($package->status, [SourcingStatus::Published, SourcingStatus::SubmissionClosed, SourcingStatus::Evaluation], true)) {
            return false;
        }

        $kind = $plan->dueKind($package, $round);

        return $kind !== null && now()->gte($plan->opensAt($package, $round))
            && ! BidOpening::query()->where(['round_id' => $round->id, 'envelope_kind' => $kind])->whereHas('confirmations', fn ($confirmations) => $confirmations->where('user_id', auth()->id()))->exists();
    }
}
