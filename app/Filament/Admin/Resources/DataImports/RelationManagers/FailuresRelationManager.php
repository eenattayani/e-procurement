<?php

namespace App\Filament\Admin\Resources\DataImports\RelationManagers;

use App\Domain\Installation\Enums\ImportType;
use App\Support\Imports\ImportBatch;
use App\Support\Imports\ImportFailure;
use App\Support\Imports\ImportStatus;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

class FailuresRelationManager extends RelationManager
{
    protected static string $relationship = 'failures';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Baris yang perlu diperbaiki');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof ImportBatch && Gate::allows('view', $ownerRecord);
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        /** @var ImportBatch $batch */
        $batch = $this->getOwnerRecord();
        $columns = ImportType::from($batch->type)->importer()->headers();

        return $table
            ->modelLabel(__('baris'))
            ->columns([
                TextColumn::make('row_number')->label(__('Baris Excel'))->alignCenter(),
                TextColumn::make('errors')->label(__('Alasan'))->wrap()->state(fn (ImportFailure $record): string => implode(' ', $record->errors))->color('danger')->extraCellAttributes(['style' => 'min-width: 18rem']),
                TextColumn::make('payload')->label(__('Isi'))->wrap()
                    ->state(fn (ImportFailure $record): string => implode(', ', array_map(
                        fn (string $field, string $label): string => $label.': '.(($record->payload[$field] ?? '') === '' ? '-' : $record->payload[$field]),
                        array_keys($columns), $columns,
                    )))->limit(200)->extraCellAttributes(['style' => 'min-width: 22rem']),
            ])
            // Tabel ini komponen terpisah, jadi pemantauan di halaman induk tidak ikut menyegarkannya.
            ->poll(fn (): ?string => $this->isRunning() ? '5s' : null)
            ->emptyStateHeading(fn (): string => $this->isRunning() ? __('Impor masih berjalan') : __('Tidak ada baris yang salah'));
    }

    private function isRunning(): bool
    {
        /** @var ImportBatch $batch */
        $batch = $this->getOwnerRecord();

        return ImportBatch::query()->whereKey($batch->getKey())->where('status', ImportStatus::Queued)->exists();
    }
}
