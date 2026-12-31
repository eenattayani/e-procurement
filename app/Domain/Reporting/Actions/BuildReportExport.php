<?php

namespace App\Domain\Reporting\Actions;

use App\Domain\Reporting\Enums\ExportStatus;
use App\Domain\Reporting\Models\ReportExport;
use App\Domain\Reporting\ReportExportWriter;
use App\Support\Actions\Action;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Files\StorePrivateFile;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;

/**
 * Dipanggil langsung atau oleh antrean. Hak pemohon diperiksa lagi karena dapat dicabut selama menunggu.
 * Ekspor yang sudah selesai tidak dibuat ulang.
 */
class BuildReportExport extends Action
{
    public function __construct(private readonly ReportExportWriter $writer, private readonly StorePrivateFile $files) {}

    public function execute(ReportExport $export): ReportExport
    {
        $user = $export->user()->firstOrFail();

        return $this->transact($user, function () use ($export, $user): ReportExport {
            // Semua halaman data dibaca dalam satu transaksi, sehingga isinya dari satu saat yang sama.
            $export = ReportExport::query()->lockForUpdate()->findOrFail($export->id);

            if ($export->status !== ExportStatus::Queued) {
                return $export;
            }

            $definition = $export->definition() ?? throw new BusinessRuleException(__('Laporan ini tidak tersedia lagi.'));

            if (! $definition->canView($user)) {
                throw new AuthorizationException(__('Anda tidak berhak melihat laporan ini.'));
            }

            [$path, $rows] = $this->writer->write($definition, $user, $export->filter(), $export->format);

            try {
                $name = Str::slug($definition->label()).'-'.now($this->writer->timezone())->format('Ymd-Hi').'.'.$export->format->value;
                $this->files->generatedFile($user, $path, $name, 'exports', $export, $export->format->fileType());
            } finally {
                @unlink($path);
            }

            $export->forceFill(['status' => ExportStatus::Completed, 'row_count' => $rows, 'completed_at' => now()])->save();

            return $export;
        });
    }
}
