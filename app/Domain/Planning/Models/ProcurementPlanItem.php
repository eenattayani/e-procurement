<?php

namespace App\Domain\Planning\Models;

use App\Domain\Budget\Models\Budget;
use App\Domain\Master\Models\Category;
use App\Domain\Requisition\RequisitionUsage;
use App\Support\Audit\Auditable;
use App\Support\Money\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $plan_id
 * @property string $lineage Identitas tetap di semua revisi
 * @property int $category_id
 * @property int|null $budget_id Diisi saat Finance mengalokasikan
 * @property string $name
 * @property string $funding_source
 * @property string $estimated_amount
 * @property int $planned_month
 */
class ProcurementPlanItem extends Model
{
    use Auditable;

    protected $fillable = ['category_id', 'name', 'funding_source', 'estimated_amount', 'planned_month'];

    protected $attributes = ['budget_id' => null];

    protected function casts(): array
    {
        return ['estimated_amount' => 'decimal:2', 'planned_month' => 'integer'];
    }

    /** @return BelongsTo<ProcurementPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(ProcurementPlan::class, 'plan_id');
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsTo<Budget, $this> */
    public function budget(): BelongsTo
    {
        return $this->belongsTo(Budget::class);
    }

    /**
     * Menambahkan `approved_total`, yaitu nilai PR yang disetujui atas item ini di semua revisi.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWithApprovedTotal(Builder $query): void
    {
        $query->select('procurement_plan_items.*')->selectSub(app(RequisitionUsage::class)->approvedTotal(), 'approved_total');
    }

    /** Hanya untuk baris yang dibaca lewat scope withApprovedTotal. */
    public function approvedTotal(): Money
    {
        return Money::of((string) $this->getAttribute('approved_total'));
    }

    /** @param Builder<self> $query */
    public function scopeWithOrderedTotal(Builder $query): void
    {
        $query->selectSub(app(RequisitionUsage::class)->orderedTotal(), 'ordered_total');
    }

    /** Hanya untuk baris yang dibaca lewat scope withOrderedTotal. */
    public function orderedTotal(): Money
    {
        return Money::of((string) $this->getAttribute('ordered_total'));
    }

    public function remaining(): Money
    {
        return Money::of($this->estimated_amount)->subtract($this->approvedTotal());
    }

    /** @return array<int, string> */
    public static function months(): array
    {
        return array_combine(range(1, 12), [
            __('Januari'), __('Februari'), __('Maret'), __('April'), __('Mei'), __('Juni'),
            __('Juli'), __('Agustus'), __('September'), __('Oktober'), __('November'), __('Desember'),
        ]);
    }

    protected function auditedAttributes(): array
    {
        return ['plan_id', ...$this->fillable, 'budget_id'];
    }
}
