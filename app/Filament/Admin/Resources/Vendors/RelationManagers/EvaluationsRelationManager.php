<?php

namespace App\Filament\Admin\Resources\Vendors\RelationManagers;

use App\Domain\Performance\Models\VendorEvaluation;
use App\Filament\Admin\Resources\VendorEvaluations\VendorEvaluationResource;
use App\Filament\Shared\Display;
use App\Support\Money\Quantity;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class EvaluationsRelationManager extends RelationManager
{
    protected static string $relationship = 'evaluations';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return VendorEvaluationResource::canAccess() && parent::canViewForRecord($ownerRecord, $pageClass);
    }

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Kinerja');
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('period_start', 'desc')
            ->columns([
                TextColumn::make('period_start')->label(__('Periode'))->sortable()->color('primary')
                    ->formatStateUsing(fn (VendorEvaluation $record): string => $record->periodLabel())->url(fn (VendorEvaluation $record): string => VendorEvaluationResource::getUrl('view', ['record' => $record])),
                TextColumn::make('total_score')->label(__('Nilai akhir'))->alignEnd()->placeholder(__('Belum lengkap'))->formatStateUsing(fn (string $state): string => Quantity::score($state)),
                Display::badgeColumn('grade', __('Grade'))->placeholder('-'),
                Display::badgeColumn('status'),
                TextColumn::make('finalized_at')->label(__('Final sejak'))->date('d/m/Y')->placeholder('-'),
            ])
            ->emptyStateHeading(__('Vendor ini belum pernah dinilai'));
    }
}
