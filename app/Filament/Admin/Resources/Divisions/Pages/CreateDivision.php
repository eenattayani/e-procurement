<?php

namespace App\Filament\Admin\Resources\Divisions\Pages;

use App\Domain\Administration\Actions\SaveDivision;
use App\Filament\Admin\Resources\Divisions\DivisionResource;
use App\Filament\Concerns\RunsActions;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateDivision extends CreateRecord
{
    use RunsActions;

    protected static string $resource = DivisionResource::class;

    protected static bool $canCreateAnother = false;

    protected function handleRecordCreation(array $data): Model
    {
        return $this->runAction(fn (): Model => app(SaveDivision::class)->execute(auth()->user(), $data));
    }
}
