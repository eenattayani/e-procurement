<?php

use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Requisition\Models\PurchaseRequisition;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;

/** TRUNCATE karena mutasi anggaran dan audit dijaga trigger sehingga tidak dapat dihapus baris demi baris. */
$clean = function (): void {
    $connection = DB::connection();
    expect($connection->getDatabaseName())->toStartWith('eprocurement_test');
    Schema::withoutForeignKeyConstraints(function () use ($connection): void {
        foreach (array_diff(Schema::getTableListing($connection->getDatabaseName(), schemaQualified: false), ['migrations']) as $table) {
            if ($connection->table($table)->exists()) {
                $connection->table($table)->truncate();
            }
        }
    });
    $this->seed();
};

// Tanpa RefreshDatabase karena proses lain harus melihat data yang sudah di-commit.
beforeEach(function () use ($clean) {
    $this->artisan('migrate', ['--force' => true]);
    $clean->call($this);
    $this->office = new Workplace;
    $this->budget = $this->office->budget('10000000');
});

afterEach($clean);

/**
 * Menjalankan keputusan pada saat yang sama di proses terpisah.
 *
 * @param  list<int>  $steps
 * @return list<string>
 */
function decideTogether(int $userId, array $steps): array
{
    $start = (string) (microtime(true) + 6);
    $env = ['APP_ENV' => 'testing', 'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array', 'DB_DATABASE' => DB::connection()->getDatabaseName()];
    $processes = array_map(function (int $step) use ($start, $userId, $env): Process {
        $process = new Process([PHP_BINARY, base_path('tests/Fixtures/decide-approval.php'), $start, (string) $userId, (string) $step], base_path(), $env, null, 60);
        $process->start();

        return $process;
    }, $steps);

    return array_map(function (Process $process): string {
        expect($process->wait())->toBe(0, $process->getErrorOutput().$process->getOutput());

        return trim($process->getOutput());
    }, $processes);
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
