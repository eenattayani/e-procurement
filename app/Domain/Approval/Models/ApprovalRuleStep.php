<?php

namespace App\Domain\Approval\Models;

use App\Domain\Approval\Enums\ApproverType;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $sequence
 * @property ApproverType $approver_type
 * @property int|null $role_id
 * @property int|null $user_id
 * @property int|null $sla_days Null berarti memakai pengaturan umum
 */
class ApprovalRuleStep extends Model
{
    use DefinesApprover;

    protected $fillable = ['sequence', 'approver_type', 'role_id', 'user_id', 'sla_days'];

    protected $attributes = ['role_id' => null, 'user_id' => null, 'sla_days' => null];

    protected function casts(): array
    {
        return ['approver_type' => ApproverType::class, 'sequence' => 'integer', 'sla_days' => 'integer'];
    }
}
