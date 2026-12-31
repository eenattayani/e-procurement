<?php

namespace App\Filament\Admin\Resources\Vendors\RelationManagers;

use App\Domain\Contract\Models\Contract;
use App\Filament\Admin\Resources\Contracts\ContractResource;
use App\Filament\Shared\Display;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ContractsRelationManager extends RelationManager
{
    protected static string $relationship = 'contracts';

    /** Hak lihat dan status modul kontrak mengikuti resource kontrak. */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return ContractResource::canAccess() && parent::canViewForRecord($ownerRecord, $pageClass);
    }

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Riwayat kontrak');
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label(__('Nomor'))->searchable()->color('primary')->url(fn (Contract $record): string => ContractResource::getUrl('view', ['record' => $record])),
                TextColumn::make('title')->label(__('Judul'))->wrap()->extraCellAttributes(['style' => 'min-width: 14rem']),
                Display::moneyColumn('current_value', __('Nilai'))->sortable(),
                TextColumn::make('starts_at')->label(__('Mulai'))->date('d/m/Y', 'UTC'),
                TextColumn::make('ends_at')->label(__('Berakhir'))->date('d/m/Y', 'UTC')->sortable(),
                Display::badgeColumn('status'),
            ])
            ->emptyStateHeading(__('Belum ada kontrak dengan vendor ini'));
    }
}
