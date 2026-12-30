<?php

namespace App\Filament\Vendor\Resources\Opportunities\RelationManagers;

use App\Domain\Sourcing\Actions\AnswerClarification;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\BidClarification;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Filament\Concerns\RunsActions;
use App\Filament\Vendor\VendorAccount;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

class ClarificationsRelationManager extends RelationManager
{
    use RunsActions;

    protected static string $relationship = 'clarifications';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Klarifikasi');
    }

    /** Tab hanya muncul bila vendor ini memang diminta menjelaskan sesuatu. */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof SourcingPackage && Gate::allows('view', $ownerRecord)
            && $ownerRecord->clarifications()->whereRelation('participant', 'vendor_id', VendorAccount::current()->vendor_id)->exists();
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel(__('klarifikasi'))
            ->description(__('Hanya terlihat oleh Anda dan tim pengadaan.'))
            ->modifyQueryUsing(fn (Builder $query) => $query->whereHas('participant', fn (Builder $participant) => $participant->where('vendor_id', VendorAccount::current()->vendor_id)))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label(__('Waktu'))->dateTime('d/m/Y H:i'),
                TextColumn::make('question')->label(__('Pertanyaan'))->wrap()->extraCellAttributes(['style' => 'min-width: 16rem']),
                TextColumn::make('answer')->label(__('Jawaban'))->wrap()->placeholder(__('Belum dijawab'))->extraCellAttributes(['style' => 'min-width: 16rem']),
            ])
            ->recordActions([
                Action::make('answer')->label(__('Jawab'))->authorize('answer')
                    ->visible(fn (BidClarification $record): bool => $record->answered_at === null && $this->getOwnerRecord()->getAttribute('status') === SourcingStatus::Evaluation)
                    ->modalDescription(__('Jawaban tidak dapat diubah setelah dikirim dan tidak mengubah harga.'))
                    ->schema([Textarea::make('answer')->label(__('Jawaban'))->required()->maxLength(5000)])
                    ->action(function (BidClarification $record, array $data): void {
                        self::runInModal(fn () => app(AnswerClarification::class)->execute(VendorAccount::current(), $record, $data['answer']));
                        Notification::make()->success()->title(__('Jawaban dikirim'))->send();
                    }),
            ])
            ->emptyStateHeading(__('Belum ada klarifikasi'));
    }
}
