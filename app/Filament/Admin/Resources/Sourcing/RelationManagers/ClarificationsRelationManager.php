<?php

namespace App\Filament\Admin\Resources\Sourcing\RelationManagers;

use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/** Permintaan klarifikasi dibuat dari tombol di halaman paket. */
class ClarificationsRelationManager extends RelationManager
{
    protected static string $relationship = 'clarifications';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Klarifikasi');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof SourcingPackage && Gate::allows('view', $ownerRecord)
            && in_array($ownerRecord->status, [SourcingStatus::Evaluation, SourcingStatus::AwardApproval, SourcingStatus::Awarded, SourcingStatus::Objection, SourcingStatus::Completed, SourcingStatus::Failed, SourcingStatus::Cancelled], true);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel(__('klarifikasi'))
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['participant.vendor', 'asker', 'answerer']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label(__('Waktu'))->dateTime('d/m/Y H:i'),
                TextColumn::make('participant.vendor.name')->label(__('Peserta')),
                TextColumn::make('question')->label(__('Pertanyaan'))->wrap()->extraCellAttributes(['style' => 'min-width: 16rem']),
                TextColumn::make('asker.name')->label(__('Ditanyakan oleh')),
                TextColumn::make('answer')->label(__('Jawaban'))->wrap()->placeholder(__('Belum dijawab'))->extraCellAttributes(['style' => 'min-width: 16rem']),
                TextColumn::make('answered_at')->label(__('Dijawab'))->dateTime('d/m/Y H:i')->placeholder('-'),
            ])
            ->emptyStateHeading(__('Belum ada klarifikasi'));
    }
}
