<?php

namespace App\Domain\Evaluation\Models;

use App\Domain\Sourcing\Models\SourcingParticipant;
use App\Support\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $criterion_id
 * @property int $participant_id
 * @property int $member_id
 * @property string|null $score 0 sampai 100, untuk kriteria teknis
 * @property bool|null $passed Untuk kriteria administrasi
 * @property string|null $note
 * @property Carbon|null $locked_at
 */
class EvaluationScore extends Model
{
    use Auditable;

    protected $fillable = ['criterion_id', 'participant_id', 'score', 'passed', 'note'];

    protected $attributes = ['score' => null, 'passed' => null, 'note' => null, 'locked_at' => null];

    protected function casts(): array
    {
        return ['score' => 'decimal:4', 'passed' => 'boolean', 'locked_at' => 'datetime'];
    }

    /** @return BelongsTo<EvaluationCriterion, $this> */
    public function criterion(): BelongsTo
    {
        return $this->belongsTo(EvaluationCriterion::class, 'criterion_id');
    }

    /** @return BelongsTo<SourcingParticipant, $this> */
    public function participant(): BelongsTo
    {
        return $this->belongsTo(SourcingParticipant::class, 'participant_id');
    }

    /** @return BelongsTo<CommitteeMember, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(CommitteeMember::class, 'member_id');
    }

    protected function auditedAttributes(): array
    {
        return ['criterion_id', 'participant_id', 'member_id', 'score', 'passed', 'note'];
    }
}
