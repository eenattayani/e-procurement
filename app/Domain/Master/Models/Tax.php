<?php

namespace App\Domain\Master\Models;

use App\Domain\Master\Enums\TaxKind;
use App\Support\Audit\Auditable;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu baris berlaku untuk satu masa. Tarif baru dibuat sebagai baris baru dengan kode yang sama.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property TaxKind $kind
 * @property string $rate
 * @property int $base_numerator
 * @property int $base_denominator
 * @property CarbonImmutable $valid_from
 * @property CarbonImmutable|null $valid_until
 * @property bool $is_active
 */
class Tax extends Model
{
    use Auditable;

    protected $fillable = ['code', 'name', 'kind', 'rate', 'base_numerator', 'base_denominator', 'valid_from', 'valid_until', 'is_active'];

    protected $attributes = ['is_active' => true, 'base_numerator' => 1, 'base_denominator' => 1];

    protected function casts(): array
    {
        return [
            'kind' => TaxKind::class,
            'rate' => 'decimal:4',
            'base_numerator' => 'integer',
            'base_denominator' => 'integer',
            'valid_from' => 'immutable_date:Y-m-d',
            'valid_until' => 'immutable_date:Y-m-d',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @param  Builder<self>  $query
     * @param  string  $date  Tanggal Y-m-d menurut zona waktu pengaturan
     */
    public function scopeValidOn(Builder $query, string $date): void
    {
        $query->where('is_active', true)
            ->where('valid_from', '<=', $date)
            ->where(fn (Builder $q) => $q->whereNull('valid_until')->orWhere('valid_until', '>=', $date));
    }

    /** Nominal pajak dari DPP, dibulatkan ke rupiah terdekat (PRD 4.4). */
    public function amountFor(Money $base): Money
    {
        return $base->taxed($this->rate, $this->base_numerator, $this->base_denominator);
    }

    protected function auditedAttributes(): array
    {
        return $this->fillable;
    }
}
