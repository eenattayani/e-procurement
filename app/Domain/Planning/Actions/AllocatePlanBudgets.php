<?php

namespace App\Domain\Planning\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Budget\Actions\AllocateBudget;
use App\Domain\Budget\Actions\SaveBudget;
use App\Domain\Budget\Models\Budget;
use App\Domain\Planning\Enums\PlanStatus;
use App\Domain\Planning\Models\ProcurementPlan;
use App\Domain\Planning\Models\ProcurementPlanItem;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Money\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Finance mengubah rencana yang disetujui menjadi pos anggaran, satu pos per kategori dan sumber anggaran.
 * Nominalnya total alokasi, sehingga aman diulang setelah revisi.
 */
class AllocatePlanBudgets extends PlanAction
{
    public function __construct(private readonly SaveBudget $saveBudget, private readonly AllocateBudget $allocate) {}

    /**
     * Usulan awal untuk formulir Finance.
     *
     * @return list<array{category_id: int, category: string, funding_source: string, planned: string, code: string, allocated: string}>
     */
    public function proposals(ProcurementPlan $plan): array
    {
        $division = $plan->division;

        return $this->groups($plan)->map(function (Collection $items) use ($plan, $division): array {
            /** @var ProcurementPlanItem $first */
            $first = $items->first();
            $budget = $items->map(fn (ProcurementPlanItem $item): ?Budget => $item->budget)->filter()->first();
            $planned = $items->reduce(fn (Money $sum, ProcurementPlanItem $item): Money => $sum->add(Money::of($item->estimated_amount)), Money::zero());

            return [
                'category_id' => $first->category_id,
                'category' => (string) $first->category?->name,
                'funding_source' => $first->funding_source,
                'planned' => $planned->amount,
                'code' => $budget->code ?? Str::upper(Str::limit(implode('-', array_filter([$division?->code, $first->category?->code, Str::slug($first->funding_source), $plan->fiscal_year])), 50, '')),
                'allocated' => $planned->amount,
            ];
        })->values()->all();
    }

    /** @param array<array<string, mixed>> $allocations */
    public function execute(User $actor, ProcurementPlan $plan, array $allocations): ProcurementPlan
    {
        $this->authorize($actor, 'allocate', $plan);

        $validated = Validator::make(['allocations' => $allocations], [
            'allocations' => ['required', 'array'],
            'allocations.*.category_id' => ['required', 'integer'],
            'allocations.*.funding_source' => ['required', 'string', 'max:100'],
            'allocations.*.code' => ['required', 'string', ...$this->codeRules(50), 'distinct'],
            'allocations.*.allocated' => ['required', 'numeric', 'decimal:0,2', 'between:0,9999999999999999'],
        ], attributes: ['allocations.*.code' => __('Kode anggaran'), 'allocations.*.allocated' => __('Alokasi')])->validate()['allocations'];

        return $this->transact($actor, function () use ($actor, $plan, $validated): ProcurementPlan {
            $plan = $this->lock($plan);

            if ($plan->status !== PlanStatus::Active) {
                throw new BusinessRuleException(__('Anggaran hanya dapat dialokasikan dari rencana yang berlaku.'));
            }

            $groups = $this->groups($plan);

            foreach ($validated as $allocation) {
                $items = $groups->get($this->key((int) $allocation['category_id'], $allocation['funding_source']))
                    ?? throw new BusinessRuleException(__('Kategori atau sumber anggaran tidak ada di rencana. Muat ulang halaman.'));

                $budget = $this->budget($actor, $plan, $allocation);
                $items->each(fn (ProcurementPlanItem $item) => $item->forceFill(['budget_id' => $budget->id])->save());
            }

            Audit::record('plan.allocated', $plan);

            return $plan;
        });
    }

    /** @param array<string, mixed> $allocation */
    private function budget(User $actor, ProcurementPlan $plan, array $allocation): Budget
    {
        $budget = Budget::query()->where(['fiscal_year' => $plan->fiscal_year, 'code' => $allocation['code']])->first();
        $reason = __('Alokasi dari rencana :number', ['number' => (string) $plan->number]);

        if ($budget === null) {
            return $this->saveBudget->execute($actor, [
                'fiscal_year' => $plan->fiscal_year, 'division_id' => $plan->division_id, 'category_id' => (int) $allocation['category_id'],
                'code' => $allocation['code'], 'name' => $this->budgetName($plan, (int) $allocation['category_id']), 'funding_source' => $allocation['funding_source'],
                'is_active' => true, 'allocated' => $allocation['allocated'], 'reason' => $reason,
            ]);
        }

        if ($budget->division_id !== $plan->division_id || ! $budget->covers((int) $allocation['category_id'])) {
            throw new BusinessRuleException(__('Kode anggaran :code sudah dipakai divisi atau kategori lain.', ['code' => $budget->code]));
        }

        return $this->allocate->execute($actor, $budget, $allocation['allocated'], $reason);
    }

    private function budgetName(ProcurementPlan $plan, int $categoryId): string
    {
        $item = $plan->items()->with('category')->where('category_id', $categoryId)->firstOrFail();

        return Str::limit($item->category?->name.' '.$plan->division?->name.' '.$plan->fiscal_year, 150, '');
    }

    /** @return Collection<string, Collection<int, ProcurementPlanItem>> */
    private function groups(ProcurementPlan $plan): Collection
    {
        return $plan->items()->with(['category', 'budget'])->orderBy('id')->get()->toBase()
            ->groupBy(fn (ProcurementPlanItem $item): string => $this->key($item->category_id, $item->funding_source));
    }

    private function key(int $categoryId, string $fundingSource): string
    {
        return $categoryId.'|'.Str::lower(trim($fundingSource));
    }
}
