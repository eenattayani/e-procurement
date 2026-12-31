<?php

namespace App\Filament\Admin\Resources\Contracts\RelationManagers;

use App\Domain\Contract\Actions\AttachContractFile;
use App\Domain\Contract\Actions\RemoveContractFile;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Models\Contract;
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

class DocumentsRelationManager extends RelationManager
{
    use RunsActions;

    protected static string $relationship = 'attachments';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Dokumen');
    }

    /** Hak lihat dokumen mengikuti hak lihat kontrak. */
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
            ->modelLabel(__('dokumen'))
            ->modifyQueryUsing(fn (Builder $query) => $query->with('uploader'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('original_name')->label(__('Berkas'))->wrap(),
                TextColumn::make('size')->label(__('Ukuran'))->formatStateUsing(fn (int $state): string => Number::fileSize($state)),
                TextColumn::make('uploader.name')->label(__('Diunggah oleh')),
                TextColumn::make('created_at')->label(__('Waktu'))->dateTime('d/m/Y H:i'),
            ])
            ->headerActions([
                Action::make('upload')->label(__('Tambah dokumen'))->icon(Heroicon::OutlinedArrowUpTray)
                    ->visible(fn (): bool => ($this->contract()->status === ContractStatus::Draft || $this->contract()->status->isRunning()) && Gate::allows('manage', $this->contract()))
                    ->schema([VendorForm::upload(__('Berkas'))])
                    ->action(function (array $data): void {
                        self::runInModal(fn () => app(AttachContractFile::class)->execute(auth()->user(), $this->contract(), $data['file']));
                        Notification::make()->success()->title(__('Dokumen ditambahkan'))->send();
                    }),
            ])
            ->recordActions([
                Action::make('download')->label(__('Unduh'))->icon(Heroicon::OutlinedArrowDownTray)->color('gray')->url(fn (PrivateFile $record): string => $record->url())->openUrlInNewTab(),
                Action::make('remove')->label(__('Hapus'))->icon(Heroicon::OutlinedTrash)->color('danger')->requiresConfirmation()->visible(fn (): bool => Gate::allows('update', $this->contract()))
                    ->action(function (PrivateFile $record): void {
                        self::runInModal(fn () => app(RemoveContractFile::class)->execute(auth()->user(), $this->contract(), $record));
                        Notification::make()->success()->title(__('Dokumen dihapus'))->send();
                    }),
            ])
            ->emptyStateHeading(__('Belum ada dokumen'))
            ->emptyStateDescription(__('Unggah dokumen kontrak sebelum mengajukan persetujuan.'));
    }

    private function contract(): Contract
    {
        /** @var Contract */
        return $this->getOwnerRecord();
    }
}
