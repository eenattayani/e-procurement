<?php

namespace App\Domain\Sourcing\Models;

use App\Domain\Master\Models\Category;
use App\Domain\Master\Models\Unit;
use App\Support\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu baris yang ditawar vendor. Sumbernya satu atau beberapa item PR.
 *
 * @property int $id
 * @property int $package_id
 * @property int $sequence
 * @property int|null $item_id
 * @property int $category_id
 * @property string $description
 * @property string|null $specification
 * @property int $unit_id
 * @property string $quantity
 */
class SourcingItem extends Model
{
    use Auditable;

    protected $fillable = ['sequence', 'item_id', 'category_id', 'description', 'specification', 'unit_id', 'quantity'];

    protected function casts(): array
    {
        return ['sequence' => 'integer', 'quantity' => 'decimal:4'];
    }

    /** @return BelongsTo<SourcingPackage, $this> */
    public function package(): BelongsTo
    {
        return $this->belongsTo(SourcingPackage::class, 'package_id');
    }

    /** @return HasMany<SourcingItemSource, $this> */
    public function sources(): HasMany
    {
        return $this->hasMany(SourcingItemSource::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    protected function auditedAttributes(): array
    {
        return ['package_id', 'description', 'unit_id', 'quantity'];
    }
}
