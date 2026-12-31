<?php

namespace App\Domain\Performance\Models;

use App\Domain\Performance\Enums\CriterionSource;
use App\Support\Money\Quantity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $evaluation_id
 * @property int $criterion_id
 * @property string $name
 * @property string $weight
 * @property CriterionSource $source
 * @property int $sequence
 * @property string|null $suggested_score
 * @property string|null $suggestion_basis
 * @property string|null $score
 * @property string|null $note
 */
class VendorEvaluationScore extends Model
{
    protected $guarded = ['*'];

    protected $attributes = ['suggested_score' => null, 'suggestion_basis' => null, 'score' => null, 'note' => null];

    protected function casts(): array
    {
        return ['weight' => 'decimal:4', 'source' => CriterionSource::class, 'sequence' => 'integer', 'suggested_score' => 'decimal:4', 'score' => 'decimal:4'];
    }

    /** @return BelongsTo<VendorEvaluation, $this> */
    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(VendorEvaluation::class, 'evaluation_id');
    }

    public function followsSuggestion(): bool
    {
        return $this->suggested_score === null || ($this->score !== null && Quantity::compare($this->score, $this->suggested_score) === 0);
    }

    /** Sumbangan ke nilai akhir. */
    public function weighted(): ?string
    {
        return $this->score === null ? null : Quantity::percentage($this->score, $this->weight);
    }
}
