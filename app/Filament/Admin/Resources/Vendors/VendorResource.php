<?php

namespace App\Filament\Admin\Resources\Vendors;

use App\Domain\Vendor\Enums\ReviewStatus;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorDocument;
use App\Domain\Vendor\VendorEligibility;
use App\Filament\Admin\NavigationGroup;
use App\Filament\Admin\Resources\Vendors\Pages\CreateVendor;
use App\Filament\Admin\Resources\Vendors\Pages\EditVendor;
use App\Filament\Admin\Resources\Vendors\Pages\ListVendors;
use App\Filament\Admin\Resources\Vendors\Pages\ViewVendor;
use App\Filament\Admin\Resources\Vendors\RelationManagers\BlacklistsRelationManager;
use App\Filament\Admin\Resources\Vendors\RelationManagers\ContractsRelationManager;
use App\Filament\Admin\Resources\Vendors\RelationManagers\EvaluationsRelationManager;
use App\Filament\Admin\Resources\Vendors\RelationManagers\InvoicesRelationManager;
use App\Filament\Admin\Resources\Vendors\RelationManagers\ParticipationsRelationManager;
use App\Filament\Admin\Resources\Vendors\RelationManagers\PurchaseOrdersRelationManager;
use App\Filament\Shared\Vendors\RelationManagers\AccountsRelationManager;
use App\Filament\Shared\Vendors\RelationManagers\BankAccountsRelationManager;
use App\Filament\Shared\Vendors\RelationManagers\ContactsRelationManager;
use App\Filament\Shared\Vendors\RelationManagers\DocumentsRelationManager;
use App\Filament\Shared\Vendors\VendorForm;
use App\Filament\Shared\Vendors\VendorInfolist;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;
use UnitEnum;

class VendorResource extends Resource
{
    protected static ?string $model = Vendor::class;

    protected static ?string $slug = 'vendors';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Vendors;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getModelLabel(): string
    {
        return __('vendor');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Vendor');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components(VendorForm::components());
    }

    public static function infolist(Schema $schema): Schema
    {
        return VendorInfolist::configure($schema, forVendor: false);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('categories')->withCount([
                'documents as pending_documents_count' => fn (Builder $documents) => $documents->where('status', ReviewStatus::Pending),
            ]))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label(__('Nomor'))->searchable()->sortable(),
                TextColumn::make('name')->label(__('Nama'))->searchable()->sortable()->wrap()->extraCellAttributes(['style' => 'min-width: 14rem']),
                TextColumn::make('categories.name')->label(__('Bidang usaha'))->badge()->color('gray')->limitList(2)->placeholder('-'),
                TextColumn::make('city')->label(__('Kota'))->placeholder('-'),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (VendorStatus $state): string => $state->label())->color(fn (VendorStatus $state): string => $state->color()),
                TextColumn::make('is_avl')->label('AVL')->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? __('Ya') : __('Tidak'))->color(fn (bool $state): string => $state ? 'success' : 'gray'),
                TextColumn::make('pending_documents_count')->label(__('Dokumen perlu diperiksa'))->alignCenter()
                    ->state(fn (Vendor $record): int => $record->status->acceptsReview() ? (int) $record->getAttribute('pending_documents_count') : 0),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('Status'))->multiple()
                    ->options(array_column(array_map(fn (VendorStatus $status): array => [$status->value, $status->label()], VendorStatus::cases()), 1, 0)),
                SelectFilter::make('categories')->label(__('Bidang usaha'))->relationship('categories', 'name')->searchable()->preload(),
                TernaryFilter::make('is_avl')->label('AVL'),
                Filter::make('eligible')->label(__('Layak diundang'))
                    ->query(fn (Builder $query): Builder => app(VendorEligibility::class)->apply($query)),
                Filter::make('expiring')->label(__('Dokumen berakhir dalam 60 hari atau sudah lewat'))
                    ->query(fn (Builder $query): Builder => $query->whereHas('documents', fn (Builder $documents) => $documents
                        ->where('status', ReviewStatus::Verified)
                        ->where('expires_at', '<=', Date::parse(VendorDocument::today())->addDays(60)->toDateString()))),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()])
            ->emptyStateHeading(__('Belum ada vendor'))
            ->emptyStateDescription(__('Vendor dapat mendaftar sendiri lewat portal atau ditambahkan petugas.'));
    }

    public static function getRelations(): array
    {
        return [
            DocumentsRelationManager::class,
            BankAccountsRelationManager::class,
            ContactsRelationManager::class,
            AccountsRelationManager::class,
            BlacklistsRelationManager::class,
            ParticipationsRelationManager::class,
            ContractsRelationManager::class,
            PurchaseOrdersRelationManager::class,
            InvoicesRelationManager::class,
            EvaluationsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVendors::route('/'),
            'create' => CreateVendor::route('/create'),
            'view' => ViewVendor::route('/{record}'),
            'edit' => EditVendor::route('/{record}/edit'),
        ];
    }
}
