<?php

use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Requisition\Models\PurchaseRequisition;

// Tanpa RefreshDatabase karena proses lain harus melihat data yang sudah di-commit.
beforeEach(function () {
    $this->artisan('migrate', ['--force' => true]);
    wipeTestDatabase();
    $this->office = new Workplace;
    $this->budget = $this->office->budget('10000000');
});

afterEach(fn () => wipeTestDatabase());

/** @param list<int> $steps
 * @return list<string> */
function decideTogether(int $userId, array $steps): array
{
    return runTogether('decide-approval.php', array_map(fn (int $step): array => [(string) $userId, (string) $step], $steps));
}

it('tidak memakai anggaran ganda saat beberapa PR disetujui bersamaan', function () {
    $requisitions = array_map(fn (): PurchaseRequisition => $this->office->submitted($this->budget, '4000000'), range(1, 4));
    $results = decideTogether($this->office->head->id, array_map(fn (PurchaseRequisition $requisition): int => currentStep($requisition)->id, $requisitions));

    // Sisa Rp10 juta hanya cukup untuk dua PR Rp4 juta.
    expect(array_count_values(array_map(fn (string $result): string => explode(':', $result)[0], $results)))->toEqualCanonicalizing(['disetujui' => 2, 'ditolak' => 2])
        ->and($this->budget->refresh()->reserved)->toBe('8000000.00')
        ->and(PurchaseRequisition::query()->where('status', RequisitionStatus::Approved)->count())->toBe(2)
        ->and(PurchaseRequisition::query()->where('status', RequisitionStatus::Submitted)->count())->toBe(2)
        ->and($this->budget->entries()->where('type', 'reserve')->count())->toBe(2);
    $this->artisan('budget:reconcile')->assertSuccessful();
});

it('hanya menerima satu keputusan untuk tingkat yang sama', function () {
    $requisition = $this->office->submitted($this->budget, '4000000');
    $results = decideTogether($this->office->head->id, array_fill(0, 4, currentStep($requisition)->id));

    expect(array_keys($results, 'disetujui', true))->toHaveCount(1)->and($this->budget->refresh()->reserved)->toBe('4000000.00')->and($this->budget->entries()->where('type', 'reserve')->count())->toBe(1);
});
