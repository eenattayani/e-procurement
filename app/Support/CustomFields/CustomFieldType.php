<?php

namespace App\Support\CustomFields;

enum CustomFieldType: string
{
    case Text = 'text';
    case Number = 'number';
    case Date = 'date';
    case Select = 'select';
    case Checkbox = 'checkbox';

    public function label(): string
    {
        return match ($this) {
            self::Text => __('Teks'),
            self::Number => __('Angka'),
            self::Date => __('Tanggal'),
            self::Select => __('Pilihan'),
            self::Checkbox => __('Centang'),
        };
    }

    public function column(): string
    {
        return match ($this) {
            self::Text, self::Select => 'value_text',
            self::Number => 'value_number',
            self::Date => 'value_date',
            self::Checkbox => 'value_boolean',
        };
    }
}
