<?php

namespace App\Support\Audit;

use LogicException;
use Spatie\Activitylog\Models\Activity;

/**
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property int|null $on_behalf_of_id
 */
class AuditEntry extends Activity
{
    protected static function booted(): void
    {
        $refuse = static fn (): never => throw new LogicException('Audit trail hanya dapat ditambah.');

        static::updating($refuse);
        static::deleting($refuse);
    }
}
