<?php

namespace App\Filament\Admin\Resources\AuditEntries\Pages;

use App\Filament\Admin\Resources\AuditEntries\AuditEntryResource;
use Filament\Resources\Pages\ListRecords;

class ListAuditEntries extends ListRecords
{
    protected static string $resource = AuditEntryResource::class;
}
