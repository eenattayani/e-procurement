<?php

namespace App\Filament\Vendor\Resources\Opportunities;

use App\Domain\Sourcing\Models\SourcingPackage;
use App\Filament\Shared\Display;
use App\Filament\Vendor\Resources\Opportunities\Pages\ListOpportunities;
use App\Filament\Vendor\Resources\Opportunities\Pages\PrepareBid;
use App\Filament\Vendor\Resources\Opportunities\Pages\ViewOpportunity;
use App\Filament\Vendor\Resources\Opportunities\RelationManagers\ClarificationsRelationManager;
use App\Filament\Vendor\Resources\Opportunities\RelationManagers\QuestionsRelationManager;
use App\Filament\Vendor\VendorAccount;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** RFQ yang mengundang vendor ini. RFQ lain menghasilkan 404, sehingga keberadaannya tidak dapat ditebak. */
class OpportunityResource extends Resource
{
    protected static ?string $model = SourcingPackage::class;

    protected static ?string $slug = 'opportunities';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelopeOpen;

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'number';

    public static function getModelLabel(): string
    {
        return __('undangan RFQ');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Undangan RFQ');
    }

    public static function canAccess(): bool
    {
        return VendorAccount::find() !== null;
    }

    /** @return Builder<SourcingPackage> */
    public static function getEloquentQuery(): Builder
    {
        return SourcingPackage::query()->scopes(['forVendor' => [VendorAccount::current()]]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return OpportunityInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label(__('Nomor'))->searchable(),
                TextColumn::make('title')->label(__('Judul'))->searchable()->wrap()->extraCellAttributes(['style' => 'min-width: 14rem']),
                TextColumn::make('submission_deadline')->label(__('Batas penawaran'))->dateTime('d/m/Y H:i')->sortable(),
                Display::badgeColumn('status')->state(fn (SourcingPackage $record) => $record->vendorStatus()),
            ])
            ->recordActions([ViewAction::make()])
            ->emptyStateHeading(__('Belum ada undangan'))
            ->emptyStateDescription(__('Undangan dikirim ke vendor aktif sesuai bidang usahanya.'));
    }

    public static function getRelations(): array
    {
        return [QuestionsRelationManager::class, ClarificationsRelationManager::class];
    }

    public static function getPages(): array
    {
        return ['index' => ListOpportunities::route('/'), 'view' => ViewOpportunity::route('/{record}'), 'bid' => PrepareBid::route('/{record}/bid')];
    }
}
