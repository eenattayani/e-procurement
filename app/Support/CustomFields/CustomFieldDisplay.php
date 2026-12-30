<?php

namespace App\Support\CustomFields;

use Filament\Infolists\Components\TextEntry;
use Illuminate\Support\Facades\Date;

/** Field tambahan di halaman detail. */
final class CustomFieldDisplay
{
    /** @return list<TextEntry> */
    public static function entries(AcceptsCustomFields $record): array
    {
        $values = $record->customFields();

        return CustomFieldDefinition::query()->activeFor($record::customFieldEntity())->get()
            ->map(function (CustomFieldDefinition $field) use ($values): TextEntry {
                $value = $values[$field->key] ?? null;

                return TextEntry::make("custom_{$field->key}")->label($field->label)->placeholder('-')->state(match (true) {
                    blank($value) => null,
                    $field->type === CustomFieldType::Checkbox => $value === true ? __('Ya') : __('Tidak'),
                    $field->type === CustomFieldType::Date => Date::parse((string) $value)->format('d/m/Y'),
                    default => (string) $value,
                });
            })
            ->values()->all();
    }
}
