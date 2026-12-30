<?php

namespace App\Filament\Admin\Resources\NumberFormats\Pages;

use App\Filament\Admin\Resources\NumberFormats\NumberFormatResource;
use App\Filament\Concerns\RunsActions;
use App\Support\Numbering\DocumentNumberFormat;
use App\Support\Numbering\SaveNumberFormat;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditNumberFormat extends EditRecord
{
    use RunsActions;

    protected static string $resource = NumberFormatResource::class;

    /** @param DocumentNumberFormat $record */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return $this->runAction(fn (): Model => app(SaveNumberFormat::class)->execute(auth()->user(), $record, $data));
    }
}
