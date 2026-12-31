<?php

namespace App\Domain\Reporting\Enums;

/** Cara kolom diringkas di baris total. */
enum ColumnTotal: string
{
    case Sum = 'sum';
    case Average = 'average';
}
