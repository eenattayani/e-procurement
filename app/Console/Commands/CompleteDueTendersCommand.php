<?php

namespace App\Console\Commands;

use App\Domain\Tendering\Actions\CompleteDueTenders;
use Illuminate\Console\Command;

class CompleteDueTendersCommand extends Command
{
    protected $signature = 'tenders:complete-due';

    protected $description = 'Menyelesaikan tender yang masa sanggahnya habis dan semua sanggahannya terjawab';

    public function handle(CompleteDueTenders $action): int
    {
        $this->info(__(':count tender selesai.', ['count' => $action->execute()]));

        return self::SUCCESS;
    }
}
