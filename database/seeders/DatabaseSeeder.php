<?php

namespace Database\Seeders;

use App\Domain\Administration\Actions\SyncReferenceData;
use Illuminate\Database\Seeder;

/** Hanya data referensi. Tidak pernah membuat akun atau data demo (PRD 9.4). */
class DatabaseSeeder extends Seeder
{
    public function run(SyncReferenceData $sync): void
    {
        $sync->execute();
    }
}
