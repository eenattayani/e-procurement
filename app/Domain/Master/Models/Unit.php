<?php

namespace App\Domain\Master\Models;

use App\Support\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property int $decimal_places
 * @property bool $is_active
 */
class Unit extends Model
{
    use Auditable;

    protected $fillable = ['code', 'name', 'decimal_places', 'is_active'];

    protected $attributes = ['is_active' => true, 'decimal_places' => 0];

    protected function casts(): array
    {
        return ['decimal_places' => 'integer', 'is_active' => 'boolean'];
    }

    /** @return HasMany<Item, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
    }

    protected function auditedAttributes(): array
    {
        return $this->fillable;
    }
}
