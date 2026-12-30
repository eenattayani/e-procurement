<?php

namespace App\Domain\Tendering\Models;

use App\Domain\Administration\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $opening_id
 * @property int $user_id
 * @property Carbon $confirmed_at
 * @property string|null $ip_address
 */
class BidOpeningConfirmation extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['confirmed_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
