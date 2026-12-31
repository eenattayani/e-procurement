<?php

namespace App\Domain\Reporting\Jobs;

use App\Domain\Reporting\Actions\BuildReportExport;
use App\Domain\Reporting\Actions\FailReportExport;
use App\Domain\Reporting\Enums\ExportStatus;
use App\Domain\Reporting\Models\ReportExport;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class GenerateReportExport implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $backoff = 30;

    /** Harus di bawah retry_after di config/queue.php agar tidak dikerjakan dua worker sekaligus. */
    public int $timeout = 600;

    public bool $failOnTimeout = true;

    public function __construct(public readonly int $exportId) {}

    public function handle(BuildReportExport $build): void
    {
        $export = ReportExport::query()->find($this->exportId);

        if ($export === null || $export->status !== ExportStatus::Queued) {
            return;
        }

        try {
            $export = $build->execute($export);
        } catch (BusinessRuleException|AuthorizationException $exception) {
            // Mengulang tidak mengubah hasilnya.
            app(FailReportExport::class)->execute($export, $exception);

            return;
        }

        $export->user->notify(new TemplatedNotification(TemplateCode::ReportExportReady, [
            'laporan' => $export->label(), 'format' => $export->format->label(), 'baris' => number_format((int) $export->row_count, 0, ',', '.'),
        ], route('filament.admin.pages.report-exports'), __('Unduh')));
    }

    public function failed(?Throwable $exception): void
    {
        $export = ReportExport::query()->find($this->exportId);

        if ($export !== null) {
            app(FailReportExport::class)->execute($export, $exception);
        }
    }
}
