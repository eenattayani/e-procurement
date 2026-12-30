<?php

namespace App\Domain\Budget\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Budget\BudgetLedger;
use App\Domain\Budget\Enums\BudgetEntryType;
use App\Domain\Budget\Models\Budget;
use App\Support\Actions\Action;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Money\Money;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/** Menetapkan total alokasi baru. Selisihnya dibukukan sebagai satu mutasi. */
class AllocateBudget extends Action
{
    public function __construct(private readonly BudgetLedger $ledger) {}

    /** @param mixed $allocated Total alokasi setelah perubahan, bukan tambahannya */
    public function execute(User $actor, Budget $budget, mixed $allocated, ?string $reason): Budget
    {
        $this->authorize($actor, 'update', $budget);

        $validated = Validator::make(['allocated' => $allocated, 'reason' => $reason], [
            'allocated' => ['required', 'numeric', 'decimal:0,2', 'between:0,9999999999999999'],
            'reason' => ['required', 'string', 'max:500'],
        ], attributes: ['allocated' => __('Alokasi'), 'reason' => __('Alasan')])->validate();

        return $this->transact($actor, function () use ($budget, $validated): Budget {
            $budget = $this->ledger->lock([$budget->id])->firstOrFail();
            $target = Money::of((string) $validated['allocated']);
            $current = Money::of($budget->allocated);

            if ($target->equals($current)) {
                return $budget;
            }

            if ($target->compare($current) < 0 && $target->compare($budget->used()) < 0) {
                throw new BusinessRuleException(__('Alokasi tidak boleh lebih kecil dari yang sudah terpakai, yaitu :used.', ['used' => $budget->used()->format()]));
            }

            $this->ledger->post($budget->id, BudgetEntryType::Allocation, ['allocated' => $target->subtract($current)], $budget, 'allocation:'.Str::ulid(), reason: $validated['reason']);
            Audit::record('budget.allocated', $budget, ['allocated' => $current->amount], ['allocated' => $target->amount], ['note' => $validated['reason']]);

            return $budget->refresh();
        });
    }
}
