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

/** RFQ dan tender yang mengundang vendor ini, dan tender terbuka di bidang usahanya. Paket lain menghasilkan 404, sehingga keberadaannya tidak dapat ditebak. */
class OpportunityResource extends Resource
{
    protected static ?string $model = SourcingPackage::class;

    protected static ?string $slug = 'opportunities';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelopeOpen;

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'number';

    public static function getModelLabel(): string
    {
        return __('peluang');
    }

    public static function getPluralModelLabel(): string
    {
        return __('RFQ dan tender');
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
                TextColumn::make('type')->label(__('Jenis'))->formatStateUsing(fn (SourcingPackage $record): string => $record->isTender() ? __('Tender :access', ['access' => mb_strtolower($record->access->label())]) : $record->type->label()),
                TextColumn::make('submission_deadline')->label(__('Batas penawaran'))->dateTime('d/m/Y H:i')->sortable(),
                Display::badgeColumn('status')->state(fn (SourcingPackage $record) => $record->vendorStatus()),
            ])
            // Query di atas sudah memakai aturan akses yang sama dengan Policy, jadi hak setiap baris tidak ditanyakan lagi. Halaman detail tetap memeriksanya.
            ->recordUrl(fn (SourcingPackage $record): string => self::getUrl('view', ['record' => $record]))
            ->recordActions([ViewAction::make()->authorize(true)])
            ->emptyStateHeading(__('Belum ada RFQ atau tender'))
            ->emptyStateDescription(__('Undangan dan tender terbuka tampil untuk vendor aktif sesuai bidang usahanya.'));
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
