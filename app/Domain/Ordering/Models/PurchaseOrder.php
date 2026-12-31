<?php

namespace App\Domain\Ordering\Models;

use App\Domain\Administration\Models\Division;
use App\Domain\Administration\Models\User;
use App\Domain\Approval\Enums\ApprovalDocumentType;
use App\Domain\Approval\Models\Approvable;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Approval\Models\HasApprovals;
use App\Domain\Contract\Models\Contract;
use App\Domain\Evaluation\Models\Award;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Master\Models\PaymentTerm;
use App\Domain\Ordering\Actions\ApprovePurchaseOrder;
use App\Domain\Ordering\Actions\ReturnPurchaseOrder;
use App\Domain\Ordering\Enums\OrderSource;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Receiving\Enums\ReceiptStatus;
use App\Domain\Receiving\Models\Receipt;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Domain\Vendor\Models\BelongsToVendor;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Audit\Auditable;
use App\Support\CustomFields\AcceptsCustomFields;
use App\Support\CustomFields\CustomFieldEntity;
use App\Support\CustomFields\HasCustomFields;
use App\Support\Money\Money;
use App\Support\Money\Quantity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * Status, nominal, dan versi hanya berubah lewat Action. Vendor membaca salinan versi yang sudah dikirim, bukan baris ini.
 *
 * @property int $id
 * @property string|null $number
 * @property int $version
 * @property OrderSource $source
 * @property int $vendor_id
 * @property int|null $award_id
 * @property int|null $requisition_id
 * @property int|null $contract_id
 * @property string $subtotal
 * @property string $discount
 * @property string $tax_base
 * @property string $tax_total
 * @property string $total
 * @property int|null $payment_term_id
 * @property CarbonImmutable|null $delivery_at
 * @property string|null $delivery_address
 * @property string|null $note
 * @property bool $is_over_budget
 * @property string|null $revision_reason
 * @property string $verification_token
 * @property OrderStatus $status
 * @property Carbon|null $approved_at
 * @property Carbon|null $sent_at
 * @property Carbon|null $acknowledged_at
 * @property int|null $acknowledged_by
 * @property string|null $acknowledgement_note
 * @property string|null $cancel_reason
 * @property int $created_by
 * @property int $lock_version
 */
class PurchaseOrder extends Model implements AcceptsCustomFields, Approvable, BelongsToVendor
{
    use Auditable, HasApprovals, HasCustomFields;

    protected $fillable = ['payment_term_id', 'delivery_at', 'delivery_address', 'note'];

    protected $attributes = [
        'number' => null, 'version' => 1, 'award_id' => null, 'requisition_id' => null, 'contract_id' => null, 'subtotal' => '0', 'discount' => '0', 'tax_base' => '0', 'tax_total' => '0', 'total' => '0',
        'payment_term_id' => null, 'delivery_at' => null, 'delivery_address' => null, 'note' => null, 'is_over_budget' => false, 'revision_reason' => null,
        'approved_at' => null, 'sent_at' => null, 'acknowledged_at' => null, 'acknowledged_by' => null, 'acknowledgement_note' => null, 'cancel_reason' => null, 'lock_version' => 0,
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer', 'source' => OrderSource::class, 'status' => OrderStatus::class,
            'subtotal' => 'decimal:2', 'discount' => 'decimal:2', 'tax_base' => 'decimal:2', 'tax_total' => 'decimal:2', 'total' => 'decimal:2',
            'delivery_at' => 'immutable_date:Y-m-d', 'is_over_budget' => 'boolean',
            'approved_at' => 'datetime', 'sent_at' => 'datetime', 'acknowledged_at' => 'datetime', 'lock_version' => 'integer',
        ];
    }

    public static function customFieldEntity(): CustomFieldEntity
    {
        return CustomFieldEntity::PurchaseOrder;
    }

    /** @return HasMany<PurchaseOrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class)->orderBy('sequence');
    }

    /** @return HasManyThrough<PurchaseOrderAllocation, PurchaseOrderItem, $this> */
    public function allocations(): HasManyThrough
    {
        return $this->hasManyThrough(PurchaseOrderAllocation::class, PurchaseOrderItem::class, 'purchase_order_id', 'po_item_id');
    }

    /** @return MorphMany<DocumentTax, $this> */
    public function taxes(): MorphMany
    {
        return $this->morphMany(DocumentTax::class, 'document');
    }

    /** @return HasMany<PurchaseOrderVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(PurchaseOrderVersion::class)->orderBy('version');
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

    /** @return BelongsTo<PurchaseRequisition, $this> Hanya untuk pembelian langsung */
    public function requisition(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequisition::class);
    }

    /** @return BelongsTo<Contract, $this> */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    /** @return BelongsTo<PaymentTerm, $this> */
    public function paymentTerm(): BelongsTo
    {
        return $this->belongsTo(PaymentTerm::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<VendorUser, $this> */
    public function acknowledger(): BelongsTo
    {
        return $this->belongsTo(VendorUser::class, 'acknowledged_by');
    }

    /** @return Builder<PurchaseRequisition> PR yang dipenuhi PO ini */
    public function requisitions(): Builder
    {
        return PurchaseRequisition::query()->whereHas('items', fn (Builder $items) => $items->whereIn('id', $this->allocations()->select('pr_item_id')));
    }

    public function ownerVendorId(): int
    {
        return $this->vendor_id;
    }

    /**
     * PO yang pernah dikirim ke vendor akun ini.
     *
     * @param  Builder<self>  $query
     */
    public function scopeForVendor(Builder $query, VendorUser $account): void
    {
        $query->where('vendor_id', $account->vendor_id)->whereNotNull('sent_at');
    }

    public function sentVersion(): ?PurchaseOrderVersion
    {
        return $this->versions()->whereNotNull('sent_at')->reorder('version', 'desc')->first();
    }

    /** @return HasMany<Receipt, $this> */
    public function receipts(): HasMany
    {
        return $this->hasMany(Receipt::class)->orderBy('id');
    }

    /** @return HasMany<Invoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->orderBy('id');
    }

    /** Termasuk penerimaan yang masih dicatat, agar jumlahnya tidak kehilangan PO asalnya. */
    public function hasReceipts(): bool
    {
        return $this->items()->where('received_quantity', '>', 0)->exists() || $this->receipts()->where('status', '!=', ReceiptStatus::Cancelled)->exists();
    }

    public function approvalDocumentType(): ApprovalDocumentType
    {
        return ApprovalDocumentType::PurchaseOrder;
    }

    public function approvalSubject(): string
    {
        return "{$this->number} - {$this->vendor?->name}".($this->version > 1 ? ' ('.__('versi :version', ['version' => $this->version]).')' : '');
    }

    public function approvalAmount(): string
    {
        return Money::of($this->total)->amount;
    }

    /** PO lintas divisi memakai aturan umum (K-17). */
    public function approvalDivisionId(): ?int
    {
        $divisions = Division::query()->whereIn('id', $this->requisitions()->select('division_id'))->pluck('id');

        return $divisions->count() === 1 ? (int) $divisions->first() : null;
    }

    public function approvalCreatorIds(): array
    {
        return [$this->created_by];
    }

    public function approvalDetails(): array
    {
        $quotes = $this->requisition?->directQuotes()->with('vendor')->orderBy('amount')->get();

        return array_filter([
            __('Vendor') => (string) $this->vendor?->name,
            __('Sumber') => $this->source->label().($this->award === null ? '' : " ({$this->award->package?->number})"),
            __('PR') => $this->requisitions()->orderBy('id')->pluck('number')->implode(', '),
            __('Kontrak') => (string) $this->contract?->number,
            __('Sebelum pajak') => Money::of($this->tax_base)->format(),
            __('Pajak') => Money::of($this->tax_total)->format(),
            __('Syarat bayar') => (string) $this->paymentTerm?->name,
            __('Jadwal kirim') => (string) $this->delivery_at?->format('d/m/Y'),
            __('Penawaran yang dicatat') => (string) $quotes?->map(fn (DirectQuote $quote): string => $quote->vendor?->name.' ('.Money::of($quote->amount)->format().')')->implode(', '),
            __('Alasan revisi') => (string) $this->revision_reason,
            __('Anggaran') => $this->is_over_budget ? __('Melebihi anggaran') : '',
        ]);
    }

    public function approvalLines(): array
    {
        return $this->items()->with('unit')->get()->toBase()->map(fn (PurchaseOrderItem $item): array => [
            'description' => $item->description, 'quantity' => Quantity::format($item->quantity).' '.$item->unit?->name, 'amount' => $item->line_total,
        ])->all();
    }

    public function onApproved(ApprovalRequest $request): void
    {
        app(ApprovePurchaseOrder::class)->execute($request, $this);
    }

    public function onRejected(ApprovalRequest $request): void
    {
        app(ReturnPurchaseOrder::class)->execute($request, $this);
    }

    public function onRevisionRequested(ApprovalRequest $request): void
    {
        app(ReturnPurchaseOrder::class)->execute($request, $this);
    }

    protected function auditedAttributes(): array
    {
        return [...$this->fillable, 'number', 'version', 'vendor_id', 'contract_id', 'total', 'status'];
    }
}
