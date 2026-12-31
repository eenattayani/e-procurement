<?php

namespace App\Domain\Invoicing\Models;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\Enums\ApprovalDocumentType;
use App\Domain\Approval\Enums\ApprovalStatus;
use App\Domain\Approval\Models\Approvable;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Approval\Models\HasApprovals;
use App\Domain\Approval\Models\ProvidesApprovalFiles;
use App\Domain\Contract\Models\ContractTerm;
use App\Domain\Invoicing\Actions\ApproveInvoice;
use App\Domain\Invoicing\Actions\RejectInvoice;
use App\Domain\Invoicing\Actions\ReturnInvoice;
use App\Domain\Invoicing\Enums\InvoiceFileKind;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Ordering\Models\DocumentTax;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Vendor\Models\BelongsToVendor;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Audit\Auditable;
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
 * Tagihan vendor atas satu PO. Nominalnya dihitung server dari jumlah, harga, dan salinan tarif PO.
 *
 * @property int $id
 * @property string|null $number Nomor internal
 * @property int $purchase_order_id
 * @property int $vendor_id
 * @property int|null $contract_term_id
 * @property string $vendor_invoice_number
 * @property CarbonImmutable $invoice_date
 * @property string|null $tax_invoice_number
 * @property string|null $note
 * @property string $subtotal
 * @property string $discount
 * @property string $tax_base
 * @property string $tax_total
 * @property string $total
 * @property string $withholding_total PPh yang dipotong saat pembayaran
 * @property string $payable
 * @property string $paid_total
 * @property InvoiceStatus $status
 * @property string|null $mismatch_reason
 * @property string|null $return_reason
 * @property CarbonImmutable|null $due_at
 * @property Carbon|null $submitted_at
 * @property Carbon|null $verified_at
 * @property int|null $verified_by
 * @property Carbon|null $approved_at
 * @property int $created_by Akun vendor
 * @property int $lock_version
 */
class Invoice extends Model implements Approvable, BelongsToVendor, ProvidesApprovalFiles
{
    use Auditable, HasApprovals;

    protected $fillable = ['vendor_invoice_number', 'invoice_date', 'tax_invoice_number', 'note'];

    protected $attributes = [
        'number' => null, 'contract_term_id' => null, 'tax_invoice_number' => null, 'note' => null, 'subtotal' => '0', 'discount' => '0', 'tax_base' => '0', 'tax_total' => '0', 'total' => '0',
        'withholding_total' => '0', 'payable' => '0', 'paid_total' => '0', 'mismatch_reason' => null, 'return_reason' => null, 'due_at' => null, 'submitted_at' => null,
        'verified_at' => null, 'verified_by' => null, 'approved_at' => null, 'lock_version' => 0,
    ];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'immutable_date:Y-m-d', 'due_at' => 'immutable_date:Y-m-d', 'status' => InvoiceStatus::class,
            'subtotal' => 'decimal:2', 'discount' => 'decimal:2', 'tax_base' => 'decimal:2', 'tax_total' => 'decimal:2', 'total' => 'decimal:2',
            'withholding_total' => 'decimal:2', 'payable' => 'decimal:2', 'paid_total' => 'decimal:2',
            'submitted_at' => 'datetime', 'verified_at' => 'datetime', 'approved_at' => 'datetime', 'lock_version' => 'integer',
        ];
    }

    /** @return BelongsTo<PurchaseOrder, $this> */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /** @return BelongsTo<ContractTerm, $this> */
    public function term(): BelongsTo
    {
        return $this->belongsTo(ContractTerm::class, 'contract_term_id');
    }

    /** @return BelongsTo<VendorUser, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(VendorUser::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /** @return HasMany<InvoiceItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class)->orderBy('po_item_id');
    }

    /** @return HasMany<InvoicePayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(InvoicePayment::class)->orderBy('paid_at')->orderBy('id');
    }

    /** @return MorphMany<DocumentTax, $this> */
    public function taxes(): MorphMany
    {
        return $this->morphMany(DocumentTax::class, 'document');
    }

    /** @return MorphMany<PrivateFile, $this> */
    public function files(): MorphMany
    {
        return $this->morphMany(PrivateFile::class, 'owner');
    }

    public function file(InvoiceFileKind $kind): ?PrivateFile
    {
        return $this->files->firstWhere('collection', $kind->value);
    }

    /** @param Builder<self> $query */
    public function scopeForVendor(Builder $query, VendorUser $account): void
    {
        $query->where('vendor_id', $account->vendor_id);
    }

    public function outstanding(): Money
    {
        return Money::of($this->payable)->subtract(Money::of($this->paid_total));
    }

    public static function today(): string
    {
        return now(app(Settings::class)->timezone())->toDateString();
    }

    public function isOverdue(): bool
    {
        return $this->due_at !== null && in_array($this->status, InvoiceStatus::payable(), true) && $this->due_at->toDateString() < self::today();
    }

    public function pendingApproval(): ?ApprovalRequest
    {
        return $this->approvalRequests()->where('status', ApprovalStatus::Pending)->first();
    }

    public function ownerVendorId(): int
    {
        return $this->vendor_id;
    }

    public function approvalDocumentType(): ApprovalDocumentType
    {
        return ApprovalDocumentType::Invoice;
    }

    public function approvalSubject(): string
    {
        return "{$this->number} - {$this->vendor?->name} ({$this->vendor_invoice_number})";
    }

    public function approvalAmount(): string
    {
        return Money::of($this->total)->amount;
    }

    public function approvalDivisionId(): ?int
    {
        return $this->purchaseOrder?->approvalDivisionId();
    }

    /** Pembuatnya akun vendor, sehingga tidak ada akun internal yang dikecualikan sebagai pembuat. */
    public function approvalCreatorIds(): array
    {
        return [];
    }

    public function approvalDetails(): array
    {
        return array_filter([
            __('Vendor') => (string) $this->vendor?->name,
            __('Nomor invoice vendor') => $this->vendor_invoice_number,
            __('Nomor faktur pajak') => (string) $this->tax_invoice_number,
            __('PO') => (string) $this->purchaseOrder?->number,
            __('Termin') => (string) $this->term?->name,
            __('Sebelum pajak') => Money::of($this->tax_base)->format(),
            __('Pajak') => Money::of($this->tax_total)->format(),
            __('PPh dipotong') => Money::of($this->withholding_total)->format(),
            __('Yang akan dibayar') => Money::of($this->payable)->format(),
            __('Hasil pencocokan') => $this->status === InvoiceStatus::Mismatch ? __('Tidak cocok. Periksa selisih per baris di bawah.') : __('Cocok dengan PO dan penerimaan'),
            __('Alasan diajukan') => (string) $this->mismatch_reason,
        ]);
    }

    public function approvalLines(): array
    {
        return $this->items()->with(['orderItem.unit', 'match'])->get()->toBase()->map(fn (InvoiceItem $item): array => [
            'description' => trim("{$item->orderItem?->description}. {$item->match?->summary()}", '. '),
            'quantity' => Quantity::format($item->quantity).' '.$item->orderItem?->unit?->name, 'amount' => $item->line_total,
        ])->all();
    }

    public function approvalFiles(): Collection
    {
        return $this->files()->orderBy('id')->get()->toBase();
    }

    public function lockForApproval(): static
    {
        PurchaseOrder::query()->whereKey($this->purchase_order_id)->lockForUpdate()->firstOrFail();

        return static::query()->lockForUpdate()->findOrFail($this->id);
    }

    public function onApproved(ApprovalRequest $request): void
    {
        app(ApproveInvoice::class)->execute($request, $this);
    }

    public function onRejected(ApprovalRequest $request): void
    {
        app(RejectInvoice::class)->fromApproval($request, $this);
    }

    public function onRevisionRequested(ApprovalRequest $request): void
    {
        app(ReturnInvoice::class)->fromApproval($request, $this);
    }

    protected function auditedAttributes(): array
    {
        return ['number', 'purchase_order_id', 'vendor_id', 'contract_term_id', ...$this->fillable, 'total', 'withholding_total', 'payable', 'paid_total', 'status', 'mismatch_reason', 'due_at'];
    }
}
