<?php

namespace App\Filament\Admin\Resources\ApprovalDelegations\Pages;

use App\Filament\Admin\Resources\ApprovalDelegations\ApprovalDelegationResource;
use Filament\Resources\Pages\ManageRecords;

class ManageApprovalDelegations extends ManageRecords
{
    protected static string $resource = ApprovalDelegationResource::class;

    protected function getHeaderActions(): array
    {
        return [ApprovalDelegationResource::createAction()];
    }
}
