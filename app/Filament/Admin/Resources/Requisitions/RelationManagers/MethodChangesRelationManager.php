<?php

namespace App\Filament\Admin\Resources\Requisitions\RelationManagers;

use App\Domain\Requisition\Enums\ProcurementMethod;
use App\Domain\Requisition\Models\ProcurementMethodChange;
use App\Filament\Admin\Resources\Approvals\ApprovalResource;
use App\Filament\Shared\Display;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

class MethodChangesRelationManager extends RelationManager
{
    protected static string $relationship = 'methodChanges';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Penggantian metode');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return Gate::allows('view', $ownerRecord);
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        $method = fn (string $name, string $label): TextColumn => TextColumn::make($name)->label($label)->formatStateUsing(fn (ProcurementMethod $state): string => $state->label());

        return $table
            ->modelLabel(__('usulan metode'))
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['requestedBy', 'approvalRequests', 'requisition']))
            ->defaultSort('id', 'desc')
            ->columns([
                $method('from_method', __('Dari')), $method('to_method', __('Menjadi')),
                TextColumn::make('reason')->label(__('Alasan'))->wrap(),
                TextColumn::make('requestedBy.name')->label(__('Pengusul')),
                Display::badgeColumn('status'),
            ])
            ->recordActions([
                Action::make('approval')->label(__('Lihat persetujuan'))->color('gray')
                    ->visible(fn (ProcurementMethodChange $record): bool => $record->approvalRequests->isNotEmpty())
                    ->url(fn (ProcurementMethodChange $record): string => ApprovalResource::getUrl('view', ['record' => $record->approvalRequests->last()])),
            ])
            ->emptyStateHeading(__('Metode belum pernah diganti'));
    }
}
