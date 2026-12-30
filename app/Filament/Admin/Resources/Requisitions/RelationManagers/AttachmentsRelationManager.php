<?php

namespace App\Filament\Admin\Resources\Requisitions\RelationManagers;

use App\Domain\Requisition\Actions\AttachRequisitionFile;
use App\Domain\Requisition\Actions\RemoveRequisitionFile;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Filament\Concerns\RunsActions;
use App\Filament\Shared\Vendors\VendorForm;
use App\Support\Files\PrivateFile;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Number;

class AttachmentsRelationManager extends RelationManager
{
    use RunsActions;

    protected static string $relationship = 'attachments';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Lampiran');
    }

    /** Hak lihat lampiran mengikuti hak lihat PR. */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return Gate::allows('view', $ownerRecord);
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel(__('lampiran'))
            ->modifyQueryUsing(fn (Builder $query) => $query->with('uploader'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('original_name')->label(__('Berkas'))->wrap(),
                TextColumn::make('size')->label(__('Ukuran'))->formatStateUsing(fn (int $state): string => Number::fileSize($state)),
                TextColumn::make('uploader.name')->label(__('Diunggah oleh')),
                TextColumn::make('created_at')->label(__('Waktu'))->dateTime('d/m/Y H:i'),
            ])
            ->headerActions([
                Action::make('upload')->label(__('Tambah lampiran'))->icon(Heroicon::OutlinedArrowUpTray)->visible(fn (): bool => $this->canChange())
                    ->schema([VendorForm::upload(__('Berkas'))])
                    ->action(function (array $data): void {
                        self::runInModal(fn () => app(AttachRequisitionFile::class)->execute(auth()->user(), $this->requisition(), $data['file']));
                        Notification::make()->success()->title(__('Lampiran ditambahkan'))->send();
                    }),
            ])
            ->recordActions([
                Action::make('download')->label(__('Unduh'))->icon(Heroicon::OutlinedArrowDownTray)->color('gray')->url(fn (PrivateFile $record): string => $record->url())->openUrlInNewTab(),
                Action::make('remove')->label(__('Hapus'))->icon(Heroicon::OutlinedTrash)->color('danger')->requiresConfirmation()->visible(fn (): bool => $this->canChange())
                    ->action(function (PrivateFile $record): void {
                        self::runInModal(fn () => app(RemoveRequisitionFile::class)->execute(auth()->user(), $this->requisition(), $record));
                        Notification::make()->success()->title(__('Lampiran dihapus'))->send();
                    }),
            ])
            ->emptyStateHeading(__('Belum ada lampiran'));
    }

    private function requisition(): PurchaseRequisition
    {
        /** @var PurchaseRequisition */
        return $this->getOwnerRecord();
    }

    private function canChange(): bool
    {
        return Gate::allows('update', $this->requisition());
    }
}
