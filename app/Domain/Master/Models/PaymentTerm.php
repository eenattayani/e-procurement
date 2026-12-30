<?php

namespace App\Domain\Master\Models;

use App\Support\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property int $due_days
 * @property bool $is_active
 */
class PaymentTerm extends Model
{
    use Auditable;

    protected $fillable = ['code', 'name', 'due_days', 'is_active'];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['due_days' => 'integer', 'is_active' => 'boolean'];
    }

    protected function auditedAttributes(): array
    {
        return $this->fillable;
    }
}
