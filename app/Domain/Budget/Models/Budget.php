<?php

namespace App\Domain\Budget\Models;

use App\Domain\Administration\Concerns\BelongsToDivision;
use App\Domain\Administration\Enums\Permission;
use App\Domain\Master\Models\Category;
use App\Support\Audit\Auditable;
use App\Support\Money\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Keempat saldo hanya berubah lewat BudgetLedger.
 *
 * @property int $id
 * @property int $fiscal_year
 * @property int $division_id
 * @property int|null $category_id Null berarti berlaku untuk semua kategori
 * @property string $code
 * @property string $name
 * @property string $funding_source
 * @property string $allocated
 * @property string $reserved
 * @property string $committed
 * @property string $realized
 * @property bool $is_active
 */
class Budget extends Model
{
    use Auditable, BelongsToDivision;

    public const array BALANCES = ['allocated', 'reserved', 'committed', 'realized'];

    protected $fillable = ['fiscal_year', 'division_id', 'category_id', 'code', 'name', 'funding_source', 'is_active'];

    protected $attributes = ['allocated' => '0', 'reserved' => '0', 'committed' => '0', 'realized' => '0', 'is_active' => true, 'category_id' => null];

    protected function casts(): array
    {
        return [
            'fiscal_year' => 'integer', 'allocated' => 'decimal:2', 'reserved' => 'decimal:2',
            'committed' => 'decimal:2', 'realized' => 'decimal:2', 'is_active' => 'boolean',
        ];
    }

    public static function viewAllPermission(): Permission
    {
        return Permission::BudgetsViewAll;
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return HasMany<BudgetEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(BudgetEntry::class);
    }

    public function used(): Money
    {
        return Money::of($this->reserved)->add(Money::of($this->committed))->add(Money::of($this->realized));
    }

    /** Dapat bernilai negatif bila kelebihan anggaran disetujui Finance. */
    public function available(): Money
    {
        return Money::of($this->allocated)->subtract($this->used());
    }

    /** Anggaran tanpa kategori menampung semua kategori. */
    public function covers(int $categoryId): bool
    {
        return $this->category_id === null || $this->category_id === $categoryId;
    }

    protected function auditedAttributes(): array
    {
        return $this->fillable;
    }
}
