<?php

namespace App\Domain\Integration\Models;

use App\Domain\Integration\Enums\ApiScope;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Yang tersimpan hanya hash token. Isinya ditampilkan sekali saat dibuat.
 *
 * @property int $id
 * @property string $tokenable_type
 * @property int $tokenable_id
 * @property string $name
 * @property list<string> $abilities
 * @property Carbon|null $last_used_at
 * @property Carbon|null $expires_at
 */
class ApiToken extends PersonalAccessToken
{
    protected $table = 'personal_access_tokens';

    /** @return list<string> */
    public function scopeLabels(): array
    {
        return array_map(fn (string $scope): string => ApiScope::tryFrom($scope)?->label() ?? $scope, $this->abilities);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
