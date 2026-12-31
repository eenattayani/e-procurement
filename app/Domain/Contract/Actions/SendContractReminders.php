<?php

namespace App\Domain\Contract\Actions;

use App\Domain\Contract\ContractNotifier;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Models\Contract;
use App\Support\Audit\Audit;
use App\Support\Settings\Settings;
use App\Support\Templates\TemplateCode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Dijalankan harian. Satu pengingat per ambang. Ambang yang terlewat saat jadwal mati tetap dikirim setelahnya. */
class SendContractReminders extends ContractAction
{
    public function __construct(private readonly Settings $settings, private readonly ContractNotifier $notifier) {}

    /** @return int Jumlah pengingat yang dikirim */
    public function execute(): int
    {
        $thresholds = array_map(intval(...), explode(',', $this->settings->string('contract.reminder_days')));
        sort($thresholds);
        $today = CarbonImmutable::parse(Contract::today(), 'UTC');
        $sent = 0;

        Contract::query()->where('status', ContractStatus::Active)
            ->whereBetween('ends_at', [$today->toDateString(), $today->addDays(max($thresholds))->toDateString()])
            ->chunkById(200, function ($contracts) use ($thresholds, &$sent): void {
                foreach ($contracts as $contract) {
                    $threshold = collect($thresholds)->first(fn (int $days): bool => $days >= $contract->daysLeft());
                    $sent += $threshold !== null && $this->remind($contract, $threshold) ? 1 : 0;
                }
            });

        return $sent;
    }

    private function remind(Contract $contract, int $threshold): bool
    {
        return $this->transact(null, function () use ($contract, $threshold): bool {
            $isFirst = DB::table('contract_reminders')->insertOrIgnore([
                'contract_id' => $contract->id, 'ends_at' => $contract->ends_at->toDateString(), 'days_before' => $threshold, 'sent_at' => now(),
            ]) === 1;

            if ($isFirst) {
                $this->notifier->managers($contract, TemplateCode::ContractExpiring, ['sisa_hari' => (string) $contract->daysLeft()]);
                Audit::record('contract.reminded', $contract, properties: ['note' => __('Sisa :days hari', ['days' => $contract->daysLeft()])]);
            }

            return $isFirst;
        });
    }
}
