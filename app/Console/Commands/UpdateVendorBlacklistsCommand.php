<?php

namespace App\Console\Commands;

use App\Domain\Vendor\Actions\UpdateVendorBlacklists;
use Illuminate\Console\Command;

class UpdateVendorBlacklistsCommand extends Command
{
    protected $signature = 'vendors:update-blacklists';

    protected $description = 'Memulai dan mengakhiri blacklist vendor sesuai tanggalnya';

    public function handle(UpdateVendorBlacklists $action): int
    {
        $this->info(__(':started blacklist dimulai, :ended berakhir.', $action->execute()));

        return self::SUCCESS;
    }
}
