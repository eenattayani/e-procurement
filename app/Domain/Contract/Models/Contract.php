<?php

namespace App\Domain\Contract\Models;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\Enums\ApprovalDocumentType;
use App\Domain\Approval\Models\Approvable;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Approval\Models\HasApprovals;
use App\Domain\Approval\Models\ProvidesApprovalFiles;
use App\Domain\Contract\Actions\ActivateContract;
use App\Domain\Contract\Actions\ReturnContract;
use App\Domain\Contract\Enums\AmendmentStatus;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Evaluation\Models\Award;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Tendering\Models\Guarantee;
use App\Domain\Vendor\Models\BelongsToVendor;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Audit\Auditable;
use App\Support\CustomFields\AcceptsCustomFields;
use App\Support\CustomFields\CustomFieldEntity;
use App\Support\CustomFields\HasCustomFields;
use App\Support\Files\PrivateFile;
use App\Support\Money\Money;
use App\Support\Money\Quantity;
use App\Support\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Payung bagi satu atau beberapa PO (K-04). Status, nilai berjalan, dan termin hanya berubah lewat Action.
 *
 * @property int $id
 * @property string|null $number
 * @property string $title
 * @property int $vendor_id
 * @property int|null $award_id
 * @property string $value Nilai awal, termasuk pajak
 * @property string $current_value Sudah memuat addendum yang disetujui
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property string|null $description
 * @property ContractStatus $status
 * @property Carbon|null $activated_at
 * @property Carbon|null $closed_at
 * @property string|null $close_reason
 * @property int $created_by
 * @property int $lock_version
 */
class Contract extends Model implements AcceptsCustomFields, Approvable, BelongsToVendor, ProvidesApprovalFiles
{
    use Auditable, HasApprovals, HasCustomFields;

    protected $fillable = ['title', 'value', 'starts_at', 'ends_at', 'description'];

    protected $attributes = ['number' => null, 'award_id' => null, 'description' => null, 'activated_at' => null, 'closed_at' => null, 'close_reason' => null, 'lock_version' => 0];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2', 'current_value' => 'decimal:2', 'starts_at' => 'immutable_date:Y-m-d', 'ends_at' => 'immutable_date:Y-m-d',
            'status' => ContractStatus::class, 'activated_at' => 'datetime', 'closed_at' => 'datetime', 'lock_version' => 'integer',
        ];
    }

    public static function customFieldEntity(): CustomFieldEntity
    {
        return CustomFieldEntity::Contract;
    }

    public static function today(): string
    {
        return now(app(Settings::class)->timezone())->toDateString();
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /** @return BelongsTo<Award, $this> */
    public function award(): BelongsTo
    {
        return $this->belongsTo(Award::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<ContractTerm, $this> */
    public function terms(): HasMany
    {
        return $this->hasMany(ContractTerm::class)->orderBy('sequence');
    }

    /** @return HasMany<ContractObligation, $this> */
    public function obligations(): HasMany
    {
        return $this->hasMany(ContractObligation::class)->orderBy('sequence');
    }

    /** @return HasMany<ContractAmendment, $this> */
    public function amendments(): HasMany
    {
        return $this->hasMany(ContractAmendment::class)->orderBy('number');
    }

    /** @return HasMany<PurchaseOrder, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    /** @return MorphMany<PrivateFile, $this> */
    public function attachments(): MorphMany
    {
        return $this->morphMany(PrivateFile::class, 'owner');
    }

    /** @return Builder<Guarantee> Yang dicatat pada kontrak ini, atau pada pemenang tender asalnya */
    public function guarantees(): Builder
    {
        return Guarantee::query()->where(fn (Builder $query) => $query->where('contract_id', $this->id)
            ->when($this->award_id, fn (Builder $q) => $q->orWhere(fn (Builder $award) => $award->where('owner_type', (new Award)->getMorphClass())->where('owner_id', $this->award_id))));
    }

    public function openAmendment(): ?ContractAmendment
    {
        return $this->amendments()->where('status', AmendmentStatus::PendingApproval)->first();
    }

    public function isPastEnd(): bool
    {
        return $this->ends_at->toDateString() < self::today();
    }

    public function daysLeft(): int
    {
        return (int) CarbonImmutable::parse(self::today(), 'UTC')->diffInDays(CarbonImmutable::parse($this->ends_at->toDateString(), 'UTC'));
    }

    public function ownerVendorId(): int
    {
        return $this->vendor_id;
    }

    /**
     * Kontrak yang pernah berlaku untuk vendor akun ini. Draft dan proses persetujuannya tidak terlihat.
     *
     * @param  Builder<self>  $query
     */
    public function scopeForVendor(Builder $query, VendorUser $account): void
    {
        $query->where('vendor_id', $account->vendor_id)->whereNotNull('activated_at');
    }

    public function approvalDocumentType(): ApprovalDocumentType
    {
        return ApprovalDocumentType::Contract;
    }

    public function approvalSubject(): string
    {
        return "{$this->number} - {$this->title}";
    }

    public function approvalAmount(): string
    {
        return Money::of($this->value)->amount;
    }

    public function approvalDivisionId(): ?int
    {
        return null;
    }

    public function approvalCreatorIds(): array
    {
        return [$this->created_by];
    }

    public function approvalDetails(): array
    {
        return array_filter([
            __('Vendor') => (string) $this->vendor?->name,
            __('Sumber') => (string) $this->award?->package?->number,
            __('Masa berlaku') => $this->starts_at->format('d/m/Y').' - '.$this->ends_at->format('d/m/Y'),
            __('Uraian') => (string) $this->description,
            __('Kewajiban vendor') => $this->obligations()->pluck('description')->implode('; '),
        ]);
    }

    public function approvalLines(): array
    {
        return $this->terms()->get()->toBase()->map(fn (ContractTerm $term): array => [
            'description' => "{$term->sequence}. {$term->name}", 'quantity' => Quantity::format($term->percentage).'%', 'amount' => $term->amount,
        ])->values()->all();
    }

    public function approvalFiles(): Collection
    {
        return $this->attachments()->orderBy('id')->get()->toBase();
    }

    public function onApproved(ApprovalRequest $request): void
    {
        app(ActivateContract::class)->execute($request, $this);
    }

    public function onRejected(ApprovalRequest $request): void
    {
        app(ReturnContract::class)->execute($request, $this);
    }

    public function onRevisionRequested(ApprovalRequest $request): void
    {
        app(ReturnContract::class)->execute($request, $this);
    }

    protected function auditedAttributes(): array
    {
        return [...$this->fillable, 'number', 'vendor_id', 'current_value', 'status'];
    }
}
