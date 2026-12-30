<?php

namespace App\Domain\Budget;

use App\Domain\Administration\Models\User;
use App\Domain\Budget\Enums\BudgetEntryType;
use App\Domain\Budget\Models\Budget;
use App\Domain\Budget\Models\BudgetEntry;
use App\Support\Audit\AuditContext;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Money\Money;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Satu-satunya penulis saldo anggaran. Mutasi dan ringkasannya selalu ditulis dalam transaksi yang sama.
 * Otorisasi dilakukan Action pemanggil terhadap dokumen sumbernya.
 */
class BudgetLedger
{
    public function __construct(private readonly AuditContext $context) {}

    /**
     * Mengunci beberapa anggaran dengan urutan tetap agar dua dokumen tidak saling mengunci.
     *
     * @param  iterable<int>  $ids
     * @return Collection<int, Budget> Berindeks ID
     */
    public function lock(iterable $ids): Collection
    {
        $this->ensureTransaction();

        return Budget::query()->whereKey(collect($ids)->unique()->values()->all())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    /**
     * @param  array<string, Money>  $deltas  Perubahan setiap saldo, boleh negatif
     * @param  string  $key  Kunci idempoten berpola peristiwa:dokumen:versi:baris
     * @param  bool  $allowOverrun  Kelebihan anggaran sudah disetujui Finance
     */
    public function post(int $budgetId, BudgetEntryType $type, array $deltas, Model $source, string $key, ?int $lineId = null, ?string $reason = null, bool $allowOverrun = false): BudgetEntry
    {
        $budget = $this->lock([$budgetId])->firstOrFail();
        $existing = BudgetEntry::query()->where('idempotency_key', $key)->first();

        if ($existing !== null) {
            return $existing;
        }

        $availableBefore = $budget->available();

        foreach ($deltas as $balance => $delta) {
            if (! in_array($balance, Budget::BALANCES, true)) {
                throw new LogicException("Saldo anggaran tidak dikenal: {$balance}");
            }

            $after = Money::of($budget->getAttribute($balance))->add($delta);

            if ($after->isNegative()) {
                throw new BusinessRuleException(__('Mutasi anggaran :code melebihi saldo yang tercatat.', ['code' => $budget->code]));
            }

            $budget->setAttribute($balance, $after->amount);
        }

        $available = $budget->available();

        // Mutasi yang menambah saldo tersedia selalu boleh, walau hasilnya masih negatif.
        if ($available->isNegative() && $available->compare($availableBefore) < 0 && ! $allowOverrun) {
            throw new BusinessRuleException($this->shortageMessage($budget, $availableBefore, $availableBefore->subtract($available)));
        }

        $budget->save();
        $causer = $this->context->actor();

        $entry = (new BudgetEntry)->forceFill([
            'budget_id' => $budget->id,
            'type' => $type,
            ...collect($deltas)->mapWithKeys(fn (Money $delta, string $balance): array => ["delta_{$balance}" => $delta->amount])->all(),
            'source_type' => $source->getMorphClass(),
            'source_id' => $source->getKey(),
            'source_line_id' => $lineId,
            'idempotency_key' => $key,
            'reason' => $reason,
            'causer_id' => $causer instanceof User ? $causer->id : null,
        ]);
        $entry->save();

        return $entry;
    }

    public function shortageMessage(Budget $budget, Money $available, Money $needed): string
    {
        return __('Anggaran :code tidak cukup. Tersedia :available, dibutuhkan :needed.', [
            'code' => $budget->code, 'available' => $available->format(), 'needed' => $needed->format(),
        ]);
    }

    /**
     * Membandingkan ringkasan dengan jumlah mutasi. Selisih dilaporkan, tidak diperbaiki.
     *
     * @return list<array{budget_id: int, code: string, balance: string, recorded: string, entries: string}>
     */
    public function discrepancies(): array
    {
        $sums = array_map(fn (string $balance): string => "COALESCE(SUM(e.delta_{$balance}), 0) AS entries_{$balance}", Budget::BALANCES);
        $found = [];

        DB::table('budgets')->leftJoin('budget_entries as e', 'e.budget_id', '=', 'budgets.id')
            ->groupBy('budgets.id', 'budgets.code', ...array_map(fn (string $balance): string => "budgets.{$balance}", Budget::BALANCES))
            ->orderBy('budgets.id')
            ->selectRaw('budgets.id, budgets.code, budgets.allocated, budgets.reserved, budgets.committed, budgets.realized, '.implode(', ', $sums))
            ->get()
            ->each(function (object $row) use (&$found): void {
                $values = (array) $row;

                foreach (Budget::BALANCES as $balance) {
                    $recorded = Money::of($values[$balance]);
                    $entries = Money::of($values["entries_{$balance}"]);

                    if (! $recorded->equals($entries)) {
                        $found[] = ['budget_id' => $values['id'], 'code' => $values['code'], 'balance' => $balance, 'recorded' => $recorded->amount, 'entries' => $entries->amount];
                    }
                }
            });

        return $found;
    }

    private function ensureTransaction(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Mutasi anggaran hanya boleh dibukukan di dalam transaksi database.');
        }
    }
}
