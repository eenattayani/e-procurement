<?php

namespace App\Domain\Vendor\Models;

use App\Domain\Contract\Models\Contract;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Master\Models\Category;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Performance\Models\VendorEvaluation;
use App\Domain\Sourcing\Models\SourcingParticipant;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Support\Audit\Auditable;
use App\Support\CustomFields\AcceptsCustomFields;
use App\Support\CustomFields\CustomFieldEntity;
use App\Support\CustomFields\HasCustomFields;
use Database\Factories\VendorFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * Status, AVL, dan data pengajuan hanya berubah lewat Action.
 *
 * @property int $id
 * @property string|null $number
 * @property string $name
 * @property string|null $npwp
 * @property string|null $nib
 * @property string|null $address
 * @property string|null $city
 * @property string|null $province
 * @property string|null $postal_code
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $website
 * @property VendorStatus $status
 * @property bool $is_avl
 * @property Carbon|null $avl_since
 * @property string|null $revision_note
 * @property Carbon|null $submitted_at
 * @property string|null $submitted_by_type
 * @property int|null $submitted_by_id
 * @property Carbon|null $activated_at
 */
class Vendor extends Model implements AcceptsCustomFields, BelongsToVendor
{
    /** @use HasFactory<VendorFactory> */
    use Auditable, HasCustomFields, HasFactory;

    protected $fillable = ['name', 'npwp', 'nib', 'address', 'city', 'province', 'postal_code', 'phone', 'email', 'website'];

    protected $attributes = ['is_avl' => false];

    protected function casts(): array
    {
        return [
            'status' => VendorStatus::class,
            'is_avl' => 'boolean',
            'avl_since' => 'datetime',
            'submitted_at' => 'datetime',
            'activated_at' => 'datetime',
        ];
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

    /** @return HasMany<VendorContact, $this> */
    public function contacts(): HasMany
    {
        return $this->hasMany(VendorContact::class);
    }

    /** @return HasMany<VendorBankAccount, $this> */
    public function bankAccounts(): HasMany
    {
        return $this->hasMany(VendorBankAccount::class);
    }

    /** @return HasMany<VendorDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(VendorDocument::class);
    }

    /** @return HasMany<VendorBlacklist, $this> */
    public function blacklists(): HasMany
    {
        return $this->hasMany(VendorBlacklist::class);
    }

    /** @return HasMany<PurchaseOrder, $this> */
    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    /** @return HasMany<Contract, $this> */
    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class);
    }

    /** @return HasMany<Invoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /** @return HasMany<SourcingParticipant, $this> */
    public function participations(): HasMany
    {
        return $this->hasMany(SourcingParticipant::class);
    }

    /** @return HasMany<VendorEvaluation, $this> */
    public function evaluations(): HasMany
    {
        return $this->hasMany(VendorEvaluation::class);
    }

    /** @return BelongsToMany<Category, $this> */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class);
    }

    /** @return MorphTo<Model, $this> */
    public function submittedBy(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'submitted_by_type', 'submitted_by_id');
    }

    public function ownerVendorId(): int
    {
        return $this->id;
    }

    protected static function newFactory(): VendorFactory
    {
        return VendorFactory::new();
    }

    protected function auditedAttributes(): array
    {
        return [...$this->fillable, 'number', 'status', 'is_avl'];
    }
}
