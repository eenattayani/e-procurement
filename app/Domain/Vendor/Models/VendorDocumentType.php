<?php

namespace App\Domain\Vendor\Models;

use App\Support\Audit\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property bool $is_required
 * @property bool $has_expiry
 * @property bool $is_active
 */
class VendorDocumentType extends Model
{
    use Auditable;

    protected $fillable = ['code', 'name', 'is_required', 'has_expiry', 'is_active'];

    protected $attributes = ['is_required' => false, 'has_expiry' => false, 'is_active' => true];

    protected function casts(): array
    {
        return ['is_required' => 'boolean', 'has_expiry' => 'boolean', 'is_active' => 'boolean'];
    }

    /** @return HasMany<VendorDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(VendorDocument::class, 'type_id');
    }

    /** @param Builder<self> $query */
    public function scopeMandatory(Builder $query): void
    {
        $query->where('is_active', true)->where('is_required', true)->orderBy('id');
    }

    protected function auditedAttributes(): array
    {
        return $this->fillable;
    }
}
