<?php

namespace App\Console\Commands;

use App\Support\Backup\RestoreVerifier;
use Illuminate\Console\Command;

class VerifyRestoreCommand extends Command
{
    protected $signature = 'backup:verify-restore';

    protected $description = 'Memeriksa database dan berkas hasil pemulihan tanpa mengubah apa pun';

    public function handle(RestoreVerifier $verifier): int
    {
        $results = $verifier->run();
        $this->table([__('Pemeriksaan'), __('Hasil'), __('Keterangan')], array_map(fn (array $row): array => [$row['check'], $row['passed'] ? __('Lulus') : __('GAGAL'), $row['detail']], $results));

        if (in_array(false, array_column($results, 'passed'), true)) {
            $this->error(__('Pemulihan belum dapat dipakai.'));

            return self::FAILURE;
        }

        $this->info(__('Pemulihan lengkap.'));

        return self::SUCCESS;
    }
}
