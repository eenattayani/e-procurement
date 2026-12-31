<?php

namespace App\Domain\Contract\Models;

use App\Domain\Administration\Models\User;
use App\Support\Audit\Auditable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $contract_id
 * @property int $sequence
 * @property string $description
 * @property CarbonImmutable|null $due_at
 * @property Carbon|null $completed_at
 * @property int|null $completed_by
 * @property string|null $note
 */
class ContractObligation extends Model
{
    use Auditable;

    protected $fillable = ['sequence', 'description', 'due_at'];

    protected $attributes = ['due_at' => null, 'completed_at' => null, 'completed_by' => null, 'note' => null];

    protected function casts(): array
    {
        return ['sequence' => 'integer', 'due_at' => 'immutable_date:Y-m-d', 'completed_at' => 'datetime'];
    }

    /** @return BelongsTo<Contract, $this> */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    /** @return BelongsTo<User, $this> */
    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function isOverdue(): bool
    {
        return $this->completed_at === null && $this->due_at !== null && $this->due_at->toDateString() < Contract::today();
    }

    protected function auditedAttributes(): array
    {
        return ['contract_id', ...$this->fillable, 'completed_at', 'note'];
    }
}
