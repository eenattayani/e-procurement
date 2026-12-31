<?php

namespace App\Console\Commands;

use App\Domain\Contract\Actions\ExpireContracts;
use Illuminate\Console\Command;

class ExpireContractsCommand extends Command
{
    protected $signature = 'contracts:expire';

    protected $description = 'Menandai kontrak yang masa berlakunya sudah lewat';

    public function handle(ExpireContracts $action): int
    {
        $this->info(__(':count kontrak berakhir.', ['count' => $action->execute()]));

        return self::SUCCESS;
    }
}
