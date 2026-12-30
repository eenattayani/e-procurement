<?php

namespace App\Support\Settings;

enum SettingType: string
{
    case String = 'string';
    case Text = 'text';
    case Integer = 'integer';
    /** Nominal rupiah, disimpan sebagai teks desimal. */
    case Money = 'money';
    case Boolean = 'boolean';
    case Color = 'color';
    case Select = 'select';
    case MultiSelect = 'multi_select';
    /** Berisi UUID PrivateFile. */
    case Image = 'image';
    /** Dienkripsi, tidak pernah ditampilkan, diekspor, atau diaudit isinya. */
    case Secret = 'secret';
}
