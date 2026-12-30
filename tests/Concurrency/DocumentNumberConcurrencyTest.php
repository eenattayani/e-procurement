<?php

use App\Domain\Administration\Actions\SyncReferenceData;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

$clean = function (): void {
    DB::table('document_sequences')->delete();
    DB::table('issued_document_numbers')->delete();
};

beforeEach(function () use ($clean) {
    // Tanpa RefreshDatabase karena proses lain harus melihat data yang sudah di-commit.
    $this->artisan('migrate', ['--force' => true]);
    app(SyncReferenceData::class)->execute();
    $clean();
});

afterEach($clean);

it('menerbitkan nomor unik dan berurutan saat banyak proses berebut', function () {
    $start = microtime(true) + 4;
    $env = [
        'APP_ENV' => 'testing',
        'CACHE_STORE' => 'array',
        'DB_DATABASE' => DB::connection()->getDatabaseName(),
    ];

    $processes = array_map(function () use ($start, $env): Process {
        $process = new Process([PHP_BINARY, base_path('tests/Fixtures/issue-numbers.php'), (string) $start, '15'], base_path(), $env, null, 60);
        $process->start();

        return $process;
    }, range(1, 4));

    $numbers = [];

    foreach ($processes as $process) {
        expect($process->wait())->toBe(0, $process->getErrorOutput().$process->getOutput());
        $numbers = [...$numbers, ...array_filter(array_map(trim(...), explode("\n", $process->getOutput())))];
    }

    sort($numbers);
    $sequences = array_map(fn (string $number): int => (int) substr($number, -4), $numbers);

    expect($numbers)->toHaveCount(60)->and($sequences)->toBe(range(1, 60));
});
