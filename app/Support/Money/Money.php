<?php

namespace App\Support\Money;

use InvalidArgumentException;
use RoundingMode;

/** Nominal rupiah berbasis BCMath, setara DECIMAL(18,2). Tidak pernah memakai bilangan pecahan biner. */
final readonly class Money
{
    private const int SCALE = 2;

    /** @param numeric-string $amount */
    private function __construct(public string $amount) {}

    public static function of(string|int $amount): self
    {
        $amount = (string) $amount;

        if (preg_match('/^-?\d{1,16}(\.\d+)?$/', $amount) !== 1 || ! is_numeric($amount)) {
            throw new InvalidArgumentException("Nominal tidak valid: {$amount}");
        }

        return new self(bcround($amount, self::SCALE, RoundingMode::HalfAwayFromZero));
    }

    /** Penulisan Indonesia seperti 15.000.000,50 menjadi 15000000.50. Bentuk lain dikembalikan apa adanya untuk divalidasi. */
    public static function normalizeInput(string $value): string
    {
        $value = trim(str_ireplace('rp', '', $value));

        return preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$|^\d+,\d{1,2}$/', $value) === 1
            ? str_replace(['.', ','], ['', '.'], $value)
            : $value;
    }

    public static function zero(): self
    {
        return new self('0.00');
    }

    public function add(self $other): self
    {
        return self::of(bcadd($this->amount, $other->amount, self::SCALE));
    }

    public function subtract(self $other): self
    {
        return self::of(bcsub($this->amount, $other->amount, self::SCALE));
    }

    /** Mengalikan dengan kuantitas atau rasio, dibulatkan ke sen terdekat. */
    public function multiply(string|int $factor): self
    {
        $factor = (string) $factor;

        if (preg_match('/^-?\d+(\.\d+)?$/', $factor) !== 1 || ! is_numeric($factor)) {
            throw new InvalidArgumentException("Pengali tidak valid: {$factor}");
        }

        return self::of(bcmul($this->amount, $factor, 12));
    }

    /** Bagian yang sebanding dengan kuantitas, dibulatkan ke sen terdekat. */
    public function portion(string $part, string $whole): self
    {
        if (preg_match('/^\d+(\.\d+)?$/', $part) !== 1 || preg_match('/^\d+(\.\d+)?$/', $whole) !== 1 || ! is_numeric($part) || ! is_numeric($whole) || bccomp($whole, '0', 4) <= 0) {
            throw new InvalidArgumentException("Pembagian tidak valid: {$part} dari {$whole}");
        }

        return self::of(bcdiv(bcmul($this->amount, $part, 12), $whole, 12));
    }

    /** Pajak dibulatkan ke rupiah terdekat per dokumen (PRD 4.4). */
    public function roundToRupiah(): self
    {
        return self::of(bcround($this->amount, 0, RoundingMode::HalfAwayFromZero));
    }

    /**
     * Pajak atas DPP dengan faktor pecahan, dibulatkan sekali langsung ke rupiah.
     *
     * @param  string  $rate  Persentase
     */
    public function taxed(string $rate, int $numerator = 1, int $denominator = 1): self
    {
        if (preg_match('/^\d+(\.\d+)?$/', $rate) !== 1 || ! is_numeric($rate) || $numerator < 1 || $denominator < 1) {
            throw new InvalidArgumentException("Tarif pajak tidak valid: {$rate} x {$numerator}/{$denominator}");
        }

        $product = bcmul(bcmul($this->amount, $rate, 12), (string) $numerator, 12);

        return self::of(bcround(bcdiv($product, bcmul((string) $denominator, '100'), 12), 0, RoundingMode::HalfAwayFromZero));
    }

    public function compare(self $other): int
    {
        return bccomp($this->amount, $other->amount, self::SCALE);
    }

    public function equals(self $other): bool
    {
        return $this->compare($other) === 0;
    }

    public function isNegative(): bool
    {
        return $this->compare(self::zero()) < 0;
    }

    /** Contoh: Rp1.250.000 atau Rp1.250.000,50. */
    public function format(): string
    {
        [$whole, $cents] = explode('.', ltrim($this->amount, '-'));
        $whole = strrev(implode('.', str_split(strrev($whole), 3)));

        return ($this->isNegative() ? '-' : '').'Rp'.$whole.($cents === '00' ? '' : ','.$cents);
    }
}
