<?php

namespace App\Filament\Admin\Resources\ProcurementPlans;

use App\Domain\Planning\Enums\PlanStatus;
use App\Domain\Planning\Models\ProcurementPlan;
use App\Filament\Admin\Approvals\ApprovalSections;
use App\Filament\Admin\NavigationGroup;
use App\Filament\Admin\Resources\Budgets\BudgetResource;
use App\Filament\Admin\Resources\ProcurementPlans\Pages\CreateProcurementPlan;
use App\Filament\Admin\Resources\ProcurementPlans\Pages\EditProcurementPlan;
use App\Filament\Admin\Resources\ProcurementPlans\Pages\ListProcurementPlans;
use App\Filament\Admin\Resources\ProcurementPlans\Pages\ViewProcurementPlan;
use App\Filament\Admin\Resources\ProcurementPlans\RelationManagers\ImportsRelationManager;
use App\Filament\Admin\Resources\ProcurementPlans\RelationManagers\PlanItemsRelationManager;
use App\Filament\Shared\Display;
use App\Support\Modules\BelongsToModule;
use App\Support\Modules\Module;
use App\Support\Settings\Settings;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class ProcurementPlanResource extends Resource
{
    use BelongsToModule;

    protected static ?string $model = ProcurementPlan::class;

    protected static ?string $slug = 'plans';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Budgeting;

    protected static ?int $navigationSort = 1;

    protected static bool $isGloballySearchable = false;

    protected static ?string $recordTitleAttribute = 'number';

    public static function getModule(): Module
    {
        return Module::Planning;
    }

    public static function getModelLabel(): string
    {
        return __('rencana pengadaan');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Rencana pengadaan');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make()->schema([
                Select::make('fiscal_year')->label(__('Tahun'))->options(BudgetResource::years())->required()->visibleOn('create')
                    ->default(now(app(Settings::class)->timezone())->year)
                    ->helperText(__('Rencana dibuat untuk divisi Anda. Item ditambahkan setelah rencana disimpan.')),
                Textarea::make('notes')->label(__('Catatan'))->rows(3)->maxLength(5000),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        /** @var ProcurementPlan $plan */
        $plan = $schema->getRecord();

        return $schema->columns(1)->components([
            Section::make(__('Ringkasan'))->columns(['default' => 1, 'sm' => 2, 'lg' => 4])->schema([
                TextEntry::make('number')->label(__('Nomor')),
                Display::badgeEntry('status'),
                TextEntry::make('division.name')->label(__('Divisi')),
                TextEntry::make('fiscal_year')->label(__('Tahun')),
                TextEntry::make('revision')->label(__('Revisi')),
                TextEntry::make('total')->label(__('Total estimasi'))->state(fn (ProcurementPlan $record): string => $record->total()->format()),
                TextEntry::make('creator.name')->label(__('Penyusun')),
                TextEntry::make('activated_at')->label(__('Berlaku sejak'))->dateTime('d/m/Y H:i')->placeholder('-'),
                TextEntry::make('revision_reason')->label(__('Alasan revisi'))->placeholder('-')->columnSpan(['sm' => 2])->visible($plan->revision_reason !== null),
                TextEntry::make('notes')->label(__('Catatan'))->placeholder('-')->columnSpanFull(),
                TextEntry::make('siblings')->label(__('Revisi lain'))->listWithLineBreaks()->placeholder(__('Tidak ada'))->columnSpanFull()
                    ->state(fn (ProcurementPlan $record): array => ProcurementPlan::query()
                        ->where(['division_id' => $record->division_id, 'fiscal_year' => $record->fiscal_year])->whereKeyNot($record->id)->orderByDesc('revision')->get()
                        ->map(fn (ProcurementPlan $other): string => __('Revisi :revision (:number): :status', ['revision' => $other->revision, 'number' => (string) $other->number, 'status' => $other->status->label()]))->all()),
            ]),
            ApprovalSections::steps($plan)->collapsible(),
            ApprovalSections::timeline($plan, ['plan', 'approval'])->collapsed(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->scopes(['visibleTo' => [auth()->user()]])->with(['division', 'creator'])->withSum('items', 'estimated_amount')->withCount('items'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label(__('Nomor'))->searchable()->sortable(),
                TextColumn::make('fiscal_year')->label(__('Tahun'))->sortable(),
                TextColumn::make('division.name')->label(__('Divisi')),
                TextColumn::make('revision')->label(__('Revisi'))->alignCenter(),
                TextColumn::make('items_count')->label(__('Item'))->alignCenter(),
                Display::moneyColumn('items_sum_estimated_amount', __('Total estimasi')),
                Display::badgeColumn('status'),
                TextColumn::make('creator.name')->label(__('Penyusun')),
            ])
            ->filters([
                SelectFilter::make('fiscal_year')->label(__('Tahun'))->options(BudgetResource::years()),
                SelectFilter::make('division_id')->label(__('Divisi'))->relationship('division', 'name')->searchable()->preload(),
                SelectFilter::make('status')->label(__('Status'))->multiple()->options(PlanStatus::options()),
            ])
            ->recordActions([ViewAction::make()])
            ->emptyStateHeading(__('Belum ada rencana'))
            ->emptyStateDescription(__('Susun kebutuhan pengadaan divisi untuk satu tahun, lalu ajukan ke kepala divisi.'));
    }

    public static function getRelations(): array
    {
        return [PlanItemsRelationManager::class, ImportsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProcurementPlans::route('/'), 'create' => CreateProcurementPlan::route('/create'),
            'view' => ViewProcurementPlan::route('/{record}'), 'edit' => EditProcurementPlan::route('/{record}/edit'),
        ];
    }
}
