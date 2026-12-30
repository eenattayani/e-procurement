<?php

namespace App\Filament\Shared\Fields;

use App\Support\Money\Money;
use Closure;
use Filament\Forms\Components\TextInput;
use Filament\Support\RawJs;

/**
 * Isian nominal dengan pemisah ribuan. Nilainya selalu teks, karena numeric() milik Filament
 * mengubahnya menjadi bilangan pecahan biner.
 */
final class MoneyInput
{
    public static function make(string $name): TextInput
    {
        return TextInput::make($name)->prefix('Rp')->inputMode('decimal')->maxLength(30)
            ->mask(RawJs::make("\$money(\$input, ',', '.', 2)"))
            ->formatStateUsing(fn (mixed $state): ?string => self::display($state))
            ->dehydrateStateUsing(fn (mixed $state): ?string => self::parse($state))
            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                if (preg_match('/^\d{1,16}(\.\d{1,2})?$/', (string) self::parse($value)) !== 1) {
                    $fail(__('Isi nominal yang benar, misalnya 15.000.000.'));
                }
            });
    }

    public static function display(mixed $amount): ?string
    {
        return blank($amount) ? null : str_replace('Rp', '', Money::of((string) $amount)->format());
    }

    public static function parse(mixed $value): ?string
    {
        return blank($value) || ! is_scalar($value) ? null : Money::normalizeInput((string) $value);
    }
}
