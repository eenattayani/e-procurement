<?php

namespace App\Support\CustomFields;

use App\Support\Audit\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\Rule;

/**
 * @property int $id
 * @property CustomFieldEntity $entity
 * @property string $key
 * @property string $label
 * @property CustomFieldType $type
 * @property list<string>|null $options
 * @property bool $is_required
 * @property bool $show_in_export
 * @property int $sort
 * @property bool $is_active
 */
class CustomFieldDefinition extends Model
{
    use Auditable;

    protected $fillable = ['entity', 'key', 'label', 'type', 'options', 'is_required', 'show_in_export', 'sort', 'is_active'];

    protected function casts(): array
    {
        return [
            'entity' => CustomFieldEntity::class,
            'type' => CustomFieldType::class,
            'options' => 'array',
            'is_required' => 'boolean',
            'show_in_export' => 'boolean',
            'is_active' => 'boolean',
            'sort' => 'integer',
        ];
    }

    /** @return HasMany<CustomFieldValue, $this> */
    public function values(): HasMany
    {
        return $this->hasMany(CustomFieldValue::class, 'definition_id');
    }

    /** @param Builder<self> $query */
    public function scopeActiveFor(Builder $query, CustomFieldEntity $entity): void
    {
        $query->where('entity', $entity)->where('is_active', true)->orderBy('sort')->orderBy('id');
    }

    /** @return list<mixed> */
    public function rules(): array
    {
        if ($this->type === CustomFieldType::Checkbox) {
            return $this->is_required ? ['accepted'] : ['nullable', 'boolean'];
        }

        return [
            $this->is_required ? 'required' : 'nullable',
            ...match ($this->type) {
                CustomFieldType::Text => ['string', 'max:2000'],
                CustomFieldType::Number => ['numeric', 'decimal:0,4', 'between:-99999999999999,99999999999999'],
                CustomFieldType::Date => ['date_format:Y-m-d'],
                CustomFieldType::Select => [Rule::in($this->options ?? [])],
            },
        ];
    }

    protected function auditedAttributes(): array
    {
        return ['entity', 'key', 'label', 'type', 'options', 'is_required', 'show_in_export', 'sort', 'is_active'];
    }
}
