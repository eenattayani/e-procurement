<?php

namespace App\Filament\Admin\Resources\Requisitions;

use App\Domain\Budget\Models\Budget;
use App\Domain\Master\Enums\TaxKind;
use App\Domain\Master\Models\Category;
use App\Domain\Master\Models\Item;
use App\Domain\Master\Models\Tax;
use App\Domain\Master\Models\Unit;
use App\Domain\Planning\Enums\PlanStatus;
use App\Domain\Planning\Models\ProcurementPlanItem;
use App\Support\Settings\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Pilihan formulir PR, dibaca sekali per permintaan agar setiap baris item tidak memicu query sendiri. */
final class RequisitionChoices
{
    /** @var Collection<int, Budget>|null */
    private ?Collection $budgets = null;

    /** @var Collection<int, ProcurementPlanItem>|null */
    private ?Collection $planItems = null;

    /** @var array<int, string>|null */
    private ?array $categories = null;

    /** @var array<int, string>|null */
    private ?array $units = null;

    /** @var array<int, string>|null */
    private ?array $taxes = null;

    /** @var array<int, string> */
    private array $catalogLabels = [];

    /** @param list<int> $planItemIds Item rencana yang sudah dirujuk PR ini, walau revisinya sudah diganti */
    public function __construct(private readonly ?int $divisionId, private readonly array $planItemIds = []) {}

    private function year(): int
    {
        return now(app(Settings::class)->timezone())->year;
    }

    /** @return Collection<int, Budget> */
    public function budgets(): Collection
    {
        return $this->budgets ??= Budget::query()
            ->where(['division_id' => $this->divisionId, 'is_active' => true])->where('fiscal_year', '>=', $this->year())
            ->orderBy('fiscal_year')->orderBy('code')->get()->toBase()->keyBy('id');
    }

    public function budget(mixed $id): ?Budget
    {
        return $this->budgets()->get((int) $id);
    }

    /** @return array<int, string> */
    public function budgetOptions(mixed $categoryId, mixed $neededAt): array
    {
        $year = is_string($neededAt) && preg_match('/^\d{4}/', $neededAt, $match) === 1 ? (int) $match[0] : null;

        return $this->budgets()
            ->filter(fn (Budget $budget): bool => (blank($categoryId) || $budget->covers((int) $categoryId)) && ($year === null || $budget->fiscal_year === $year))
            ->map(fn (Budget $budget): string => "{$budget->code} - {$budget->name} ({$budget->fiscal_year}), ".__('tersedia :amount', ['amount' => $budget->available()->format()]))
            ->all();
    }

    /** @return Collection<int, ProcurementPlanItem> */
    public function planItems(): Collection
    {
        return $this->planItems ??= ProcurementPlanItem::query()->withApprovedTotal()->with('plan')
            ->whereHas('plan', fn (Builder $plan) => $plan->where('division_id', $this->divisionId))
            ->where(fn (Builder $query) => $query->whereHas('plan', fn (Builder $plan) => $plan->where('status', PlanStatus::Active)->where('fiscal_year', '>=', $this->year()))->orWhereIn('id', $this->planItemIds))
            ->orderBy('planned_month')->orderBy('name')->get()->toBase()->keyBy('id');
    }

    public function planItem(mixed $id): ?ProcurementPlanItem
    {
        return $this->planItems()->get((int) $id);
    }

    /** @return array<int, string> */
    public function planItemOptions(): array
    {
        return $this->planItems()->map(fn (ProcurementPlanItem $item): string => ProcurementPlanItem::months()[$item->planned_month]." {$item->plan?->fiscal_year}: {$item->name}, ".__('sisa :amount', ['amount' => $item->remaining()->format()]))->all();
    }

    /** @return array<int, string> */
    public function categories(): array
    {
        return $this->categories ??= Category::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
    }

    /** @return array<int, string> */
    public function units(): array
    {
        return $this->units ??= Unit::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
    }

    /** @return array<int, string> */
    public function taxes(): array
    {
        return $this->taxes ??= Tax::query()->where('kind', TaxKind::Addition)->validOn(now(app(Settings::class)->timezone())->toDateString())->orderBy('name')->pluck('name', 'id')->all();
    }

    /** @return array<int, string> */
    public function searchCatalog(string $search): array
    {
        return Item::query()->where('is_active', true)
            ->where(fn (Builder $query) => $query->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"))
            ->orderBy('name')->limit(50)->pluck('name', 'id')->all();
    }

    public function catalogLabel(mixed $id): ?string
    {
        return blank($id) ? null : $this->catalogLabels[(int) $id] ??= (string) Item::query()->whereKey($id)->value('name');
    }
}
