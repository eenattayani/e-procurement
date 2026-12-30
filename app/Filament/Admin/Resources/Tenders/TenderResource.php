<?php

namespace App\Filament\Admin\Resources\Tenders;

use App\Domain\Sourcing\Enums\SourcingType;
use App\Filament\Admin\Resources\Sourcing\SourcingResource;
use App\Filament\Admin\Resources\Tenders\Pages\CreateTender;
use App\Filament\Admin\Resources\Tenders\Pages\EditTender;
use App\Filament\Admin\Resources\Tenders\Pages\EvaluateTender;
use App\Filament\Admin\Resources\Tenders\Pages\ListTenders;
use App\Filament\Admin\Resources\Tenders\Pages\ViewTender;
use App\Filament\Admin\Resources\Tenders\RelationManagers\AddendaRelationManager;
use App\Filament\Admin\Resources\Tenders\RelationManagers\GuaranteesRelationManager;
use App\Filament\Admin\Resources\Tenders\RelationManagers\ObjectionsRelationManager;
use App\Support\Modules\BelongsToModule;
use App\Support\Modules\Module;
use BackedEnum;
use Filament\Support\Icons\Heroicon;

/** Halaman tender. Bagian yang sama dengan RFQ diwarisi dari SourcingResource. */
class TenderResource extends SourcingResource
{
    use BelongsToModule;

    protected static ?string $slug = 'tenders';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTrophy;

    protected static ?int $navigationSort = 4;

    public static function getModule(): Module
    {
        return Module::Tendering;
    }

    public static function packageType(): SourcingType
    {
        return SourcingType::Tender;
    }

    public static function getRelations(): array
    {
        return [AddendaRelationManager::class, ObjectionsRelationManager::class, GuaranteesRelationManager::class, ...parent::getRelations()];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTenders::route('/'), 'create' => CreateTender::route('/create'), 'view' => ViewTender::route('/{record}'),
            'edit' => EditTender::route('/{record}/edit'), 'evaluate' => EvaluateTender::route('/{record}/evaluate'),
        ];
    }
}
