<?php

namespace App\Domain\Contract;

use App\Domain\Contract\Enums\TermStatus;
use App\Domain\Contract\Models\ContractTerm;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Money\Money;
use App\Support\Money\Quantity;
use Illuminate\Support\Collection;

/** Membagi nilai kontrak ke termin. Termin terakhir mengambil sisanya, sehingga jumlahnya selalu tepat. */
class TermAmounts
{
    /**
     * Termin yang sudah diterima mempertahankan nominalnya. Sisa nilai dibagi ke termin yang belum, menurut persentasenya.
     *
     * @param  Collection<int, ContractTerm>  $terms
     */
    public function apply(Money $value, Collection $terms): void
    {
        $open = $terms->filter(fn (ContractTerm $term): bool => $term->status === TermStatus::Pending);
        $left = $terms->reject(fn (ContractTerm $term): bool => $term->status === TermStatus::Pending)
            ->reduce(fn (Money $rest, ContractTerm $term): Money => $rest->subtract(Money::of($term->amount)), $value);

        if ($open->isEmpty() || $left->isNegative()) {
            throw new BusinessRuleException(__('Nilai kontrak tidak dapat diubah karena termin yang belum selesai tidak cukup menampung perubahannya.'));
        }

        $pool = $left;
        $whole = $open->reduce(fn (string $sum, ContractTerm $term): string => Quantity::add($sum, $term->percentage), '0');

        foreach ($open as $term) {
            $amount = $term === $open->last() ? $left : $pool->portion($term->percentage, $whole);
            $left = $left->subtract($amount);
            $term->forceFill(['amount' => $amount->amount]);
        }
    }
}
