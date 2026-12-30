<?php

namespace App\Filament\Admin\Resources\Sourcing\RelationManagers;

use App\Domain\Sourcing\Actions\AnswerQuestion;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\Models\SourcingQuestion;
use App\Filament\Concerns\RunsActions;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

class QuestionsRelationManager extends RelationManager
{
    use RunsActions;

    protected static string $relationship = 'questions';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Tanya jawab');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof SourcingPackage && $ownerRecord->published_at !== null && Gate::allows('view', $ownerRecord);
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel(__('pertanyaan'))
            ->description(__('Peserta lain hanya melihat kalimat yang Anda tampilkan dan jawabannya, tanpa nama penanya.'))
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['participant.vendor', 'answerer']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label(__('Waktu'))->dateTime('d/m/Y H:i'),
                TextColumn::make('participant.vendor.name')->label(__('Penanya')),
                TextColumn::make('question')->label(__('Pertanyaan'))->wrap()->extraCellAttributes(['style' => 'min-width: 16rem']),
                TextColumn::make('answer')->label(__('Jawaban'))->wrap()->placeholder(__('Belum dijawab'))->extraCellAttributes(['style' => 'min-width: 16rem']),
                TextColumn::make('answerer.name')->label(__('Dijawab oleh'))->placeholder('-'),
            ])
            ->recordActions([
                Action::make('answer')->label(__('Jawab'))
                    ->visible(fn (SourcingQuestion $record): bool => $record->published_at === null && $this->package()->acceptsBids() && Gate::allows('conduct', $this->package()))
                    ->fillForm(fn (SourcingQuestion $record): array => ['published_question' => $record->question])
                    ->schema([
                        Textarea::make('published_question')->label(__('Pertanyaan yang ditampilkan'))->helperText(__('Sunting bila kalimatnya menunjukkan siapa penanyanya.'))->required()->maxLength(5000),
                        Textarea::make('answer')->label(__('Jawaban'))->required()->maxLength(5000),
                    ])
                    ->action(function (SourcingQuestion $record, array $data): void {
                        self::runInModal(fn () => app(AnswerQuestion::class)->execute(auth()->user(), $record, $data));
                        Notification::make()->success()->title(__('Jawaban dibagikan ke semua peserta'))->send();
                    }),
            ])
            ->emptyStateHeading(__('Belum ada pertanyaan'));
    }

    private function package(): SourcingPackage
    {
        /** @var SourcingPackage */
        return $this->getOwnerRecord();
    }
}
