<?php

namespace App\Filament\Admin\Resources\Sourcing;

use App\Domain\Sourcing\Models\SourcingPackage;
use App\Filament\Admin\Resources\Sourcing\Pages\ListPackages;
use App\Filament\Admin\Resources\Sourcing\Pages\ViewPackage;
use Filament\Resources\Resource;

class SourcingResource extends Resource
{
    protected static ?string $model = SourcingPackage::class;

    protected static ?string $slug = 'sourcing';

    public static function getPages(): array
    {
        return ['index' => ListPackages::route('/'), 'view' => ViewPackage::route('/{record}')];
    }
}
