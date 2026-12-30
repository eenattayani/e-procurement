<?php

namespace App\Console\Commands;

use App\Domain\Sourcing\Actions\CloseDuePackages;
use Illuminate\Console\Command;

class CloseDuePackagesCommand extends Command
{
    protected $signature = 'sourcing:close-due';

    protected $description = 'Menutup RFQ dan tender yang batas waktunya sudah lewat dan memberi tahu petugasnya';

    public function handle(CloseDuePackages $action): int
    {
        $this->info(__(':count paket ditutup.', ['count' => $action->execute()]));

        return self::SUCCESS;
    }
}
