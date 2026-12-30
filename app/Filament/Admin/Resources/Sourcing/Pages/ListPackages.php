<?php

namespace App\Filament\Admin\Resources\Sourcing\Pages;

use App\Filament\Admin\Resources\Sourcing\SourcingResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPackages extends ListRecords
{
    protected static string $resource = SourcingResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
