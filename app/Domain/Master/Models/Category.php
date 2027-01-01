<?php

namespace App\Domain\Master\Models;

use App\Domain\Master\Enums\ItemType;
use App\Support\Audit\Auditable;
use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int|null $parent_id
 * @property string $code
 * @property string $name
 * @property ItemType $type
 * @property bool $is_active
 */
class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use Auditable, HasFactory;

    protected $fillable = ['parent_id', 'code', 'name', 'type', 'is_active'];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['type' => ItemType::class, 'is_active' => 'boolean'];
    }

    /** @return list<int> Kategori ini beserta seluruh turunannya */
    public static function withDescendants(int $id): array
    {
        $parents = self::query()->toBase()->pluck('parent_id', 'id');
        $ids = [$id];

        for ($index = 0; $index < count($ids); $index++) {
            foreach ($parents->filter(fn (mixed $parent): bool => (int) $parent === $ids[$index])->keys() as $child) {
                if (! in_array((int) $child, $ids, true)) {
                    $ids[] = (int) $child;
                }
            }
        }

        return $ids;
    }

    /** @return BelongsTo<self, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<self, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /** @return HasMany<Item, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
    }

    protected static function newFactory(): CategoryFactory
    {
        return CategoryFactory::new();
    }

    protected function auditedAttributes(): array
    {
        return $this->fillable;
    }
}
