<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Administration\Models\Division;
use App\Domain\Budget\Actions\AllocateBudget;
use App\Domain\Budget\Actions\SaveBudget;
use App\Domain\Budget\Models\Budget;
use App\Domain\Master\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BudgetWriteController
{
    use ResolvesCodes;

    private const array FIELDS = ['fiscal_year', 'code', 'name', 'division_code', 'category_code', 'funding_source', 'allocated', 'reason'];

    public function __construct(private readonly BudgetController $reader) {}

    public function store(Request $request, SaveBudget $save): JsonResponse
    {
        $input = $request->only(self::FIELDS);
        $this->ensureExact($input, ['allocated' => __('Alokasi')]);
        $data = ['is_active' => true, ...$this->resolveCodes($input, ['division' => Division::class, 'category' => Category::class])];
        $budget = $this->withCodeErrors(fn (): Budget => $save->execute($request->user(), $data));

        return new JsonResponse(['data' => $this->reader->detail($budget)], 201);
    }

    /** Menetapkan total alokasi, bukan menambah. Permintaan yang terulang tidak mengubah apa pun. */
    public function allocate(Request $request, int $id, AllocateBudget $allocate): JsonResponse
    {
        $this->ensureExact($request->only('allocated'), ['allocated' => __('Alokasi')]);
        $reason = $request->input('reason');
        $budget = $allocate->execute($request->user(), Budget::query()->findOrFail($id), $request->input('allocated'), is_string($reason) ? $reason : null);

        return new JsonResponse(['data' => $this->reader->detail($budget)]);
    }
}
