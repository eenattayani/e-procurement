<?php

namespace App\Filament\Vendor\Resources\Opportunities\Pages;

use App\Domain\Sourcing\Actions\AskQuestion;
use App\Domain\Sourcing\Actions\WithdrawBid;
use App\Domain\Sourcing\Enums\BidStatus;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Filament\Concerns\RunsActions;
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
