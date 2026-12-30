<?php

namespace App\Domain\Tendering\Models;

use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Tendering\Enums\ScheduleStage;
use App\Support\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $package_id
 * @property ScheduleStage $stage
 * @property Carbon $scheduled_at
 * @property string|null $place
 */
class TenderSchedule extends Model
{
    use Auditable;

    protected $fillable = ['stage', 'scheduled_at', 'place'];

    protected $attributes = ['place' => null];

    protected function casts(): array
    {
        return ['stage' => ScheduleStage::class, 'scheduled_at' => 'datetime'];
    }

    /** @return BelongsTo<SourcingPackage, $this> */
    public function package(): BelongsTo
    {
        return $this->belongsTo(SourcingPackage::class, 'package_id');
    }

    protected function auditedAttributes(): array
    {
        return ['package_id', ...$this->fillable];
    }
}
