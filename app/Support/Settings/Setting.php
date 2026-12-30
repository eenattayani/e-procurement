<?php

namespace App\Support\Settings;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $key
 * @property mixed $value
 * @property bool $is_encrypted
 */
class Setting extends Model
{
    protected $fillable = ['key', 'value', 'is_encrypted', 'updated_by'];

    protected function casts(): array
    {
        return ['value' => 'json', 'is_encrypted' => 'boolean'];
    }
}
