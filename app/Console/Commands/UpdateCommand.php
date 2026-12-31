<?php

namespace App\Console\Commands;

use App\Domain\Installation\Actions\RecordUpdate;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Modules\Modules;
use App\Support\Settings\Settings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class UpdateCommand extends Command
{
    protected $signature = 'app:update';

    protected $description = 'Memperbarui database setelah kode versi baru dipasang. Data dan pengaturan klien dipertahankan';

    public function handle(RecordUpdate $update, Settings $settings, Modules $modules): int
    {
        try {
            // Diperiksa sebelum migrasi. Tabelnya belum ada pada instalasi sebelum versi 0.7.
            if (Schema::hasTable('installations')) {
                $update->ensureNotDowngrade();
            }

            if ($this->call('migrate', ['--force' => true]) !== self::SUCCESS) {
                return self::FAILURE;
            }

            $result = $update->execute();
        } catch (BusinessRuleException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $settings->flush();
        $modules->flush();
        // Worker yang masih berjalan memakai kode lama sampai dimulai ulang.
        $this->call('queue:restart');

        $this->info(match (true) {
            $result['from'] === null => "Database siap untuk versi {$result['to']}. Buka /install untuk memasang aplikasi.",
            $result['from'] === $result['to'] => "Versi {$result['to']} sudah terpasang. Data referensi diperiksa ulang.",
            default => "Diperbarui dari versi {$result['from']} ke {$result['to']}.",
        });

        return self::SUCCESS;
    }
}
