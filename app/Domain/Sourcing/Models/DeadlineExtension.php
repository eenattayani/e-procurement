<?php

namespace App\Domain\Sourcing\Models;

use App\Domain\Administration\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $package_id
 * @property Carbon $old_deadline
 * @property Carbon $new_deadline
 * @property string $reason
 * @property int $extended_by
 */
class DeadlineExtension extends Model
{
    protected $fillable = ['old_deadline', 'new_deadline', 'reason'];

    protected function casts(): array
    {
        return ['old_deadline' => 'datetime', 'new_deadline' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function extender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'extended_by');
    }
}
