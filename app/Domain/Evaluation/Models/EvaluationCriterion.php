<?php

namespace App\Domain\Evaluation\Models;

use App\Domain\Evaluation\Enums\CriterionStage;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Support\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $package_id
 * @property int $sequence
 * @property CriterionStage $stage
 * @property string $name
 * @property string|null $weight Hanya untuk kriteria teknis
 */
class EvaluationCriterion extends Model
{
    use Auditable;

    protected $table = 'evaluation_criteria';

    protected $fillable = ['sequence', 'stage', 'name', 'weight'];

    protected $attributes = ['weight' => null];

    protected function casts(): array
    {
        return ['sequence' => 'integer', 'stage' => CriterionStage::class, 'weight' => 'decimal:4'];
    }

    /** @return BelongsTo<SourcingPackage, $this> */
    public function package(): BelongsTo
    {
        return $this->belongsTo(SourcingPackage::class, 'package_id');
    }

    protected function auditedAttributes(): array
    {
        return ['package_id', 'stage', 'name', 'weight'];
    }
}
