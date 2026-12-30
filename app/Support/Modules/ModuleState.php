<?php

namespace App\Support\Modules;

use App\Support\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property Module $module
 * @property bool $is_enabled
 */
class ModuleState extends Model
{
    use Auditable;

    protected $fillable = ['module', 'is_enabled', 'changed_by'];

    protected function casts(): array
    {
        return ['module' => Module::class, 'is_enabled' => 'boolean'];
    }

    protected function auditedAttributes(): array
    {
        return ['module', 'is_enabled'];
    }
}
