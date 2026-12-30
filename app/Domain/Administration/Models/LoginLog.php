<?php

namespace App\Domain\Administration\Models;

use App\Domain\Administration\Enums\LoginResult;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * @property string $guard
 * @property string|null $email
 * @property LoginResult $result
 * @property Carbon $occurred_at
 */
class LoginLog extends Model
{
    public $timestamps = false;

    protected $fillable = ['guard', 'email', 'result', 'ip_address', 'user_agent', 'occurred_at'];

    protected function casts(): array
    {
        return ['result' => LoginResult::class, 'occurred_at' => 'datetime'];
    }

    /** @return MorphTo<Model, $this> */
    public function authenticatable(): MorphTo
    {
        return $this->morphTo();
    }
}
