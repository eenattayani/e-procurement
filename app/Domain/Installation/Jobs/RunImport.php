<?php

namespace App\Domain\Installation\Jobs;

use App\Domain\Installation\Actions\FailImport;
use App\Domain\Installation\Actions\ProcessImport;
use App\Support\Imports\ImportBatch;
use App\Support\Imports\ImportStatus;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class RunImport implements ShouldQueue
{
    use Queueable;

    /** Tidak diulang otomatis. Pengguna melanjutkannya sendiri setelah melihat penyebabnya. */
    public int $tries = 1;

    /** Harus di bawah retry_after di config/queue.php. */
    public int $timeout = 600;

    public bool $failOnTimeout = true;

    public function __construct(public readonly int $batchId) {}

    public function handle(ProcessImport $process): void
    {
        $batch = ImportBatch::query()->find($this->batchId);

        if ($batch?->status === ImportStatus::Queued) {
            $process->execute($batch);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $batch = ImportBatch::query()->find($this->batchId);

        if ($batch !== null) {
            app(FailImport::class)->execute($batch, $exception);
        }
    }
}
