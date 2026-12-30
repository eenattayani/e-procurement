<?php

namespace App\Filament\Admin\Resources\Requisitions;

use App\Domain\Requisition\Enums\ProcurementMethod;
use App\Domain\Requisition\Enums\RequisitionPriority;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Filament\Admin\NavigationGroup;
use App\Filament\Admin\Resources\Requisitions\Pages\CreateRequisition;
use App\Filament\Admin\Resources\Requisitions\Pages\EditRequisition;
use App\Filament\Admin\Resources\Requisitions\Pages\ListRequisitions;
use App\Filament\Admin\Resources\Requisitions\Pages\ViewRequisition;
use App\Filament\Admin\Resources\Requisitions\RelationManagers\AttachmentsRelationManager;
use App\Filament\Admin\Resources\Requisitions\RelationManagers\DirectQuotesRelationManager;
use App\Filament\Admin\Resources\Requisitions\RelationManagers\MethodChangesRelationManager;
use App\Filament\Shared\Display;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class RequisitionResource extends Resource
{
    protected static ?string $model = PurchaseRequisition::class;

    protected static ?string $slug = 'requisitions';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Procurement;

    protected static ?int $navigationSort = 2;

    protected static bool $isGloballySearchable = false;

    protected static ?string $recordTitleAttribute = 'number';

    public static function getModelLabel(): string
    {
        return __('PR');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Purchase Requisition');
    }

    public static function form(Schema $schema): Schema
    {
        return RequisitionForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return RequisitionInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return $table
            // Daftar dibatasi ke divisi. PR lain yang boleh dibaca penyetuju dibuka dari kotak masuk.
            ->modifyQueryUsing(fn (Builder $query) => $query->where(fn (Builder $own) => $own->whereIn('division_id', PurchaseRequisition::divisionsVisibleTo(auth()->user()))->orWhere('requester_id', auth()->id()))->with(['division', 'requester']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label(__('Nomor'))->searchable()->sortable(),
                TextColumn::make('title')->label(__('Judul'))->searchable()->wrap()->extraCellAttributes(['style' => 'min-width: 14rem'])
                    ->description(fn (PurchaseRequisition $record): ?string => $record->is_unplanned ? __('Di luar rencana') : null),
                TextColumn::make('division.name')->label(__('Divisi')),
                TextColumn::make('requester.name')->label(__('Pemohon')),
                Display::moneyColumn('estimated_total', __('Estimasi'))->sortable(),
                Display::badgeColumn('priority', __('Prioritas')),
                TextColumn::make('needed_at')->label(__('Dibutuhkan'))->date('d/m/Y', 'UTC')->sortable()->placeholder('-'),
                TextColumn::make('method')->label(__('Metode'))->placeholder('-')->formatStateUsing(fn (ProcurementMethod $state): string => $state->label()),
                Display::badgeColumn('status'),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('Status'))->multiple()->options(RequisitionStatus::options()),
                SelectFilter::make('priority')->label(__('Prioritas'))->options(RequisitionPriority::options()),
                SelectFilter::make('division_id')->label(__('Divisi'))->relationship('division', 'name')->searchable()->preload(),
                TernaryFilter::make('is_unplanned')->label(__('Di luar rencana')),
                TernaryFilter::make('mine')->label(__('Milik saya'))->queries(
                    true: fn (Builder $query) => $query->where('requester_id', auth()->id()),
                    false: fn (Builder $query) => $query->where('requester_id', '!=', auth()->id()),
                ),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()])
            ->emptyStateHeading(__('Belum ada PR'))
            ->emptyStateDescription(__('Buat PR untuk meminta barang atau jasa bagi divisi Anda.'));
    }

    public static function getRelations(): array
    {
        return [DirectQuotesRelationManager::class, AttachmentsRelationManager::class, MethodChangesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRequisitions::route('/'), 'create' => CreateRequisition::route('/create'),
            'view' => ViewRequisition::route('/{record}'), 'edit' => EditRequisition::route('/{record}/edit'),
        ];
    }
}
