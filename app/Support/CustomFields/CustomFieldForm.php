<?php

namespace App\Support\CustomFields;

use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;

/** Komponen formulir Filament untuk field tambahan. Validasi akhir tetap di SaveCustomFieldValues. */
final class CustomFieldForm
{
    /** @return list<Field> */
    public static function components(CustomFieldEntity $entity): array
    {
        return CustomFieldDefinition::query()->activeFor($entity)->get()
            ->map(function (CustomFieldDefinition $field): Field {
                $name = "custom_fields.{$field->key}";

                $component = match ($field->type) {
                    CustomFieldType::Text => TextInput::make($name)->maxLength(2000),
                    CustomFieldType::Number => TextInput::make($name)->numeric(),
                    CustomFieldType::Date => DatePicker::make($name)->displayFormat('d/m/Y')->native(false),
                    CustomFieldType::Select => Select::make($name)->options(array_combine($field->options ?? [], $field->options ?? [])),
                    CustomFieldType::Checkbox => Checkbox::make($name),
                };

                return $component->label($field->label)->required($field->is_required);
            })
            ->values()
            ->all();
    }
}
