<?php

namespace App\Domain\Evaluation\Models;

use App\Domain\Sourcing\Models\SourcingItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $award_id
 * @property int $sourcing_item_id
 * @property string $quantity
 * @property string $unit_price
 * @property string $discount
 * @property string $total
 * @property int $rank
 */
class AwardItem extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'unit_price' => 'decimal:2', 'discount' => 'decimal:2', 'total' => 'decimal:2', 'rank' => 'integer'];
    }

    /** @return BelongsTo<Award, $this> */
    public function award(): BelongsTo
    {
        return $this->belongsTo(Award::class);
    }

    /** @return BelongsTo<SourcingItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(SourcingItem::class, 'sourcing_item_id');
    }
}
