<?php

namespace App\Filament\Admin\Resources\Roles\Pages;

use App\Domain\Administration\Actions\SaveRole;
use App\Filament\Admin\Resources\Roles\RoleResource;
use App\Filament\Concerns\RunsActions;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateRole extends CreateRecord
{
    use RunsActions;

    protected static string $resource = RoleResource::class;

    protected static bool $canCreateAnother = false;

    protected function handleRecordCreation(array $data): Model
    {
        return $this->runAction(fn (): Model => app(SaveRole::class)->execute(auth()->user(), $data));
    }
}
