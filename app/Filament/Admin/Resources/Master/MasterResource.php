<?php

namespace App\Filament\Admin\Resources\Master;

use App\Filament\Admin\NavigationGroup;
use App\Filament\Concerns\RunsActions;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Satu halaman dengan formulir modal. Turunan menyatakan Action penyimpannya lewat persist(). */
abstract class MasterResource extends Resource
{
    use RunsActions;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Master;

    /** @param array<string, mixed> $data */
    abstract protected static function persist(array $data, ?Model $record = null): Model;

    public static function createAction(): CreateAction
    {
        return CreateAction::make()->createAnother(false)
            ->using(fn (array $data): Model => self::runInModal(fn (): Model => static::persist($data)));
    }

    protected static function editAction(): EditAction
    {
        return EditAction::make()
            ->using(fn (Model $record, array $data): Model => self::runInModal(fn (): Model => static::persist($data, $record)));
    }

    protected static function activeColumn(): TextColumn
    {
        return TextColumn::make('is_active')->label(__('Status'))->badge()
            ->formatStateUsing(fn (bool $state): string => $state ? __('Aktif') : __('Nonaktif'))
            ->color(fn (bool $state): string => $state ? 'success' : 'gray');
    }

    protected static function activeFilter(): TernaryFilter
    {
        return TernaryFilter::make('is_active')->label(__('Aktif'));
    }
}
