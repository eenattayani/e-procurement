<?php

namespace App\Domain\Evaluation\Enums;

enum EvaluationMethod: string
{
    case Weighted = 'weighted';
    case LowestPrice = 'lowest_price';

    public function label(): string
    {
        return match ($this) {
            self::Weighted => __('Nilai gabungan teknis dan harga'),
            self::LowestPrice => __('Harga terendah yang memenuhi syarat'),
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
