<?php

use App\Support\Money\Money;

it('menghitung tanpa galat bilangan biner', function () {
    expect(Money::of('0.10')->add(Money::of('0.20'))->amount)->toBe('0.30')
        ->and(Money::of('9999999999999999.99')->subtract(Money::of('0.01'))->amount)->toBe('9999999999999999.98');
});

it('membulatkan perkalian dan pajak', function (string $amount, string $factor, string $expected) {
    expect(Money::of($amount)->multiply($factor)->amount)->toBe($expected);
})->with([['100.00', '0.11', '11.00'], ['33.33', '0.3333', '11.11'], ['0.05', '0.5', '0.03'], ['-0.05', '0.5', '-0.03']]);

it('membulatkan ke rupiah terdekat', function () {
    expect(Money::of('1234.50')->roundToRupiah()->amount)->toBe('1235.00')
        ->and(Money::of('1234.49')->roundToRupiah()->amount)->toBe('1234.00');
});

it('memformat rupiah', function (string $amount, string $expected) {
    expect(Money::of($amount)->format())->toBe($expected);
})->with([['1250000', 'Rp1.250.000'], ['0', 'Rp0'], ['999', 'Rp999'], ['1250000.5', 'Rp1.250.000,50'], ['-1000', '-Rp1.000']]);

it('menolak nominal tidak valid', function (string $value) {
    Money::of($value);
})->with(['', 'abc', '1e5', '1,5', '12345678901234567'])->throws(InvalidArgumentException::class);
