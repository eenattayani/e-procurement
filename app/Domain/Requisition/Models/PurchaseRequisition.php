<?php

namespace App\Domain\Requisition\Models;

use App\Domain\Administration\Concerns\BelongsToDivision;
use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\User;
use App\Domain\Approval\Enums\ApprovalDocumentType;
use App\Domain\Approval\Models\Approvable;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Approval\Models\HasApprovals;
use App\Domain\Ordering\Models\DirectQuote;
use App\Domain\Requisition\Actions\ApproveRequisition;
use App\Domain\Requisition\Actions\ReturnRequisition;
use App\Domain\Requisition\Enums\ProcurementMethod;
use App\Domain\Requisition\Enums\RequisitionPriority;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Support\Audit\Auditable;
use App\Support\CustomFields\AcceptsCustomFields;
use App\Support\CustomFields\CustomFieldEntity;
use App\Support\CustomFields\HasCustomFields;
use App\Support\Files\PrivateFile;
use App\Support\Money\Money;
use App\Support\Money\Quantity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * Status, nominal, metode, dan salinan pajak hanya berubah lewat Action.
 *
 * @property int $id
 * @property string|null $number
 * @property int $division_id
 * @property int $requester_id
 * @property string $title
 * @property string|null $purpose
 * @property RequisitionPriority $priority
 * @property CarbonImmutable|null $needed_at
 * @property bool $is_unplanned
 * @property string|null $unplanned_reason
 * @property int|null $tax_id
 * @property string|null $tax_code
 * @property string|null $tax_rate
 * @property int|null $tax_base_numerator
 * @property int|null $tax_base_denominator
 * @property string $estimated_subtotal
 * @property string $estimated_tax
 * @property string $estimated_total Termasuk pajak, dasar anggaran dan approval (K-05)
 * @property bool $is_over_budget
 * @property ProcurementMethod|null $method
 * @property string|null $method_override_reason
 * @property RequisitionStatus $status
 * @property Carbon|null $submitted_at
 * @property Carbon|null $approved_at
 * @property int|null $copied_from_id
 * @property int $lock_version
 */
class PurchaseRequisition extends Model implements AcceptsCustomFields, Approvable
{
    use Auditable, BelongsToDivision, HasApprovals, HasCustomFields;

    protected $fillable = ['title', 'purpose', 'priority', 'needed_at', 'unplanned_reason'];

    protected $attributes = [
        'number' => null, 'purpose' => null, 'needed_at' => null, 'is_unplanned' => false, 'unplanned_reason' => null,
        'tax_id' => null, 'tax_code' => null, 'tax_rate' => null, 'tax_base_numerator' => null, 'tax_base_denominator' => null,
        'estimated_subtotal' => '0', 'estimated_tax' => '0', 'estimated_total' => '0', 'is_over_budget' => false,
        'method' => null, 'method_override_reason' => null, 'submitted_at' => null, 'approved_at' => null, 'copied_from_id' => null, 'lock_version' => 0,
    ];

    protected function casts(): array
    {
        return [
            'priority' => RequisitionPriority::class, 'needed_at' => 'immutable_date:Y-m-d', 'is_unplanned' => 'boolean',
            'tax_rate' => 'decimal:4', 'tax_base_numerator' => 'integer', 'tax_base_denominator' => 'integer',
            'estimated_subtotal' => 'decimal:2', 'estimated_tax' => 'decimal:2', 'estimated_total' => 'decimal:2', 'is_over_budget' => 'boolean',
            'method' => ProcurementMethod::class, 'status' => RequisitionStatus::class,
            'submitted_at' => 'datetime', 'approved_at' => 'datetime', 'lock_version' => 'integer',
        ];
    }

    public static function viewAllPermission(): Permission
    {
        return Permission::RequisitionsViewAll;
    }

    public static function customFieldEntity(): CustomFieldEntity
    {
        return CustomFieldEntity::PurchaseRequisition;
    }

    /** @return HasMany<PurchaseRequisitionItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseRequisitionItem::class, 'requisition_id')->orderBy('sequence');
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    /** @return BelongsTo<self, $this> */
    public function copiedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'copied_from_id');
    }

    /** @return MorphMany<PrivateFile, $this> */
    public function attachments(): MorphMany
    {
        return $this->morphMany(PrivateFile::class, 'owner');
    }

    /** @return HasMany<DirectQuote, $this> */
    public function directQuotes(): HasMany
    {
        return $this->hasMany(DirectQuote::class, 'requisition_id');
    }

    /** @return HasMany<ProcurementMethodChange, $this> */
    public function methodChanges(): HasMany
    {
        return $this->hasMany(ProcurementMethodChange::class, 'requisition_id');
    }

    public function approvalDocumentType(): ApprovalDocumentType
    {
        return ApprovalDocumentType::PurchaseRequisition;
    }

    public function approvalSubject(): string
    {
        return "{$this->number} - {$this->title}";
    }

    public function approvalAmount(): string
    {
        return Money::of($this->estimated_total)->amount;
    }

    public function approvalDivisionId(): int
    {
        return $this->division_id;
    }

    public function approvalCreatorIds(): array
    {
        return [$this->requester_id];
    }

    public function approvalDetails(): array
    {
        return array_filter([
            __('Divisi') => (string) $this->division?->name,
            __('Pemohon') => (string) $this->requester?->name,
            __('Dibutuhkan') => (string) $this->needed_at?->format('d/m/Y'),
            __('Metode') => (string) $this->method?->label(),
            __('Di luar rencana') => (string) ($this->is_unplanned ? $this->unplanned_reason : null),
            __('Anggaran') => $this->is_over_budget ? __('Melebihi anggaran') : '',
        ]);
    }

    public function approvalLines(): array
    {
        return $this->items()->with('unit')->get()->toBase()->map(fn (PurchaseRequisitionItem $item): array => [
            'description' => $item->description, 'quantity' => Quantity::format($item->quantity).' '.$item->unit?->name, 'amount' => $item->estimated_total,
        ])->all();
    }

    public function onApproved(ApprovalRequest $request): void
    {
        app(ApproveRequisition::class)->execute($request, $this);
    }

    public function onRejected(ApprovalRequest $request): void
    {
        app(ReturnRequisition::class)->execute($request, $this);
    }

    public function onRevisionRequested(ApprovalRequest $request): void
    {
        app(ReturnRequisition::class)->execute($request, $this);
    }

    protected function auditedAttributes(): array
    {
        return [...$this->fillable, 'number', 'division_id', 'requester_id', 'is_unplanned', 'tax_code', 'estimated_total', 'method', 'status'];
    }
}
