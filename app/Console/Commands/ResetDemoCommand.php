<?php

namespace App\Console\Commands;

use App\Support\Demo\DemoMode;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;
use Illuminate\Contracts\Queue\ClearableQueue;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Mengosongkan database dan berkas instalasi peragaan, lalu mengisinya lagi.
 * Bila gagal di tengah jalan, aplikasi tetap dalam pemeliharaan dan dicoba lagi pada jadwal berikutnya.
 */
class ResetDemoCommand extends Command
{
    protected $signature = 'demo:reset {--force : Jalankan tanpa konfirmasi}';

    protected $description = 'Kembalikan data demo seperti semula. Menghapus semua data instalasi peragaan';

    public function handle(DemoMode $demo): int
    {
        if (! $demo->isEnabled()) {
            $this->error(__('Ditolak: DEMO_MODE mati.'));

            return self::FAILURE;
        }

        if (! $demo->canReset()) {
            $this->error(__('Ditolak: database ini berisi akun yang tidak dibuat DemoSeeder.'));

            return self::FAILURE;
        }

        try {
            DemoSeeder::password();
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm(__('Semua data dan berkas di instalasi ini akan dihapus. Lanjutkan?'))) {
            return self::FAILURE;
        }

        $this->callSilent('down', ['--retry' => 60]);
        $this->mustCall('migrate:fresh', ['--force' => true]);
        $this->mustCall('cache:clear');
        // Pengaturan dan status modul lama masih tersimpan di memori proses ini.
        app()->forgetScopedInstances();
        $this->mustCall('db:seed', ['--force' => true]);

        // Tanda ditulis sebelum datanya, sehingga reset yang terputus tetap dapat diulang.
        app(DemoMode::class)->mark();
        $this->clearFiles();
        $queue = Queue::connection();

        if ($queue instanceof ClearableQueue) {
            $queue->clear(config('queue.connections.'.config('queue.default').'.queue', 'default'));
        }

        $this->mustCall('db:seed', ['--class' => DemoSeeder::class, '--force' => true]);
        $this->callSilent('queue:restart');
        $this->callSilent('up');
        $this->info(__('Data demo sudah kembali seperti semula.'));

        return self::SUCCESS;
    }

    /** @param array<string, mixed> $arguments */
    private function mustCall(string $command, array $arguments = []): void
    {
        if ($this->call($command, $arguments) !== self::SUCCESS) {
            throw new RuntimeException("Reset demo berhenti: {$command} gagal.");
        }
    }

    private function clearFiles(): void
    {
        $disk = Storage::disk('private');

        foreach ($disk->directories() as $directory) {
            $disk->deleteDirectory($directory);
        }
    }
}
