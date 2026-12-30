<?php

namespace App\Support\Settings;

enum SettingType: string
{
    case String = 'string';
    case Text = 'text';
    case Integer = 'integer';
    case Boolean = 'boolean';
    case Color = 'color';
    case Select = 'select';
    case MultiSelect = 'multi_select';
    /** Berisi UUID PrivateFile. */
    case Image = 'image';
    /** Dienkripsi, tidak pernah ditampilkan, diekspor, atau diaudit isinya. */
    case Secret = 'secret';
}
