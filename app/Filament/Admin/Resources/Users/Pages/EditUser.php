<?php

namespace App\Filament\Admin\Resources\Users\Pages;

use App\Domain\Administration\Actions\SaveUser;
use App\Domain\Administration\Models\User;
use App\Filament\Admin\Resources\Users\UserResource;
use App\Filament\Concerns\RunsActions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditUser extends EditRecord
{
    use RunsActions;

    protected static string $resource = UserResource::class;

    /** @param User $record */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return $this->runAction(fn (): Model => app(SaveUser::class)->execute(auth()->user(), $data, $record));
    }
}
