<?php

namespace App\Filament\Vendor\Resources\Opportunities;

use App\Domain\Sourcing\Models\SourcingPackage;
use App\Filament\Vendor\Resources\Opportunities\Pages\ListOpportunities;
use App\Filament\Vendor\Resources\Opportunities\Pages\ViewOpportunity;
use Filament\Resources\Resource;

class OpportunityResource extends Resource
{
    protected static ?string $model = SourcingPackage::class;

    protected static ?string $slug = 'opportunities';

    public static function getPages(): array
    {
        return ['index' => ListOpportunities::route('/'), 'view' => ViewOpportunity::route('/{record}')];
    }
}
