<?php

namespace App\Domain\Evaluation\Models;

use App\Domain\Administration\Models\User;
use App\Domain\Evaluation\Enums\CommitteeRole;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Support\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Evaluator paket. Hanya dapat menilai setelah menyatakan bebas konflik kepentingan (PRD 2).
 *
 * @property int $id
 * @property int $package_id
 * @property int $user_id
 * @property CommitteeRole $role
 * @property Carbon|null $conflict_declared_at
 * @property bool|null $has_conflict
 * @property string|null $conflict_note
 */
class CommitteeMember extends Model
{
    use Auditable;

    protected $fillable = ['user_id', 'role'];

    protected $attributes = ['role' => 'member', 'conflict_declared_at' => null, 'has_conflict' => null, 'conflict_note' => null];

    protected function casts(): array
    {
        return ['role' => CommitteeRole::class, 'conflict_declared_at' => 'datetime', 'has_conflict' => 'boolean'];
    }

    /** @return BelongsTo<SourcingPackage, $this> */
    public function package(): BelongsTo
    {
        return $this->belongsTo(SourcingPackage::class, 'package_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<EvaluationScore, $this> */
    public function scores(): HasMany
    {
        return $this->hasMany(EvaluationScore::class, 'member_id');
    }

    public function isCleared(): bool
    {
        return $this->conflict_declared_at !== null && $this->has_conflict === false;
    }

    public function declarationLabel(): string
    {
        return match ($this->has_conflict) {
            null => __('Belum menyatakan'),
            false => __('Bebas konflik'),
            true => __('Ada konflik'),
        };
    }

    protected function auditedAttributes(): array
    {
        return ['package_id', 'user_id', 'role'];
    }
}
