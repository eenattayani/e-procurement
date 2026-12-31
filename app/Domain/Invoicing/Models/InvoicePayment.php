<?php

namespace App\Domain\Invoicing\Models;

use App\Domain\Administration\Models\User;
use App\Domain\Vendor\Models\VendorBankAccount;
use App\Support\Files\PrivateFile;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * Pembayaran yang sudah terjadi di bank. Tidak dapat diubah atau dihapus.
 *
 * @property int $id
 * @property int $invoice_id
 * @property string $amount
 * @property CarbonImmutable $paid_at
 * @property string $reference
 * @property int $bank_account_id
 * @property int $recorded_by
 */
class InvoicePayment extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'paid_at' => 'immutable_date:Y-m-d'];
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** @return BelongsTo<VendorBankAccount, $this> */
    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(VendorBankAccount::class);
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** @return MorphOne<PrivateFile, $this> */
    public function file(): MorphOne
    {
        return $this->morphOne(PrivateFile::class, 'owner');
    }
}
