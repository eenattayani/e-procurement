<?php

namespace App\Domain\Reporting;

use App\Domain\Reporting\Enums\ColumnType;
use App\Support\Money\Money;
use App\Support\Money\Quantity;

/** Satu angka dashboard beserta laporan dan saringan asalnya, sehingga angkanya dapat dibuka dan dicocokkan. */
final readonly class Metric
{
    public function __construct(
        public string $key,
        public string $label,
        public ?string $value,
        public ColumnType $type,
        public ?string $hint,
        public string $report,
        public ReportFilter $filter,
        public ?string $suffix = null,
    ) {}

    public function display(): string
    {
        return $this->value === null ? '-' : match ($this->type) {
            ColumnType::Money => Money::of($this->value)->format(),
            default => Quantity::format($this->value).($this->suffix === null ? '' : " {$this->suffix}"),
        };
    }
}
