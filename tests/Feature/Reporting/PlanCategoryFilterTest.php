<?php

use App\Domain\Master\Models\Category;
use App\Domain\Planning\Models\ProcurementPlanItem;
use App\Domain\Planning\PlanRealization;
use App\Domain\Reporting\ReportFilter;
use App\Domain\Reporting\ReportRegistry;
use App\Filament\Admin\Pages\PlanRealizationReport;
use Tests\Market;

use function Pest\Livewire\livewire;

/** Kategori induk mencakup seluruh turunannya, sama seperti laporan lain (K-138, audit A-06). */
it('memuat kategori turunan di ekspor, ringkasan bulanan, dan layar rencana', function () {
    $market = new Market(1);
    $parent = Category::factory()->create();
    $child = Category::factory()->create(['parent_id' => $parent->id]);
    $grandchild = Category::factory()->create(['parent_id' => $child->id]);
    $plan = $market->office->activePlan([['category_id' => $child->id], ['category_id' => $grandchild->id]]);
    $finance = $market->office->finance;
    $rows = fn (int $category): int => app(ReportRegistry::class)->find('plan-realization')->totals($finance, new ReportFilter(categoryId: $category))['rows'];
    $planned = fn (int $category): string => array_reduce(app(PlanRealization::class)->monthly($finance, $plan->fiscal_year, null, $category), fn (string $sum, array $row): string => bcadd($sum, $row['planned']->amount, 2), '0');
    $total = fn (array $categories): string => bcadd((string) ProcurementPlanItem::query()->whereIn('category_id', $categories)->sum('estimated_amount'), '0', 2);

    expect([$rows($parent->id), $rows($child->id), $rows($grandchild->id), $rows($market->category->id)])->toBe([2, 2, 1, 0])
        ->and($planned($parent->id))->toBe($total([$child->id, $grandchild->id]))
        ->and($planned($grandchild->id))->toBe($total([$grandchild->id]));

    actingInAdmin($finance);
    livewire(PlanRealizationReport::class)->filterTable('fiscal_year', $plan->fiscal_year)->filterTable('category_id', $parent->id)
        ->assertCanSeeTableRecords($plan->items()->get())->filterTable('category_id', $market->category->id)->assertCanNotSeeTableRecords($plan->items()->get());
});
