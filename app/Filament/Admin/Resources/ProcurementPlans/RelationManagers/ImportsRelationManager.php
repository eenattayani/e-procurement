<?php

namespace App\Filament\Admin\Resources\ProcurementPlans\RelationManagers;

use App\Domain\Planning\PlanItemSheet;
use App\Filament\Shared\ExcelDownload;
use App\Support\Imports\ImportBatch;
use App\Support\Imports\ImportFailure;
use Filament\Actions\Action;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\On;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImportsRelationManager extends RelationManager
{
    private const int PREVIEW = 100;

    protected static string $relationship = 'imports';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Riwayat impor');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    #[On('plan-imported')]
    public function refresh(): void
    {
        $this->resetTable();
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel(__('impor'))
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['creator', 'file']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label(__('Waktu'))->dateTime('d/m/Y H:i'),
                TextColumn::make('file.original_name')->label(__('Berkas'))->wrap()->url(fn (ImportBatch $record): ?string => $record->file?->url()),
                TextColumn::make('creator.name')->label(__('Oleh')),
                TextColumn::make('total')->label(__('Baris'))->alignCenter(),
                TextColumn::make('success')->label(__('Masuk'))->alignCenter()->badge()->color('success'),
                TextColumn::make('failed')->label(__('Gagal'))->alignCenter()->badge()->color(fn (int $state): string => $state === 0 ? 'gray' : 'danger'),
            ])
            ->recordActions([
                Action::make('failures')->label(__('Lihat baris gagal'))->color('gray')->modalSubmitAction(false)->modalCancelActionLabel(__('Tutup'))
                    ->visible(fn (ImportBatch $record): bool => $record->failed > 0)
                    ->modalDescription(fn (ImportBatch $record): ?string => $record->failed > self::PREVIEW ? __('Menampilkan :max baris pertama. Unduh laporan untuk melihat semuanya.', ['max' => self::PREVIEW]) : null)
                    ->schema([
                        RepeatableEntry::make('rows')->label(__('Baris gagal'))->hiddenLabel()
                            ->state(fn (ImportBatch $record): array => $record->failures()->limit(self::PREVIEW)->get()->map(fn (ImportFailure $failure): array => [
                                'row' => $failure->row_number, 'name' => $failure->payload['name'] ?? '', 'errors' => implode(' ', $failure->errors),
                            ])->all())
                            ->table([TableColumn::make(__('Baris')), TableColumn::make(__('Uraian')), TableColumn::make(__('Alasan'))])
                            ->schema([TextEntry::make('row')->label(__('Baris')), TextEntry::make('name')->label(__('Uraian'))->placeholder('-'), TextEntry::make('errors')->label(__('Alasan'))]),
                    ]),
                Action::make('download')->label(__('Unduh baris gagal'))->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                    ->visible(fn (ImportBatch $record): bool => $record->failed > 0)
                    ->action(fn (ImportBatch $record): StreamedResponse => ExcelDownload::make(app(PlanItemSheet::class)->failures($record), "baris-gagal-{$record->id}.xlsx")),
            ])
            ->emptyStateHeading(__('Belum ada impor'));
    }
}
