<?php

namespace App\Domain\Contract\Models;

use App\Domain\Contract\Enums\TermStatus;
use App\Support\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $contract_id
 * @property int $sequence
 * @property string $name
 * @property string $percentage
 * @property string $amount
 * @property TermStatus $status
 */
class ContractTerm extends Model
{
    use Auditable;

    protected $fillable = ['sequence', 'name', 'percentage'];

    protected function casts(): array
    {
        return ['sequence' => 'integer', 'percentage' => 'decimal:4', 'amount' => 'decimal:2', 'status' => TermStatus::class];
    }

    /** @return BelongsTo<Contract, $this> */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    protected function auditedAttributes(): array
    {
        return ['contract_id', ...$this->fillable, 'amount', 'status'];
    }
}
