<?php

namespace App\Domain\Reporting\Enums;

enum ColumnType: string
{
    case Text = 'text';
    case Status = 'status';
    case Money = 'money';
    case Number = 'number';
    case Percent = 'percent';
    case Date = 'date';

    public function isNumeric(): bool
    {
        return in_array($this, [self::Money, self::Number, self::Percent], true);
    }
}
