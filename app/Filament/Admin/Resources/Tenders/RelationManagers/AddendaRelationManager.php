<?php

namespace App\Filament\Admin\Resources\Tenders\RelationManagers;

use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Tendering\Models\TenderAddendum;
use App\Support\Files\PrivateFile;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/** Addendum diterbitkan dari tombol di halaman tender dan tidak dapat diubah. */
class AddendaRelationManager extends RelationManager
{
    protected static string $relationship = 'addenda';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Addendum');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof SourcingPackage && $ownerRecord->published_at !== null && Gate::allows('view', $ownerRecord);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel(__('addendum'))
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['publisher', 'files']))
            ->columns([
                TextColumn::make('number')->label(__('Nomor')),
                TextColumn::make('title')->label(__('Judul'))->wrap()->description(fn (TenderAddendum $record): string => $record->content)->extraCellAttributes(['style' => 'min-width: 18rem']),
                TextColumn::make('file_links')->label(__('Berkas'))->html()->listWithLineBreaks()->placeholder('-')
                    ->state(fn (TenderAddendum $record): array => $record->files->map(fn (PrivateFile $file): string => '<a class="text-primary-600 underline" target="_blank" href="'.e($file->url()).'">'.e($file->original_name).'</a>')->all()),
                TextColumn::make('publisher.name')->label(__('Diterbitkan oleh')),
                TextColumn::make('created_at')->label(__('Waktu'))->dateTime('d/m/Y H:i'),
            ])
            ->emptyStateHeading(__('Belum ada addendum'));
    }
}
