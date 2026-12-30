<?php

namespace App\Domain\Evaluation\Models;

use App\Domain\Sourcing\Models\SourcingItem;
use App\Domain\Sourcing\Models\SourcingParticipant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Hasil perhitungan terakhir. Ditulis hanya oleh RefreshEvaluationResults.
 *
 * @property int $id
 * @property int $package_id
 * @property int $participant_id
 * @property int|null $sourcing_item_id Kosong untuk hasil seluruh paket
 * @property bool $administrative_passed
 * @property string|null $technical_score
 * @property bool $technical_passed
 * @property string|null $price
 * @property string|null $price_score
 * @property string|null $final_score
 * @property int|null $rank Kosong bila gugur
 */
class EvaluationResult extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'administrative_passed' => 'boolean', 'technical_score' => 'decimal:4', 'technical_passed' => 'boolean',
            'price' => 'decimal:2', 'price_score' => 'decimal:4', 'final_score' => 'decimal:4', 'rank' => 'integer',
        ];
    }

    /** @return BelongsTo<SourcingParticipant, $this> */
    public function participant(): BelongsTo
    {
        return $this->belongsTo(SourcingParticipant::class, 'participant_id');
    }

    /** @return BelongsTo<SourcingItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(SourcingItem::class, 'sourcing_item_id');
    }
}
