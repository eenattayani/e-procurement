<?php

namespace App\Console\Commands;

use App\Domain\Reporting\Actions\PruneReportExports;
use Illuminate\Console\Command;

class PruneReportExportsCommand extends Command
{
    protected $signature = 'reports:prune-exports';

    protected $description = 'Hapus hasil ekspor laporan yang melewati masa simpan';

    public function handle(PruneReportExports $action): int
    {
        $this->info(__(':count hasil ekspor dihapus.', ['count' => $action->execute()]));

        return self::SUCCESS;
    }
}
