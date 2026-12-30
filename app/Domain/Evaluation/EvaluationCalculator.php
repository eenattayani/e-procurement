<?php

namespace App\Domain\Evaluation;

use App\Support\Money\Money;

/**
 * Rumus PRD M09 tanpa akses database.
 *
 *   nilai harga = harga terendah yang lulus / harga peserta x 100
 *   nilai akhir = teknis x bobot teknis + harga x bobot harga
 *
 * Seri diurutkan menurut nilai teknis, lalu harga terendah. Yang tetap sama mendapat peringkat yang sama.
 *
 * @phpstan-type Candidate array{administrative_passed: bool, technical_score: string|null, price: Money|null}
 * @phpstan-type Result array{administrative_passed: bool, technical_score: string|null, technical_passed: bool, price: string|null, price_score: string|null, final_score: string|null, rank: int|null}
 */
final class EvaluationCalculator
{
    /** Ketelitian yang disimpan. Perhitungan antaranya memakai SCALE. */
    private const int STORED = 4;

    private const int SCALE = 12;

    /**
     * Rata-rata nilai berbobot antar evaluator.
     *
     * @param  list<list<array{weight: string, score: string}>>  $members  Nilai setiap evaluator
     */
    public function technicalScore(array $members): ?string
    {
        if ($members === []) {
            return null;
        }

        $sum = '0';

        foreach ($members as $scores) {
            foreach ($scores as $row) {
                $sum = bcadd($sum, bcdiv(bcmul(self::number($row['score']), self::number($row['weight']), self::SCALE), '100', self::SCALE), self::SCALE);
            }
        }

        return bcround(bcdiv($sum, (string) count($members), self::SCALE), self::STORED);
    }

    /**
     * @param  array<int, Candidate>  $candidates  Berindeks ID peserta
     * @param  bool  $isLowestPrice  Peringkat memakai harga saja di antara peserta yang lulus
     * @return array<int, Result>
     */
    public function rank(array $candidates, string $technicalWeight, string $priceWeight, string $technicalMinimum, bool $isLowestPrice): array
    {
        $results = $scores = [];
        $lowest = null;

        foreach ($candidates as $id => $candidate) {
            $technical = $candidate['technical_score'];
            // Tanpa kriteria teknis tidak ada nilai minimum yang diperiksa.
            $technicalPassed = $candidate['administrative_passed'] && ($technical === null || bccomp(self::number($technical), self::number($technicalMinimum), self::STORED) >= 0);
            $price = $candidate['price'];

            $results[$id] = [
                'administrative_passed' => $candidate['administrative_passed'], 'technical_score' => $technical, 'technical_passed' => $technicalPassed,
                'price' => $price?->amount, 'price_score' => null, 'final_score' => null, 'rank' => null,
            ];

            if ($technicalPassed && $price !== null) {
                $scores[$id] = $price;
                $lowest = $lowest === null || $price->compare($lowest) < 0 ? $price : $lowest;
            }
        }

        foreach ($scores as $id => $price) {
            $priceScore = bcdiv(bcmul($lowest->amount, '100', self::SCALE), $price->amount, self::SCALE);
            $final = $isLowestPrice ? $priceScore : bcdiv(bcadd(
                bcmul(self::number($results[$id]['technical_score'] ?? '0'), self::number($technicalWeight), self::SCALE),
                bcmul($priceScore, self::number($priceWeight), self::SCALE),
                self::SCALE,
            ), '100', self::SCALE);

            $results[$id]['price_score'] = bcround($priceScore, self::STORED);
            $results[$id]['final_score'] = bcround($final, self::STORED);
        }

        $order = array_keys($scores);
        usort($order, fn (int $a, int $b): int => $this->compare($results[$a], $results[$b]) ?: $a <=> $b);
        $previous = null;

        foreach ($order as $position => $id) {
            $isTied = $previous !== null && $this->compare($results[$previous], $results[$id]) === 0;
            $results[$id]['rank'] = $isTied ? $results[$previous]['rank'] : $position + 1;
            $previous = $id;
        }

        return $results;
    }

    /**
     * @param  Result  $a
     * @param  Result  $b
     */
    private function compare(array $a, array $b): int
    {
        return bccomp(self::number($b['final_score'] ?? '0'), self::number($a['final_score'] ?? '0'), self::STORED)
            ?: (bccomp(self::number($b['technical_score'] ?? '0'), self::number($a['technical_score'] ?? '0'), self::STORED)
            ?: bccomp(self::number($a['price'] ?? '0'), self::number($b['price'] ?? '0'), 2));
    }

    /** @return numeric-string */
    private static function number(string $value): string
    {
        return is_numeric($value) ? $value : throw new \InvalidArgumentException("Nilai tidak valid: {$value}");
    }
}
