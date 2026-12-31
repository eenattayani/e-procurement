<?php

namespace App\Domain\Installation\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Installation\Enums\ImportType;
use App\Domain\Installation\Imports\ImportSheet;
use App\Domain\Installation\Imports\RowRunner;
use App\Support\Actions\Action;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Files\FileType;
use App\Support\Files\StorePrivateFile;
use App\Support\Imports\ImportBatch;
use App\Support\Imports\ImportStatus;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Memeriksa berkas tanpa menyimpan datanya. Setiap baris benar-benar dijalankan lewat Action yang sama dengan impor,
 * lalu semuanya dibatalkan. Hasilnya pasti sama dengan impor sebenarnya, termasuk data ganda di dalam satu berkas.
 */
class PreviewImport extends Action
{
    public function __construct(private readonly ImportSheet $sheet, private readonly RowRunner $runner, private readonly StorePrivateFile $storeFile) {}

    public function execute(User $actor, ImportType $type, mixed $file): ImportBatch
    {
        if (! $type->isAllowedFor($actor)) {
            throw new AuthorizationException;
        }

        if (! $file instanceof UploadedFile) {
            throw ValidationException::withMessages(['file' => __('Pilih berkas Excel lebih dulu.')]);
        }

        return $this->transact($actor, function () use ($actor, $type, $file): ImportBatch {
            $batch = (new ImportBatch)->forceFill(['type' => $type->value, 'status' => ImportStatus::Preview, 'created_by' => $actor->id]);
            $batch->save();

            // Jenis dan ukuran berkas diperiksa di sini, sebelum isinya dibaca.
            $this->storeFile->execute($actor, $file, 'import', $batch, [FileType::Xlsx]);
            $rows = $this->sheet->read($type, $file->getRealPath());

            if ($rows === []) {
                throw new BusinessRuleException(__('Berkas tidak berisi data.'));
            }

            $failures = $this->rehearse($actor, $type, $rows);

            foreach ($failures as $number => $errors) {
                $batch->failures()->create(['row_number' => $number, 'payload' => $rows[$number], 'errors' => $errors]);
            }

            $batch->forceFill(['total' => count($rows), 'success' => count($rows) - count($failures), 'failed' => count($failures)])->save();
            Audit::record('import.previewed', $batch, new: ['type' => $type->value, 'total' => $batch->total, 'failed' => $batch->failed]);

            return $batch;
        });
    }

    /**
     * @param  array<int, array<string, string>>  $rows
     * @return array<int, list<string>>
     */
    private function rehearse(User $actor, ImportType $type, array $rows): array
    {
        $importer = $type->importer();
        $failures = [];
        $hasher = Hash::driver();
        $isBcrypt = config('hashing.driver', 'bcrypt') === 'bcrypt';

        // Berkas maksimum memerlukan belasan detik, sedangkan batas bawaan PHP di web hanya 30 detik.
        // Seeder dan antrean berjalan tanpa batas, dan batasnya tidak boleh dipasang di sana.
        if (($limit = (int) ini_get('max_execution_time')) > 0 && $limit < 180) {
            set_time_limit(180);
        }
        DB::beginTransaction();

        try {
            // Kata sandi acak pada akun percobaan ikut dibatalkan, sehingga tidak perlu hash yang lambat.
            if ($isBcrypt) {
                $hasher->setRounds(4);
            }

            foreach ($rows as $number => $row) {
                $errors = $this->runner->run($actor, $importer, $row);

                if ($errors !== []) {
                    $failures[$number] = $errors;
                }
            }
        } finally {
            if ($isBcrypt) {
                $hasher->setRounds((int) config('hashing.bcrypt.rounds', 12));
            }

            DB::rollBack();
        }

        return $failures;
    }
}
