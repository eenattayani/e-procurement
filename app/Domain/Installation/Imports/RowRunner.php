<?php

namespace App\Domain\Installation\Imports;

use App\Domain\Administration\Models\User;
use App\Support\Exceptions\BusinessRuleException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Satu baris, satu savepoint. Baris yang ditolak tidak meninggalkan data setengah jadi. */
class RowRunner
{
    /**
     * @param  array<string, string>  $row
     * @return list<string> Alasan gagal. Kosong berarti tersimpan.
     */
    public function run(User $actor, Importer $importer, array $row): array
    {
        try {
            DB::transaction(fn () => $importer->import($actor, $row));

            return [];
        } catch (ValidationException $exception) {
            return array_values(array_unique(array_map(fn (array $messages): string => $messages[0], $exception->errors())));
        } catch (BusinessRuleException $exception) {
            return [$exception->getMessage()];
        }
    }
}
