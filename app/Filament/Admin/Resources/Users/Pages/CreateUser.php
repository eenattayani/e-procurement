<?php

namespace App\Filament\Admin\Resources\Users\Pages;

use App\Domain\Administration\Actions\SaveUser;
use App\Filament\Admin\Resources\Users\UserResource;
use App\Filament\Concerns\RunsActions;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateUser extends CreateRecord
{
    use RunsActions;

    protected static string $resource = UserResource::class;

    protected static bool $canCreateAnother = false;

    protected function handleRecordCreation(array $data): Model
    {
        return $this->runAction(fn (): Model => app(SaveUser::class)->execute(auth()->user(), $data));
    }
}
