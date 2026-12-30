<?php

namespace App\Domain\Administration\Models;

use App\Support\Audit\Auditable;
use Database\Factories\DivisionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property int|null $head_user_id
 * @property bool $is_active
 */
class Division extends Model
{
    /** @use HasFactory<DivisionFactory> */
    use Auditable, HasFactory;

    protected $fillable = ['code', 'name', 'head_user_id', 'is_active'];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function head(): BelongsTo
    {
        return $this->belongsTo(User::class, 'head_user_id');
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    protected static function newFactory(): DivisionFactory
    {
        return DivisionFactory::new();
    }

    protected function auditedAttributes(): array
    {
        return ['code', 'name', 'head_user_id', 'is_active'];
    }
}
