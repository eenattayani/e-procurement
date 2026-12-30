<?php

namespace App\Domain\Master\Models;

use App\Support\Audit\Auditable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Hari libur di luar Sabtu dan Minggu (K-15).
 *
 * @property int $id
 * @property CarbonImmutable $date
 * @property string $name
 */
class Holiday extends Model
{
    use Auditable;

    protected $fillable = ['date', 'name'];

    protected function casts(): array
    {
        return ['date' => 'immutable_date:Y-m-d'];
    }

    protected function auditedAttributes(): array
    {
        return $this->fillable;
    }
}
