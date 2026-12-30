<?php

namespace App\Support\CustomFields;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** @phpstan-require-extends Model */
trait HasCustomFields
{
    abstract public static function customFieldEntity(): CustomFieldEntity;

    /** @return MorphMany<CustomFieldValue, $this> */
    public function customFieldValues(): MorphMany
    {
        return $this->morphMany(CustomFieldValue::class, 'entity');
    }

    /** @return array<string, string|bool|null> */
    public function customFields(): array
    {
        return $this->customFieldValues()->with('definition')->get()
            ->mapWithKeys(fn (CustomFieldValue $value): array => [$value->definition->key => $value->value()])
            ->all();
    }
}
