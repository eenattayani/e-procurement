<?php

namespace App\Domain\Vendor\Models;

use App\Domain\Vendor\Enums\VendorStatus;
use App\Support\Audit\Auditable;
use App\Support\CustomFields\AcceptsCustomFields;
use App\Support\CustomFields\CustomFieldEntity;
use App\Support\CustomFields\HasCustomFields;
use Database\Factories\VendorFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Data dasar vendor. Profil dan legalitas ditambahkan di Fase 1.
 *
 * @property int $id
 * @property string $name
 * @property VendorStatus $status
 */
class Vendor extends Model implements AcceptsCustomFields
{
    /** @use HasFactory<VendorFactory> */
    use Auditable, HasCustomFields, HasFactory;

    protected $fillable = ['name'];

    protected function casts(): array
    {
        return ['status' => VendorStatus::class];
    }

    public static function customFieldEntity(): CustomFieldEntity
    {
        return CustomFieldEntity::Vendor;
    }

    /** @return HasMany<VendorUser, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(VendorUser::class);
    }

    protected static function newFactory(): VendorFactory
    {
        return VendorFactory::new();
    }

    protected function auditedAttributes(): array
    {
        return ['name', 'status'];
    }
}
