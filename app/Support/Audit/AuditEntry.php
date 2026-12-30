<?php

namespace App\Support\Audit;

use App\Domain\Administration\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use Spatie\Activitylog\Models\Activity;

/**
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property int|null $on_behalf_of_id
 */
class AuditEntry extends Activity
{
    /** @return BelongsTo<User, $this> Pemberi delegasi, bila keputusan dibuat atas namanya */
    public function onBehalfOf(): BelongsTo
    {
        return $this->belongsTo(User::class, 'on_behalf_of_id');
    }

    protected static function booted(): void
    {
        $refuse = static fn (): never => throw new LogicException('Audit trail hanya dapat ditambah.');

        static::updating($refuse);
        static::deleting($refuse);
    }
}
