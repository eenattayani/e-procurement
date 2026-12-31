<?php

namespace App\Domain\Reporting\Actions;

use App\Domain\Reporting\Enums\ExportStatus;
use App\Domain\Reporting\Models\ReportExport;
use App\Support\Actions\Action;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Throwable;

/** Menandai ekspor antrean yang gagal dan memberi tahu pemohon. Galat teknis hanya masuk log. */
class FailReportExport extends Action
{
    public function execute(ReportExport $export, ?Throwable $cause = null, bool $notify = true): void
    {
        $reason = $cause instanceof BusinessRuleException || $cause instanceof AuthorizationException ? $cause->getMessage() : __('Terjadi gangguan saat menyusun berkas. Coba lagi atau persempit saringannya.');

        $this->transact(null, function () use ($export, $reason, $notify): void {
            $export = ReportExport::query()->lockForUpdate()->findOrFail($export->id);

            if ($export->status !== ExportStatus::Queued) {
                return;
            }

            $export->forceFill(['status' => ExportStatus::Failed, 'error' => mb_substr($reason, 0, 500), 'completed_at' => now()])->save();

            if ($notify) {
                $export->user->notify(new TemplatedNotification(TemplateCode::ReportExportFailed, ['laporan' => $export->label(), 'alasan' => $reason], route('filament.admin.pages.report-exports'), __('Buka ekspor')));
            }
        });
    }
}
