<?php

namespace App\Filament\Vendor\Resources\Opportunities\RelationManagers;

use App\Domain\Sourcing\Models\SourcingQuestion;
use App\Filament\Vendor\VendorAccount;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/** Jawaban untuk semua peserta dan pertanyaan milik vendor sendiri. Kalimat asli peserta lain tidak pernah tampil. */
class QuestionsRelationManager extends RelationManager
{
    protected static string $relationship = 'questions';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Tanya jawab');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return Gate::allows('view', $ownerRecord);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel(__('pertanyaan'))
            ->modifyQueryUsing(fn (Builder $query) => $query->with('participant')->where(fn (Builder $visible) => $visible->whereNotNull('published_at')
                ->orWhereHas('participant', fn (Builder $participant) => $participant->where('vendor_id', VendorAccount::current()->vendor_id))))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('text')->label(__('Pertanyaan'))->wrap()->extraCellAttributes(['style' => 'min-width: 16rem'])
                    ->state(fn (SourcingQuestion $record): ?string => $this->isOwn($record) ? $record->question : $record->published_question)
                    ->description(fn (SourcingQuestion $record): ?string => $this->isOwn($record) ? __('Pertanyaan Anda') : null),
                TextColumn::make('answer')->label(__('Jawaban'))->wrap()->placeholder(__('Belum dijawab'))->extraCellAttributes(['style' => 'min-width: 16rem']),
                TextColumn::make('published_at')->label(__('Dijawab'))->dateTime('d/m/Y H:i')->placeholder('-'),
            ])
            ->emptyStateHeading(__('Belum ada pertanyaan'));
    }

    private function isOwn(SourcingQuestion $question): bool
    {
        return $question->participant?->vendor_id === VendorAccount::current()->vendor_id;
    }
}
