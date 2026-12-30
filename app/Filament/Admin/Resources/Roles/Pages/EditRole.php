<?php

namespace App\Filament\Admin\Resources\Roles\Pages;

use App\Domain\Administration\Actions\SaveRole;
use App\Domain\Administration\Models\Role;
use App\Filament\Admin\Resources\Roles\RoleResource;
use App\Filament\Concerns\RunsActions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditRole extends EditRecord
{
    use RunsActions;

    protected static string $resource = RoleResource::class;

    /** @param Role $record */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return $this->runAction(fn (): Model => app(SaveRole::class)->execute(auth()->user(), $data, $record));
    }
}
