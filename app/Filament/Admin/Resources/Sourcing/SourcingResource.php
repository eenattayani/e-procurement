<?php

namespace App\Filament\Admin\Resources\Sourcing;

use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Enums\SourcingType;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Filament\Admin\NavigationGroup;
use App\Filament\Admin\Resources\Sourcing\Pages\CreatePackage;
use App\Filament\Admin\Resources\Sourcing\Pages\EditPackage;
use App\Filament\Admin\Resources\Sourcing\Pages\EvaluatePackage;
use App\Filament\Admin\Resources\Sourcing\Pages\ListPackages;
use App\Filament\Admin\Resources\Sourcing\Pages\ViewPackage;
use App\Filament\Admin\Resources\Sourcing\RelationManagers\AttachmentsRelationManager;
use App\Filament\Admin\Resources\Sourcing\RelationManagers\ClarificationsRelationManager;
use App\Filament\Admin\Resources\Sourcing\RelationManagers\QuestionsRelationManager;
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

class SourcingResource extends Resource
{
    protected static ?string $model = SourcingPackage::class;

    protected static ?string $slug = 'sourcing';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelopeOpen;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Procurement;

    protected static ?int $navigationSort = 3;

    protected static bool $isGloballySearchable = false;

    protected static ?string $recordTitleAttribute = 'number';

    /** Tender memakai halaman yang sama lewat TenderResource. */
    public static function packageType(): SourcingType
    {
        return SourcingType::Rfq;
    }

    public static function getModelLabel(): string
    {
        return static::packageType()->label();
    }

    public static function getPluralModelLabel(): string
    {
        return static::packageType()->label();
    }

    /** @return Builder<SourcingPackage> */
    public static function getEloquentQuery(): Builder
    {
        return SourcingPackage::query()->where('type', static::packageType());
    }

    public static function form(Schema $schema): Schema
    {
        return PackageForm::configure($schema, static::packageType());
    }

    public static function infolist(Schema $schema): Schema
    {
        return PackageInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return $table
            // Paket lain yang boleh dibaca penyetuju dibuka dari kotak masuk.
            ->modifyQueryUsing(fn (Builder $query) => $query->scopes(['visibleTo' => [auth()->user()]])->with('creator')->withCount(['participants', 'items']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label(__('Nomor'))->searchable()->sortable(),
                TextColumn::make('title')->label(__('Judul'))->searchable()->wrap()->extraCellAttributes(['style' => 'min-width: 14rem']),
                TextColumn::make('items_count')->label(__('Item'))->alignEnd(),
                TextColumn::make('participants_count')->label(static::packageType() === SourcingType::Tender ? __('Peserta') : __('Vendor diundang'))->alignEnd(),
                TextColumn::make('submission_deadline')->label(__('Batas penawaran'))->dateTime('d/m/Y H:i')->sortable()->placeholder(__('Belum diisi')),
                TextColumn::make('creator.name')->label(__('Petugas')),
                Display::badgeColumn('status'),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('Status'))->multiple()->options(SourcingStatus::options(static::packageType())),
                TernaryFilter::make('mine')->label(__('Milik saya'))->queries(
                    true: fn (Builder $query) => $query->where('created_by', auth()->id()),
                    false: fn (Builder $query) => $query->where('created_by', '!=', auth()->id()),
                ),
                TernaryFilter::make('assigned')->label(static::packageType() === SourcingType::Tender ? __('Saya panitia') : __('Saya evaluator'))->queries(
                    true: fn (Builder $query) => $query->whereHas('members', fn (Builder $members) => $members->where('user_id', auth()->id())),
                    false: fn (Builder $query) => $query->whereDoesntHave('members', fn (Builder $members) => $members->where('user_id', auth()->id())),
                ),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()])
            ->emptyStateHeading(__('Belum ada :type', ['type' => static::packageType()->label()]))
            ->emptyStateDescription(__('Buat :type dari item PR yang sudah disetujui.', ['type' => static::packageType()->label()]));
    }

    public static function getRelations(): array
    {
        return [QuestionsRelationManager::class, ClarificationsRelationManager::class, AttachmentsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPackages::route('/'), 'create' => CreatePackage::route('/create'), 'view' => ViewPackage::route('/{record}'),
            'edit' => EditPackage::route('/{record}/edit'), 'evaluate' => EvaluatePackage::route('/{record}/evaluate'),
        ];
    }
}
