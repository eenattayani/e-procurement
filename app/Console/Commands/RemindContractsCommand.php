<?php

namespace App\Console\Commands;

use App\Domain\Contract\Actions\SendContractReminders;
use Illuminate\Console\Command;

class RemindContractsCommand extends Command
{
    protected $signature = 'contracts:remind';

    protected $description = 'Mengingatkan pengelola tentang kontrak yang akan berakhir';

    public function handle(SendContractReminders $action): int
    {
        $this->info(__(':count pengingat dikirim.', ['count' => $action->execute()]));

        return self::SUCCESS;
    }
}
