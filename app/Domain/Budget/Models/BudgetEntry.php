<?php

namespace App\Domain\Budget\Models;

use App\Domain\Administration\Models\User;
use App\Domain\Budget\Enums\BudgetEntryType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Sumber kebenaran saldo anggaran. Hanya dapat ditambah; koreksi memakai mutasi pembalik.
 *
 * @property int $id
 * @property int $budget_id
 * @property BudgetEntryType $type
 * @property string $delta_allocated
 * @property string $delta_reserved
 * @property string $delta_committed
 * @property string $delta_realized
 * @property string $source_type
 * @property int $source_id
 * @property int|null $source_line_id
 * @property string $idempotency_key
 * @property string|null $reason
 * @property int|null $causer_id
 * @property Carbon $created_at
 */
class BudgetEntry extends Model
{
    public const null UPDATED_AT = null;

    protected $guarded = ['*'];

    protected static function booted(): void
    {
        $refuse = static fn (): never => throw new LogicException('Mutasi anggaran hanya dapat ditambah.');

        static::updating($refuse);
        static::deleting($refuse);
    }

    protected function casts(): array
    {
        return [
            'type' => BudgetEntryType::class, 'delta_allocated' => 'decimal:2', 'delta_reserved' => 'decimal:2',
            'delta_committed' => 'decimal:2', 'delta_realized' => 'decimal:2', 'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Budget, $this> */
    public function budget(): BelongsTo
    {
        return $this->belongsTo(Budget::class);
    }

    /** @return MorphTo<Model, $this> */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function causer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'causer_id');
    }
}
