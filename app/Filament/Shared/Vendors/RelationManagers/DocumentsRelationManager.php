<?php

namespace App\Filament\Shared\Vendors\RelationManagers;

use App\Domain\Vendor\Actions\ReviewVendorDocument;
use App\Domain\Vendor\Actions\SubmitVendorDocument;
use App\Domain\Vendor\Enums\ReviewStatus;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Domain\Vendor\Models\VendorDocument;
use App\Domain\Vendor\Models\VendorDocumentType;
use App\Filament\Shared\Vendors\VendorForm;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

class DocumentsRelationManager extends VendorRelationManager
{
    protected static string $relationship = 'documents';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Dokumen legal');
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel(__('dokumen'))
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['type', 'file', 'submittedBy', 'verifier']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('type.name')->label(__('Jenis')),
                TextColumn::make('number')->label(__('Nomor')),
                TextColumn::make('expires_at')->label(__('Berlaku sampai'))->date('d/m/Y', 'UTC')->placeholder(__('Tanpa batas'))
                    ->color(fn (VendorDocument $record): ?string => $record->isExpired() ? 'danger' : null)
                    ->description(fn (VendorDocument $record): ?string => $record->isExpired() ? __('Kedaluwarsa') : null),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (ReviewStatus $state): string => $state->label())->color(fn (ReviewStatus $state): string => $state->color()),
                TextColumn::make('note')->label(__('Catatan'))->placeholder('-')->wrap(),
                TextColumn::make('submittedBy.name')->label(__('Diunggah oleh')),
                TextColumn::make('verifier.name')->label(__('Diperiksa oleh'))->placeholder('-')->visible(! $this->isPortal()),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('Status'))->options(array_column(array_map(
                    fn (ReviewStatus $status): array => [$status->value, $status->label()], ReviewStatus::cases()), 1, 0)),
            ])
            ->headerActions([$this->uploadAction()])
            ->recordActions([
                Action::make('download')->label(__('Unduh'))->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                    ->url(fn (VendorDocument $record): ?string => $record->file?->url())->openUrlInNewTab()
                    ->visible(fn (VendorDocument $record): bool => $record->file !== null),
                Action::make('approve')->label(__('Verifikasi'))->icon(Heroicon::OutlinedCheck)->color('success')
                    ->visible(fn (VendorDocument $record): bool => $this->canReview($record))
                    ->requiresConfirmation()
                    ->modalDescription(__('Pastikan nomor, nama perusahaan, dan masa berlaku sesuai dengan berkas.'))
                    ->action(function (VendorDocument $record): void {
                        self::runInModal(fn () => app(ReviewVendorDocument::class)->execute($this->staff(), $record, true));
                        Notification::make()->success()->title(__('Dokumen diverifikasi'))->send();
                    }),
                Action::make('reject')->label(__('Tolak'))->icon(Heroicon::OutlinedXMark)->color('danger')
                    ->visible(fn (VendorDocument $record): bool => $this->canReview($record))
                    ->schema([Textarea::make('note')->label(__('Catatan untuk vendor'))->required()->maxLength(1000)])
                    ->action(function (VendorDocument $record, array $data): void {
                        self::runInModal(fn () => app(ReviewVendorDocument::class)->execute($this->staff(), $record, false, $data['note']));
                        Notification::make()->success()->title(__('Dokumen ditolak'))->send();
                    }),
            ])
            ->emptyStateHeading(__('Belum ada dokumen'))
            ->emptyStateDescription(__('Unggah dokumen legal perusahaan untuk diperiksa.'));
    }

    private function uploadAction(): Action
    {
        return Action::make('upload')->label(__('Unggah dokumen'))->icon(Heroicon::OutlinedArrowUpTray)
            ->visible(fn (): bool => $this->canChange())
            ->modalDescription(__('Untuk memperpanjang dokumen, unggah jenis yang sama. Dokumen lama tetap berlaku sampai yang baru diverifikasi.'))
            ->schema([
                Select::make('type_id')->label(__('Jenis dokumen'))->required()->live()
                    ->options(fn (): array => VendorDocumentType::query()->where('is_active', true)->orderByDesc('is_required')->orderBy('name')->get()
                        ->mapWithKeys(fn (VendorDocumentType $type): array => [$type->id => $type->name.($type->is_required ? ' ('.__('wajib').')' : '')])->all()),
                TextInput::make('number')->label(__('Nomor dokumen'))->required()->maxLength(100),
                DatePicker::make('issued_at')->label(__('Tanggal terbit'))->maxDate(VendorDocument::today()),
                DatePicker::make('expires_at')->label(__('Berlaku sampai'))->minDate(VendorDocument::today())->required()
                    ->visible(fn (Get $get): bool => VendorDocumentType::query()->whereKey($get('type_id'))->where('has_expiry', true)->exists()),
                VendorForm::upload(__('Berkas')),
            ])
            ->action(function (array $data): void {
                self::runInModal(fn () => app(SubmitVendorDocument::class)->execute($this->actor(), $this->vendor(), $data));
                Notification::make()->success()->title(__('Dokumen diunggah'))->send();
            });
    }

    private function canReview(VendorDocument $document): bool
    {
        return $document->status === ReviewStatus::Pending
            && in_array($this->vendor()->status, [VendorStatus::Verification, VendorStatus::Active, VendorStatus::Inactive], true)
            && Gate::forUser($this->actor())->allows('review', $document);
    }
}
