<?php

namespace App\Filament\Admin\Resources\CustomFields\Pages;

use App\Filament\Admin\Resources\CustomFields\CustomFieldResource;
use App\Filament\Concerns\RunsActions;
use App\Support\CustomFields\SaveCustomFieldDefinition;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateCustomField extends CreateRecord
{
    use RunsActions;

    protected static string $resource = CustomFieldResource::class;

    protected static bool $canCreateAnother = false;

    protected function handleRecordCreation(array $data): Model
    {
        return $this->runAction(fn (): Model => app(SaveCustomFieldDefinition::class)->execute(auth()->user(), $data));
    }
}
