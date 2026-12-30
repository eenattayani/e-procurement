<?php

namespace App\Domain\Master\Models;

use App\Domain\Master\Enums\ItemType;
use App\Support\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property int $category_id
 * @property int $unit_id
 * @property ItemType $type
 * @property string|null $specification
 * @property string|null $reference_price
 * @property bool $is_active
 */
class Item extends Model
{
    use Auditable;

    /** Jenis mengikuti kategori dan diisi SaveItem. */
    protected $fillable = ['code', 'name', 'category_id', 'unit_id', 'specification', 'reference_price', 'is_active'];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['type' => ItemType::class, 'reference_price' => 'decimal:2', 'is_active' => 'boolean'];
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
        return [...$this->fillable, 'type'];
    }
}
