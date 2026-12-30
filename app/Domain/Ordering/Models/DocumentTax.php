<?php

namespace App\Domain\Ordering\Models;

use App\Domain\Master\Enums\TaxKind;
use App\Support\Money\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Salinan tarif pada dokumen (PRD 4.4). Perubahan master pajak tidak mengubah dokumen lama.
 *
 * @property int $id
 * @property int $tax_id
 * @property string $code
 * @property string $name
 * @property TaxKind $kind
 * @property string $rate
 * @property int $base_numerator
 * @property int $base_denominator
 * @property string $base_amount
 * @property string $tax_amount
 */
class DocumentTax extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['kind' => TaxKind::class, 'rate' => 'decimal:4', 'base_numerator' => 'integer', 'base_denominator' => 'integer', 'base_amount' => 'decimal:2', 'tax_amount' => 'decimal:2'];
    }

    /** @return MorphTo<Model, $this> */
    public function document(): MorphTo
    {
        return $this->morphTo();
    }

    /** Dibulatkan ke rupiah terdekat sekali per dokumen. */
    public function amountFor(Money $base): Money
    {
        return $base->taxed($this->rate, $this->base_numerator, $this->base_denominator);
    }
}
