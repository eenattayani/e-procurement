<?php

namespace App\Filament\Admin\Resources\Budgets\RelationManagers;

use App\Domain\Budget\Models\Budget;
use App\Filament\Shared\Display;
use App\Support\Money\Money;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class EntriesRelationManager extends RelationManager
{
    protected static string $relationship = 'entries';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Mutasi');
    }

    public function table(Table $table): Table
    {
        $delta = fn (string $balance, string $label): TextColumn => TextColumn::make("delta_{$balance}")->label($label)->alignEnd()
            ->formatStateUsing(fn (string $state): string => Money::of($state)->equals(Money::zero()) ? '-' : Money::of($state)->format());
        $labels = ['allocated' => __('Alokasi'), 'reserved' => __('Dicadangkan'), 'committed' => __('Komitmen'), 'realized' => __('Realisasi')];

        return $table
            ->modelLabel(__('mutasi'))
            ->modifyQueryUsing(fn (Builder $query) => $query->with('causer'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label(__('Waktu'))->dateTime('d/m/Y H:i'),
                Display::badgeColumn('type', __('Jenis')),
                TextColumn::make('reason')->label(__('Keterangan'))->placeholder('-')->wrap(),
                ...array_map(fn (string $balance): TextColumn => $delta($balance, $labels[$balance]), Budget::BALANCES),
                TextColumn::make('causer.name')->label(__('Oleh'))->placeholder(__('Sistem')),
            ])
            ->emptyStateHeading(__('Belum ada mutasi'));
    }

    public function isReadOnly(): bool
    {
        return true;
    }
}
