<?php

namespace App\Domain\Administration\Models;

use App\Domain\Administration\Enums\RoleName;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * @property int $id
 * @property string $name
 * @property string $label
 * @property bool $is_system
 */
class Role extends SpatieRole
{
    protected $fillable = ['name', 'guard_name', 'label'];

    protected $attributes = ['guard_name' => 'web', 'is_system' => false];

    protected function casts(): array
    {
        return ['is_system' => 'boolean'];
    }

    public function isSuperAdmin(): bool
    {
        return $this->name === RoleName::SuperAdmin->value;
    }
}
