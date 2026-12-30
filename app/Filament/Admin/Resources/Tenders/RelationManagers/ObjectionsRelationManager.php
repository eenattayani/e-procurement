<?php

namespace App\Filament\Admin\Resources\Tenders\RelationManagers;

use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Tendering\Actions\RespondObjection;
use App\Domain\Tendering\Enums\ObjectionStatus;
use App\Domain\Tendering\Models\TenderObjection;
use App\Filament\Admin\Resources\Tenders\TenderResource;
use App\Filament\Concerns\RunsActions;
use App\Filament\Shared\Display;
use App\Support\Files\PrivateFile;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

class ObjectionsRelationManager extends RelationManager
{
    use RunsActions;

    protected static string $relationship = 'objections';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Sanggahan');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof SourcingPackage && $ownerRecord->objections()->exists() && Gate::allows('view', $ownerRecord);
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel(__('sanggahan'))
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['participant.vendor', 'responder', 'files']))
            ->columns([
                TextColumn::make('submitted_at')->label(__('Waktu'))->dateTime('d/m/Y H:i'),
                TextColumn::make('participant.vendor.name')->label(__('Peserta')),
                TextColumn::make('content')->label(__('Isi sanggahan'))->wrap()->extraCellAttributes(['style' => 'min-width: 16rem']),
                TextColumn::make('file_links')->label(__('Berkas'))->html()->placeholder('-')
                    ->state(fn (TenderObjection $record): array => $record->files->map(fn (PrivateFile $file): string => '<a class="text-primary-600 underline" target="_blank" href="'.e($file->url()).'">'.e($file->original_name).'</a>')->all()),
                Display::badgeColumn('status'),
                TextColumn::make('response')->label(__('Jawaban'))->wrap()->placeholder(__('Belum dijawab'))->extraCellAttributes(['style' => 'min-width: 16rem']),
                TextColumn::make('responder.name')->label(__('Dijawab oleh'))->placeholder('-'),
            ])
            ->recordActions([
                Action::make('respond')->label(__('Jawab'))
                    ->visible(fn (TenderObjection $record): bool => $record->status === ObjectionStatus::Submitted && Gate::allows('manage', $this->getOwnerRecord()))
                    ->modalDescription(__('Sanggahan yang diterima mencabut penetapan pemenang dan mengembalikan tender ke tahap evaluasi.'))
                    ->schema([
                        Radio::make('accepted')->label(__('Keputusan'))->options([0 => __('Tolak sanggahan'), 1 => __('Terima sanggahan')])->required(),
                        Textarea::make('response')->label(__('Jawaban'))->helperText(__('Jangan menulis harga atau nilai peserta lain.'))->rows(5)->required()->maxLength(10000),
                    ])
                    ->action(function (TenderObjection $record, array $data): void {
                        self::runInModal(fn () => app(RespondObjection::class)->execute(auth()->user(), $record, $data));
                        Notification::make()->success()->title(__('Jawaban dikirim'))->send();
                        $this->redirect(TenderResource::getUrl('view', ['record' => $this->getOwnerRecord()]));
                    }),
            ]);
    }
}
