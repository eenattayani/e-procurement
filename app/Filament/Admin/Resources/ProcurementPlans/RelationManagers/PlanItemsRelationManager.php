<?php

namespace App\Filament\Admin\Resources\ProcurementPlans\RelationManagers;

use App\Domain\Master\Models\Category;
use App\Domain\Planning\Actions\DeletePlanItem;
use App\Domain\Planning\Actions\ImportPlanItems;
use App\Domain\Planning\Actions\SavePlanItem;
use App\Domain\Planning\Models\ImportBatch;
use App\Domain\Planning\Models\ProcurementPlan;
use App\Domain\Planning\Models\ProcurementPlanItem;
use App\Domain\Planning\PlanItemSheet;
use App\Filament\Concerns\RunsActions;
use App\Filament\Shared\Display;
use App\Filament\Shared\Fields\MoneyInput;
use App\Support\Files\FileType;
use App\Support\Settings\Settings;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PlanItemsRelationManager extends RelationManager
{
    use RunsActions;

    protected static string $relationship = 'items';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Item rencana');
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('category_id')->label(__('Kategori'))->required()->searchable()
                ->options(fn (?ProcurementPlanItem $record): array => Category::query()->where(fn (Builder $q) => $q->where('is_active', true)->orWhere('id', $record?->category_id))->orderBy('name')->pluck('name', 'id')->all()),
            Select::make('planned_month')->label(__('Bulan'))->options(ProcurementPlanItem::months())->required(),
            TextInput::make('name')->label(__('Uraian'))->required()->maxLength(255)->columnSpanFull(),
            MoneyInput::make('estimated_amount')->label(__('Estimasi termasuk pajak'))->required(),
            TextInput::make('funding_source')->label(__('Sumber anggaran'))->required()->maxLength(100)->placeholder(__('Contoh: Opex')),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel(__('item'))
            ->modifyQueryUsing(fn (Builder $query) => $query->scopes('withApprovedTotal')->with(['plan', 'category', 'budget']))
            ->defaultSort('planned_month')
            ->columns([
                TextColumn::make('planned_month')->label(__('Bulan'))->sortable()->formatStateUsing(fn (int $state): string => ProcurementPlanItem::months()[$state]),
                TextColumn::make('name')->label(__('Uraian'))->searchable()->wrap(),
                TextColumn::make('category.name')->label(__('Kategori')),
                TextColumn::make('funding_source')->label(__('Sumber')),
                Display::moneyColumn('estimated_amount', __('Estimasi'))->sortable(),
                TextColumn::make('approved_total')->label(__('PR disetujui'))->alignEnd()->state(fn (ProcurementPlanItem $record): string => $record->approvedTotal()->format()),
                TextColumn::make('budget.code')->label(__('Anggaran'))->placeholder(__('Belum dialokasikan')),
            ])
            ->filters([
                SelectFilter::make('category_id')->label(__('Kategori'))->relationship('category', 'name')->searchable()->preload(),
                SelectFilter::make('planned_month')->label(__('Bulan'))->options(ProcurementPlanItem::months()),
            ])
            ->headerActions([
                CreateAction::make()->label(__('Tambah item'))->visible(fn (): bool => $this->canChange())
                    ->using(fn (array $data): Model => self::runInModal(fn (): Model => app(SavePlanItem::class)->execute(auth()->user(), $this->plan(), $data))),
                $this->importAction(),
                Action::make('template')->label(__('Unduh template Excel'))->color('gray')->icon(Heroicon::OutlinedArrowDownTray)->visible(fn (): bool => $this->canChange())
                    ->action(fn (): StreamedResponse => self::download(app(PlanItemSheet::class)->template(), 'template-rencana.xlsx')),
            ])
            ->recordActions([
                EditAction::make()->visible(fn (): bool => $this->canChange())
                    ->using(fn (ProcurementPlanItem $record, array $data): Model => self::runInModal(fn (): Model => app(SavePlanItem::class)->execute(auth()->user(), $this->plan(), $data, $record))),
                DeleteAction::make()->visible(fn (): bool => $this->canChange())
                    ->using(function (ProcurementPlanItem $record): bool {
                        self::runInModal(fn () => app(DeletePlanItem::class)->execute(auth()->user(), $this->plan(), $record));

                        return true;
                    }),
            ])
            ->emptyStateHeading(__('Belum ada item'))
            ->emptyStateDescription(__('Tambahkan satu per satu atau impor dari Excel.'));
    }

    public static function download(string $path, string $name): StreamedResponse
    {
        return response()->streamDownload(function () use ($path): void {
            readfile($path);
            @unlink($path);
        }, $name, ['Content-Type' => FileType::Xlsx->mime()]);
    }

    private function importAction(): Action
    {
        return Action::make('import')->label(__('Impor Excel'))->color('gray')->icon(Heroicon::OutlinedArrowUpTray)->visible(fn (): bool => $this->canChange())
            ->modalDescription(__('Baris yang benar langsung masuk. Baris yang salah dilaporkan beserta alasannya. Maksimal :max baris.', ['max' => PlanItemSheet::MAX_ROWS]))
            ->schema([
                FileUpload::make('file')->label(__('Berkas Excel'))->required()->storeFiles(false)
                    ->acceptedFileTypes([FileType::Xlsx->mime()])->maxSize(app(Settings::class)->integer('files.max_upload_mb') * 1024),
            ])
            ->action(function (array $data): void {
                /** @var ImportBatch $batch */
                $batch = self::runInModal(fn () => app(ImportPlanItems::class)->execute(auth()->user(), $this->plan(), $data['file']));
                $this->dispatch('plan-imported');

                Notification::make()->title(__(':success baris masuk, :failed baris gagal', ['success' => $batch->success, 'failed' => $batch->failed]))
                    ->body($batch->failed === 0 ? null : __('Buka tab "Riwayat impor" untuk melihat dan mengunduh baris yang gagal.'))
                    ->status($batch->failed === 0 ? 'success' : 'warning')->persistent()->send();
            });
    }

    private function plan(): ProcurementPlan
    {
        /** @var ProcurementPlan */
        return $this->getOwnerRecord();
    }

    private function canChange(): bool
    {
        return Gate::allows('update', $this->plan());
    }
}
