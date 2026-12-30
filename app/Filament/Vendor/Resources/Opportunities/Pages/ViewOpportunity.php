<?php

namespace App\Filament\Vendor\Resources\Opportunities\Pages;

use App\Domain\Evaluation\Enums\AwardStatus;
use App\Domain\Sourcing\Actions\AskQuestion;
use App\Domain\Sourcing\Actions\WithdrawBid;
use App\Domain\Sourcing\Enums\BidStatus;
use App\Domain\Sourcing\Enums\ParticipantStatus;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\Bid;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Tendering\Actions\RegisterParticipant;
use App\Domain\Tendering\Actions\SubmitObjection;
use App\Domain\Tendering\Enums\ScheduleStage;
use App\Filament\Concerns\RunsActions;
use App\Filament\Shared\Vendors\VendorForm;
use App\Filament\Vendor\Resources\Opportunities\OpportunityResource;
use App\Filament\Vendor\VendorAccount;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

class ViewOpportunity extends ViewRecord
{
    use RunsActions;

    protected static string $resource = OpportunityResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('register')->label(__('Daftar tender'))->authorize('register')->requiresConfirmation()->visible(fn (SourcingPackage $record): bool => self::isRegistrable($record))
                ->modalDescription(__('Perusahaan Anda terdaftar sebagai peserta dan dapat bertanya serta mengirim penawaran.'))
                ->action(fn (SourcingPackage $record) => $this->perform($record, fn () => app(RegisterParticipant::class)->execute(VendorAccount::current(), $record), __('Pendaftaran diterima'))),
            Action::make('object')->label(__('Ajukan sanggahan'))->color('gray')->authorize('bid')->visible(fn (SourcingPackage $record): bool => $this->canObject($record))
                ->modalDescription(__('Sanggahan hanya dapat diajukan satu kali untuk pengumuman ini. Jawabannya tampil di halaman ini.'))
                ->schema([
                    Textarea::make('content')->label(__('Isi sanggahan'))->rows(6)->required()->maxLength(10000),
                    VendorForm::upload(__('Berkas pendukung'))->required(false),
                ])
                ->action(fn (SourcingPackage $record, array $data) => $this->perform($record, fn () => app(SubmitObjection::class)->execute(VendorAccount::current(), $record, $data), __('Sanggahan dikirim'))),
            Action::make('bid')->label(fn (SourcingPackage $record): string => $this->hasBid($record) ? __('Ganti penawaran') : __('Isi penawaran'))->authorize('bid')
                ->visible(fn (SourcingPackage $record): bool => self::isBiddable($record))->url(fn (SourcingPackage $record): string => OpportunityResource::getUrl('bid', ['record' => $record])),
            Action::make('ask')->label(__('Ajukan pertanyaan'))->color('gray')->authorize('bid')->visible(fn (SourcingPackage $record): bool => $record->acceptsBids())
                ->modalDescription(__('Jawaban dibagikan ke semua peserta tanpa nama perusahaan Anda. Jangan menulis identitas atau harga.'))
                ->schema([Textarea::make('question')->label(__('Pertanyaan'))->required()->maxLength(5000)])
                ->action(fn (SourcingPackage $record, array $data) => $this->perform($record, fn () => app(AskQuestion::class)->execute(VendorAccount::current(), $record, $data['question']), __('Pertanyaan dikirim'))),
            Action::make('withdraw')->label(__('Tarik penawaran'))->color('danger')->authorize('bid')->requiresConfirmation()
                ->visible(fn (SourcingPackage $record): bool => self::isBiddable($record) && $this->hasBid($record))
                ->modalDescription(__('Penawaran Anda tidak akan dibuka. Penawaran baru masih dapat dikirim sebelum batas waktu.'))
                ->action(fn (SourcingPackage $record) => $this->perform($record, fn () => app(WithdrawBid::class)->execute(VendorAccount::current(), $record), __('Penawaran ditarik'))),
        ];
    }

    /** Pendaftaran masih dibuka dan perusahaan ini belum terdaftar. Kelayakannya diperiksa RegisterParticipant. */
    public static function isRegistrable(SourcingPackage $package): bool
    {
        return $package->isTender() && $package->status === SourcingStatus::Published && $package->scheduledAt(ScheduleStage::Registration)?->isFuture() === true
            && ! $package->participants()->where(['vendor_id' => VendorAccount::current()->vendor_id, 'status' => ParticipantStatus::Registered])->exists();
    }

    private function canObject(SourcingPackage $package): bool
    {
        $detail = $package->tender()->first();
        $vendorId = VendorAccount::current()->vendor_id;

        return $package->status === SourcingStatus::Objection && $detail !== null && $detail->acceptsObjections()
            && ! $package->awards()->where(['vendor_id' => $vendorId, 'status' => AwardStatus::Approved])->exists()
            && Bid::query()->where('status', BidStatus::Submitted)->whereIn('round_id', $package->rounds()->select('id'))->whereRelation('participant', 'vendor_id', $vendorId)->exists()
            && ! $package->objections()->where('submitted_at', '>=', $detail->announced_at)->whereRelation('participant', 'vendor_id', $vendorId)->exists();
    }

    /** Putaran berjalan yang mengundang vendor ini. Aturan yang sama diperiksa ulang oleh SubmitBid. */
    public static function isBiddable(SourcingPackage $package): bool
    {
        $round = $package->currentRound()->first();

        return in_array($package->status, [SourcingStatus::Published, SourcingStatus::Evaluation], true) && $round !== null && $round->isOpenForBids()
            && $round->participants()->where('vendor_id', VendorAccount::current()->vendor_id)->exists();
    }

    private function hasBid(SourcingPackage $package): bool
    {
        return $package->currentRound()->first()?->bids()->where('status', BidStatus::Submitted)->whereRelation('participant', 'vendor_id', VendorAccount::current()->vendor_id)->exists() === true;
    }

    /** @param Closure(): mixed $callback */
    private function perform(SourcingPackage $package, Closure $callback, string $message): void
    {
        self::runInModal($callback);
        Notification::make()->success()->title($message)->send();
        $this->redirect(OpportunityResource::getUrl('view', ['record' => $package]));
    }
}
