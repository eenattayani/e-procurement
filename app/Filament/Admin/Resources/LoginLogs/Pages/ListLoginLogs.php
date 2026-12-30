<?php

namespace App\Filament\Admin\Resources\LoginLogs\Pages;

use App\Filament\Admin\Resources\LoginLogs\LoginLogResource;
use Filament\Resources\Pages\ListRecords;

class ListLoginLogs extends ListRecords
{
    protected static string $resource = LoginLogResource::class;
}
