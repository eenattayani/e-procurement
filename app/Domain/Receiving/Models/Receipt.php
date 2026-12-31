<?php

namespace App\Domain\Receiving\Models;

use App\Domain\Administration\Models\User;
use App\Domain\Contract\Models\ContractTerm;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Receiving\Enums\ReceiptFileKind;
use App\Domain\Receiving\Enums\ReceiptStatus;
use App\Domain\Receiving\Enums\ReceiptType;
use App\Domain\Vendor\Models\BelongsToVendor;
use App\Support\Audit\Auditable;
use App\Support\Files\PrivateFile;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * Penerimaan atas satu PO. Jumlah diterima PO baru bertambah saat status menjadi `posted`.
 *
 * @property int $id
 * @property string|null $number
 * @property int $purchase_order_id
 * @property int|null $contract_term_id Progres jasa menurut termin kontrak
 * @property ReceiptType $type
 * @property string|null $delivery_note_number
 * @property CarbonImmutable $received_at
 * @property string|null $note
 * @property ReceiptStatus $status
 * @property int|null $inspected_by
 * @property Carbon|null $inspected_at
 * @property int|null $posted_by
 * @property Carbon|null $posted_at
 * @property string|null $cancel_reason
 * @property int $created_by
 * @property int $lock_version
 */
class Receipt extends Model implements BelongsToVendor
{
    use Auditable;

    protected $fillable = ['type', 'delivery_note_number', 'received_at', 'note'];

    protected $attributes = [
        'number' => null, 'contract_term_id' => null, 'delivery_note_number' => null, 'note' => null, 'inspected_by' => null, 'inspected_at' => null,
        'posted_by' => null, 'posted_at' => null, 'cancel_reason' => null, 'lock_version' => 0,
    ];

    protected function casts(): array
    {
        return [
            'type' => ReceiptType::class, 'received_at' => 'immutable_date:Y-m-d', 'status' => ReceiptStatus::class,
            'inspected_at' => 'datetime', 'posted_at' => 'datetime', 'lock_version' => 'integer',
        ];
    }

    /** @return BelongsTo<PurchaseOrder, $this> */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /** @return BelongsTo<ContractTerm, $this> */
    public function term(): BelongsTo
    {
        return $this->belongsTo(ContractTerm::class, 'contract_term_id');
    }

    /** @return HasMany<ReceiptItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(ReceiptItem::class)->orderBy('id');
    }

    /** @return HasManyThrough<ReceiptReturn, ReceiptItem, $this> */
    public function returns(): HasManyThrough
    {
        return $this->hasManyThrough(ReceiptReturn::class, ReceiptItem::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspected_by');
    }

    /** @return BelongsTo<User, $this> */
    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    /** @return MorphMany<PrivateFile, $this> */
    public function files(): MorphMany
    {
        return $this->morphMany(PrivateFile::class, 'owner');
    }

    public function minutes(): ?PrivateFile
    {
        return $this->files->firstWhere('collection', ReceiptFileKind::Minutes->value);
    }

    public function ownerVendorId(): int
    {
        return (int) $this->purchaseOrder?->vendor_id;
    }

    protected function auditedAttributes(): array
    {
        return ['number', 'purchase_order_id', 'contract_term_id', ...$this->fillable, 'status'];
    }
}
