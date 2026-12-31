<?php

namespace App\Domain\Installation\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Installation\Enums\ImportType;
use App\Domain\Installation\Imports\Importer;
use App\Domain\Installation\Imports\ImportSheet;
use App\Domain\Installation\Imports\RowRunner;
use App\Support\Audit\Audit;
use App\Support\Imports\ImportBatch;
use App\Support\Imports\ImportStatus;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Auth\Access\AuthorizationException;

/** Dipanggil antrean. Setiap baris disimpan bersama penandanya, sehingga pengulangan tidak menggandakan data. */
class ProcessImport extends ImportAction
{
    public function __construct(private readonly ImportSheet $sheet, private readonly RowRunner $runner) {}

    public function execute(ImportBatch $batch): ImportBatch
    {
        $actor = $batch->starter;
        $type = ImportType::from($batch->type);

        // Hak dapat dicabut selama impor menunggu di antrean.
        if ($actor === null || ! $type->isAllowedFor($actor)) {
            throw new AuthorizationException(__('Anda tidak lagi berhak mengimpor data ini.'));
        }

        $importer = $type->importer();

        foreach ($this->sheet->stored($batch) as $number => $row) {
            if ($number > $batch->processed_row && ! $this->row($actor, $batch, $importer, $number, $row)) {
                return $batch->refresh();
            }
        }

        return $this->transact($actor, function () use ($actor, $type, $batch): ImportBatch {
            $batch = $this->lock($batch);

            if ($batch->status === ImportStatus::Queued) {
                $this->transition($batch, ImportStatus::Completed);
                $batch->forceFill(['completed_at' => now()])->save();
                Audit::record('import.completed', $batch, new: ['type' => $batch->type, 'success' => $batch->success, 'failed' => $batch->failed]);
                $actor->notify(new TemplatedNotification(TemplateCode::ImportCompleted, [
                    'jenis' => $type->label(), 'masuk' => (string) $batch->success, 'gagal' => (string) $batch->failed,
                ], route('filament.admin.resources.data-imports.view', $batch), __('Buka impor')));
            }

            return $batch;
        });
    }

    /**
     * @param  array<string, string>  $row
     * @return bool Salah bila impor ini sudah dihentikan proses lain
     */
    private function row(User $actor, ImportBatch $batch, Importer $importer, int $number, array $row): bool
    {
        return $this->transact($actor, function () use ($actor, $batch, $importer, $number, $row): bool {
            $batch = $this->lock($batch);

            if ($batch->status !== ImportStatus::Queued) {
                return false;
            }

            if ($batch->processed_row >= $number) {
                return true;
            }

            $errors = $this->runner->run($actor, $importer, $row);

            if ($errors !== []) {
                $batch->failures()->create(['row_number' => $number, 'payload' => $row, 'errors' => $errors]);
            }

            $batch->forceFill([
                'processed_row' => $number, 'success' => $batch->success + ($errors === [] ? 1 : 0), 'failed' => $batch->failed + ($errors === [] ? 0 : 1),
            ])->save();

            return true;
        });
    }
}
