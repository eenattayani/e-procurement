<?php

namespace App\Filament\Admin\Resources\CustomFields\Pages;

use App\Filament\Admin\Resources\CustomFields\CustomFieldResource;
use App\Filament\Concerns\RunsActions;
use App\Support\CustomFields\CustomFieldDefinition;
use App\Support\CustomFields\SaveCustomFieldDefinition;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditCustomField extends EditRecord
{
    use RunsActions;

    protected static string $resource = CustomFieldResource::class;

    /** @param CustomFieldDefinition $record */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return $this->runAction(fn (): Model => app(SaveCustomFieldDefinition::class)->execute(auth()->user(), $data, $record));
    }
}
