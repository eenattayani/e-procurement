<?php

namespace App\Domain\Planning\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $row_number Nomor baris di Excel
 * @property array<string, string> $payload
 * @property list<string> $errors
 */
class ImportFailure extends Model
{
    public $timestamps = false;

    protected $fillable = ['row_number', 'payload', 'errors'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'errors' => 'array'];
    }
}
