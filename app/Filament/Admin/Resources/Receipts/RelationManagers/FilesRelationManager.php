<?php

namespace App\Filament\Admin\Resources\Receipts\RelationManagers;

use App\Domain\Receiving\Actions\AttachReceiptFile;
use App\Domain\Receiving\Actions\RemoveReceiptFile;
use App\Domain\Receiving\Enums\ReceiptFileKind;
use App\Domain\Receiving\Enums\ReceiptStatus;
use App\Domain\Receiving\Models\Receipt;
use App\Filament\Concerns\RunsActions;
use App\Filament\Shared\Vendors\VendorForm;
use App\Support\Files\PrivateFile;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

class FilesRelationManager extends RelationManager
{
    use RunsActions;

    protected static string $relationship = 'files';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Surat jalan, foto, dan BAST');
    }

    /** Hak lihat berkas mengikuti hak lihat penerimaan. */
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
            ->modelLabel(__('berkas'))
            ->modifyQueryUsing(fn (Builder $query) => $query->with('uploader'))
            ->defaultSort('id')
            ->columns([
                TextColumn::make('collection')->label(__('Jenis'))->formatStateUsing(fn (string $state): string => ReceiptFileKind::from($state)->label()),
                TextColumn::make('original_name')->label(__('Berkas'))->wrap(),
                TextColumn::make('uploader.name')->label(__('Diunggah oleh')),
                TextColumn::make('created_at')->label(__('Waktu'))->dateTime('d/m/Y H:i'),
            ])
            ->headerActions([
                Action::make('upload')->label(__('Tambah berkas'))->icon(Heroicon::OutlinedArrowUpTray)->visible(fn (): bool => $this->isOpen())
                    ->schema([Select::make('kind')->label(__('Jenis'))->options(ReceiptFileKind::uploadable())->required(), VendorForm::upload(__('Berkas'))])
                    ->action(function (array $data): void {
                        self::runInModal(fn () => app(AttachReceiptFile::class)->execute(auth()->user(), $this->receipt(), $data['file'], ReceiptFileKind::from($data['kind'])));
                        Notification::make()->success()->title(__('Berkas ditambahkan'))->send();
                    }),
            ])
            ->recordActions([
                Action::make('download')->label(__('Unduh'))->icon(Heroicon::OutlinedArrowDownTray)->color('gray')->url(fn (PrivateFile $record): string => $record->url())->openUrlInNewTab(),
                Action::make('remove')->label(__('Hapus'))->icon(Heroicon::OutlinedTrash)->color('danger')->requiresConfirmation()->visible(fn (): bool => $this->isOpen())
                    ->action(function (PrivateFile $record): void {
                        self::runInModal(fn () => app(RemoveReceiptFile::class)->execute(auth()->user(), $this->receipt(), $record));
                        Notification::make()->success()->title(__('Berkas dihapus'))->send();
                    }),
            ])
            ->emptyStateHeading(__('Belum ada berkas'))
            ->emptyStateDescription(__('Unggah surat jalan dan foto sebelum penerimaan disahkan.'));
    }

    private function isOpen(): bool
    {
        return in_array($this->receipt()->status, [ReceiptStatus::Draft, ReceiptStatus::Inspected], true) && Gate::allows('manage', $this->receipt());
    }

    private function receipt(): Receipt
    {
        /** @var Receipt */
        return $this->getOwnerRecord();
    }
}
