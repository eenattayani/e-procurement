<?php

namespace App\Domain\Reporting\Actions;

use App\Domain\Reporting\Models\ReportExport;
use App\Support\Actions\Action;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Menghapus hasil ekspor yang melewati masa simpan. Jejak siapa mengekspor apa tetap ada di audit. */
class PruneReportExports extends Action
{
    public function __construct(private readonly Settings $settings) {}

    public function execute(): int
    {
        $limit = now()->subDays($this->settings->integer('reports.retention_days'));
        $count = 0;

        foreach (ReportExport::query()->where('created_at', '<', $limit)->with('file')->lazyById(100) as $export) {
            $this->transact(null, function () use ($export): void {
                $file = $export->file;
                $file?->delete();
                $export->delete();

                if ($file !== null) {
                    DB::afterCommit(fn () => Storage::disk($file->disk)->delete($file->path));
                }
            });
            $count++;
        }

        return $count;
    }
}
