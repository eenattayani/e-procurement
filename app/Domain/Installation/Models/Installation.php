<?php

namespace App\Domain\Installation\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Satu baris yang menandai instalasi selesai. Selama baris ini ada, wizard tidak dapat dibuka lagi.
 *
 * @property int $id
 * @property string $version Versi produk yang terakhir dipasang
 * @property Carbon $completed_at
 */
class Installation extends Model
{
    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['completed_at' => 'datetime'];
    }
}
