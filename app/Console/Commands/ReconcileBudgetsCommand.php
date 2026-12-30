<?php

namespace App\Console\Commands;

use App\Domain\Budget\BudgetLedger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ReconcileBudgetsCommand extends Command
{
    protected $signature = 'budget:reconcile';

    protected $description = 'Membandingkan saldo anggaran dengan jumlah mutasinya, tanpa memperbaiki';

    public function handle(BudgetLedger $ledger): int
    {
        $discrepancies = $ledger->discrepancies();

        if ($discrepancies === []) {
            $this->info(__('Semua saldo anggaran cocok dengan mutasinya.'));

            return self::SUCCESS;
        }

        Log::error('Saldo anggaran tidak cocok dengan mutasinya.', $discrepancies);
        $this->table([__('ID'), __('Kode'), __('Saldo'), __('Tercatat'), __('Jumlah mutasi')], $discrepancies);

        return self::FAILURE;
    }
}
