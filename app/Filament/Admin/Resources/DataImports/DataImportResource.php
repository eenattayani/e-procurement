<?php

namespace App\Filament\Admin\Resources\DataImports;

use App\Domain\Installation\Enums\ImportType;
use App\Filament\Admin\NavigationGroup;
use App\Filament\Admin\Resources\DataImports\Pages\ListDataImports;
use App\Filament\Admin\Resources\DataImports\Pages\ViewDataImport;
use App\Filament\Admin\Resources\DataImports\RelationManagers\FailuresRelationManager;
use App\Filament\Shared\Display;
use App\Support\Imports\ImportBatch;
use App\Support\Imports\ImportStatus;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

/** Impor data awal. Riwayat impor item rencana tetap berada di halaman rencananya. */
class DataImportResource extends Resource
{
    protected static ?string $model = ImportBatch::class;

    protected static ?string $slug = 'data-imports';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUpTray;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Master;

    protected static ?int $navigationSort = 90;

    protected static bool $isGloballySearchable = false;

    public static function canViewAny(): bool
    {
        return Gate::allows('create', ImportBatch::class);
    }

    public static function getModelLabel(): string
    {
        return __('impor');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Impor data awal');
    }

    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();

        return parent::getEloquentQuery()->whereNull('target_type')->whereIn('type', $user === null ? [] : array_keys(ImportType::optionsFor($user)))->with(['creator', 'starter', 'file']);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Ringkasan'))->columns(['default' => 1, 'sm' => 2, 'lg' => 4])
                ->description(fn (ImportBatch $record): string => match ($record->status) {
                    ImportStatus::Preview => __('Belum ada data yang disimpan. Periksa hasil di bawah, lalu pilih Impor.'),
                    ImportStatus::Queued => __('Impor berjalan di latar belakang. Anda boleh menutup halaman ini dan akan menerima notifikasi.'),
                    ImportStatus::Completed => __('Baris yang gagal dapat diunduh, diperbaiki, lalu diunggah lagi.'),
                    ImportStatus::Failed => __('Baris yang sudah masuk tidak akan diulang saat impor dilanjutkan.'),
                    ImportStatus::Cancelled => __('Berkas dan hasil pemeriksaannya sudah dihapus.'),
                })
                ->schema([
                    Display::badgeEntry('status'),
                    TextEntry::make('total')->label(__('Baris data')),
                    TextEntry::make('success')->label(fn (ImportBatch $record): string => $record->status === ImportStatus::Preview ? __('Siap diimpor') : __('Masuk'))->badge()->color('success'),
                    TextEntry::make('failed')->label(fn (ImportBatch $record): string => $record->status === ImportStatus::Preview ? __('Perlu diperbaiki') : __('Gagal'))->badge()->color(fn (int $state): string => $state === 0 ? 'gray' : 'danger'),
                    TextEntry::make('file.original_name')->label(__('Berkas'))->placeholder('-')->url(fn (ImportBatch $record): ?string => $record->file?->url()),
                    TextEntry::make('creator.name')->label(__('Diunggah oleh'))->helperText(fn (ImportBatch $record): string => $record->created_at->format('d/m/Y H:i')),
                    TextEntry::make('starter.name')->label(__('Dijalankan oleh'))->placeholder('-'),
                    TextEntry::make('completed_at')->label(__('Selesai'))->dateTime('d/m/Y H:i')->placeholder('-'),
                    TextEntry::make('error')->label(__('Penyebab terhenti'))->color('danger')->columnSpanFull()->visible(fn (ImportBatch $record): bool => $record->status === ImportStatus::Failed),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->poll(fn (): ?string => self::getEloquentQuery()->where('status', ImportStatus::Queued)->exists() ? '10s' : null)
            ->columns([
                TextColumn::make('created_at')->label(__('Waktu'))->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('type')->label(__('Data'))->formatStateUsing(fn (string $state): string => ImportType::from($state)->label()),
                TextColumn::make('file.original_name')->label(__('Berkas'))->wrap()->placeholder('-'),
                Display::badgeColumn('status'),
                TextColumn::make('total')->label(__('Baris'))->alignCenter(),
                TextColumn::make('success')->label(__('Benar'))->alignCenter()->badge()->color('success'),
                TextColumn::make('failed')->label(__('Gagal'))->alignCenter()->badge()->color(fn (int $state): string => $state === 0 ? 'gray' : 'danger'),
                TextColumn::make('creator.name')->label(__('Oleh')),
            ])
            ->recordActions([ViewAction::make()])
            ->emptyStateHeading(__('Belum ada impor'))
            ->emptyStateDescription(__('Unduh template, isi datanya, lalu unggah. Data diperiksa dulu sebelum disimpan. Urutan yang disarankan: divisi, pengguna, barang dan jasa, vendor, lalu anggaran.'));
    }

    public static function getRelations(): array
    {
        return [FailuresRelationManager::class];
    }

    public static function getPages(): array
    {
        return ['index' => ListDataImports::route('/'), 'view' => ViewDataImport::route('/{record}')];
    }
}
