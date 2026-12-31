<?php

namespace App\Domain\Performance\Models;

use App\Domain\Performance\Enums\CriterionSource;
use App\Support\Audit\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Kriteria yang tidak dipakai lagi dinonaktifkan, bukan dihapus.
 *
 * @property int $id
 * @property string $name
 * @property string $weight
 * @property CriterionSource $source
 * @property bool $is_active
 * @property int $sequence
 */
class PerformanceCriterion extends Model
{
    use Auditable;

    protected $table = 'performance_criteria';

    protected $fillable = ['name', 'weight', 'source', 'is_active', 'sequence'];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['weight' => 'decimal:4', 'source' => CriterionSource::class, 'is_active' => 'boolean', 'sequence' => 'integer'];
    }

    /** @param Builder<self> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true)->orderBy('sequence');
    }

    protected function auditedAttributes(): array
    {
        return ['name', 'weight', 'source', 'is_active'];
    }
}
