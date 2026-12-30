<?php

namespace App\Support\CustomFields;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property CustomFieldDefinition $definition
 */
class CustomFieldValue extends Model
{
    protected $fillable = ['definition_id', 'entity_type', 'entity_id', 'value_text', 'value_number', 'value_date', 'value_boolean'];

    protected function casts(): array
    {
        return ['value_number' => 'decimal:4', 'value_date' => 'date:Y-m-d', 'value_boolean' => 'boolean'];
    }

    /** @return BelongsTo<CustomFieldDefinition, $this> */
    public function definition(): BelongsTo
    {
        return $this->belongsTo(CustomFieldDefinition::class, 'definition_id');
    }

    /** Nilai dalam bentuk yang sama dengan masukan formulir. */
    public function value(): string|bool|null
    {
        $value = $this->getAttribute($this->definition->type->column());

        return match ($this->definition->type) {
            CustomFieldType::Date => $value?->format('Y-m-d'),
            CustomFieldType::Checkbox => $value,
            default => $value === null ? null : (string) $value,
        };
    }
}
