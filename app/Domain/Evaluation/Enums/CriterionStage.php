<?php

namespace App\Domain\Evaluation\Enums;

enum CriterionStage: string
{
    case Administrative = 'administrative';
    case Technical = 'technical';

    public function label(): string
    {
        return match ($this) {
            self::Administrative => __('Administrasi'),
            self::Technical => __('Teknis'),
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
