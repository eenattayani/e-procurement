<?php

use App\Domain\Evaluation\EvaluationCalculator;
use App\Support\Money\Money;

$candidate = fn (?string $technical, ?string $price, bool $passed = true): array => ['administrative_passed' => $passed, 'technical_score' => $technical, 'price' => $price === null ? null : Money::of($price)];
$rank = fn (array $candidates, string $weight = '60', string $minimum = '70', bool $lowest = false): array => (new EvaluationCalculator)->rank($candidates, $weight, bcsub('100', $weight), $minimum, $lowest);

it('menghitung nilai teknis rata-rata antar evaluator', function () {
    $member = fn (string $a, string $b): array => [['weight' => '60', 'score' => $a], ['weight' => '40', 'score' => $b]];
    $calculator = new EvaluationCalculator;
    expect($calculator->technicalScore([$member('90', '80'), $member('80', '90')]))->toBe('85.0000')
        ->and($calculator->technicalScore([$member('75', '70'), $member('70', '75'), $member('70', '70')]))->toBe('71.6667')
        ->and($calculator->technicalScore([]))->toBeNull();
});

it('cocok dengan contoh hitungan manual', function () use ($candidate, $rank) {
    // Harga terendah 52.600.000. A: 85 x 60% + (52,6/58 x 100) x 40% = 51 + 36,275862 = 87,2759.
    $results = $rank([1 => $candidate('85', '58000000'), 2 => $candidate('72.5', '52600000'), 3 => $candidate('88', '56400000')]);
    expect($results[1]['price_score'])->toBe('90.6897')->and($results[1]['final_score'])->toBe('87.2759')->and($results[1]['rank'])->toBe(2)
        ->and($results[2]['final_score'])->toBe('83.5000')->and($results[2]['rank'])->toBe(3)
        ->and($results[3]['price_score'])->toBe('93.2624')->and($results[3]['final_score'])->toBe('90.1050')->and($results[3]['rank'])->toBe(1);
});

it('tidak memakai harga peserta gugur sebagai harga terendah', function () use ($candidate, $rank) {
    $results = $rank([1 => $candidate('85', '58000000'), 2 => $candidate('72.5', '52600000'), 3 => $candidate('88', '56400000'), 4 => $candidate('99', '10000000', false)], minimum: '75');
    expect($results[2]['rank'])->toBeNull()->and($results[2]['price_score'])->toBeNull()->and($results[4]['rank'])->toBeNull()
        ->and($results[3]['price_score'])->toBe('100.0000')->and($results[1]['final_score'])->toBe('89.8966');
});

it('meluluskan nilai teknis tepat di batas minimum', function () use ($candidate, $rank) {
    $results = $rank([1 => $candidate('70.0000', '100'), 2 => $candidate('69.9999', '100')]);
    expect($results[1]['technical_passed'])->toBeTrue()->and($results[2]['technical_passed'])->toBeFalse();
});

it('memutus seri lewat nilai teknis lalu harga', function () use ($candidate, $rank) {
    // 1 dan 2 bernilai akhir 90. Yang teknisnya lebih tinggi didahulukan.
    $results = $rank([1 => $candidate('80', '1000'), 2 => $candidate('100', '1250')], '50');
    expect($results[1]['final_score'])->toBe('90.0000')->and($results[2]['final_score'])->toBe('90.0000')
        ->and($results[2]['rank'])->toBe(1)->and($results[1]['rank'])->toBe(2);

    $results = $rank([1 => $candidate('80', '1000'), 2 => $candidate('80', '1000'), 3 => $candidate('75', '1000')]);
    expect([$results[1]['rank'], $results[2]['rank'], $results[3]['rank']])->toBe([1, 1, 3]);

    // Tanpa bobot harga, nilai akhir dan teknis sama sehingga harga terendah menentukan.
    $results = $rank([1 => $candidate('80', '2000'), 2 => $candidate('80', '1000')], '100');
    expect($results[2]['rank'])->toBe(1);
});

it('memakai harga terendah saja bila metodenya demikian', function () use ($candidate, $rank) {
    $results = $rank([1 => $candidate(null, '2000'), 2 => $candidate(null, '1000'), 3 => $candidate(null, null)], '0', lowest: true);
    expect($results[2]['rank'])->toBe(1)->and($results[1]['rank'])->toBe(2)->and($results[1]['final_score'])->toBe('50.0000')->and($results[3]['rank'])->toBeNull();
});
