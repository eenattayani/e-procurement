<?php

namespace App\Filament\Vendor\Resources\Contracts\Pages;

use App\Filament\Vendor\Resources\Contracts\ContractResource;
use Filament\Resources\Pages\ListRecords;

class ListContracts extends ListRecords
{
    protected static string $resource = ContractResource::class;
}
