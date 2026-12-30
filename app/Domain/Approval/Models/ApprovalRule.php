<?php

namespace App\Domain\Approval\Models;

use App\Domain\Administration\Models\Division;
use App\Domain\Approval\Enums\ApprovalDocumentType;
use App\Support\Audit\Auditable;
use App\Support\Money\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu baris matriks approval. Berlaku untuk min < nominal <= max.
 *
 * @property int $id
 * @property ApprovalDocumentType $document_type
 * @property string $name
 * @property int|null $division_id
 * @property string $min_amount
 * @property string|null $max_amount
 * @property bool $is_active
 */
class ApprovalRule extends Model
{
    use Auditable;

    protected $fillable = ['document_type', 'name', 'division_id', 'min_amount', 'max_amount', 'is_active'];

    protected $attributes = ['is_active' => true, 'min_amount' => '0', 'division_id' => null, 'max_amount' => null];

    protected function casts(): array
    {
        return ['document_type' => ApprovalDocumentType::class, 'min_amount' => 'decimal:2', 'max_amount' => 'decimal:2', 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<Division, $this> */
    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    /** @return HasMany<ApprovalRuleStep, $this> */
    public function steps(): HasMany
    {
        return $this->hasMany(ApprovalRuleStep::class, 'rule_id')->with(['role', 'user'])->orderBy('sequence');
    }

    /** @param Builder<self> $query */
    public function scopeCovering(Builder $query, Money $amount): void
    {
        $query->where(fn (Builder $q) => $q->where('min_amount', '<', $amount->amount)->orWhere('min_amount', 0))
            ->where(fn (Builder $q) => $q->whereNull('max_amount')->orWhere('max_amount', '>=', $amount->amount));
    }

    public function rangeLabel(): string
    {
        $min = Money::of($this->min_amount);
        $isFromZero = $min->equals(Money::zero());

        return match (true) {
            ! $this->document_type->hasAmount() => __('Semua'),
            $this->max_amount === null => $isFromZero ? __('Semua nominal') : __('Di atas :min', ['min' => $min->format()]),
            $isFromZero => __('Sampai :max', ['max' => Money::of($this->max_amount)->format()]),
            default => __('Di atas :min sampai :max', ['min' => $min->format(), 'max' => Money::of($this->max_amount)->format()]),
        };
    }

    protected function auditedAttributes(): array
    {
        return $this->fillable;
    }
}
