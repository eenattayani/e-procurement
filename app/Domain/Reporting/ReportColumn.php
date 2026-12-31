<?php

namespace App\Domain\Reporting;

use App\Domain\Reporting\Enums\ColumnTotal;
use App\Domain\Reporting\Enums\ColumnType;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Support\Enums\Badgeable;
use App\Support\Money\Money;
use App\Support\Money\Quantity;
use Closure;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;

/** Satu kolom yang sama untuk layar, Excel, dan PDF. */
final readonly class ReportColumn
{
    /** @param (Closure(mixed): mixed)|null $value Null berarti memakai atribut bernama sama */
    private function __construct(public string $key, public string $label, public ColumnType $type, public ?ColumnTotal $total, private ?Closure $value) {}

    public static function text(string $key, string $label, ?Closure $value = null): self
    {
        return new self($key, $label, ColumnType::Text, null, $value);
    }

    public static function status(string $label = '', string $key = 'status'): self
    {
        return new self($key, $label === '' ? __('Status') : $label, ColumnType::Status, null, null);
    }

    public static function date(string $key, string $label, ?Closure $value = null): self
    {
        return new self($key, $label, ColumnType::Date, null, $value);
    }

    /** Kolom nominal selalu berasal dari query, sehingga jumlahnya dihitung database dari baris yang sama. */
    public static function money(string $key, string $label, bool $summed = true): self
    {
        return new self($key, $label, ColumnType::Money, $summed ? ColumnTotal::Sum : null, null);
    }

    public static function number(string $key, string $label, ?ColumnTotal $total = null, ?Closure $value = null): self
    {
        return new self($key, $label, ColumnType::Number, $total, $value);
    }

    public static function percent(string $key, string $label): self
    {
        return new self($key, $label, ColumnType::Percent, null, null);
    }

    /** Nilai mentah: teks desimal, tanggal Y-m-d, status, atau null. */
    public function raw(Model $row): string|Badgeable|VendorStatus|null
    {
        $value = $this->value === null ? $row->getAttribute($this->key) : ($this->value)($row);

        return match (true) {
            $value === null, $value === '' => null,
            $value instanceof Badgeable, $value instanceof VendorStatus => $value,
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            default => (string) $value,
        };
    }

    public function display(Model $row): ?string
    {
        return $this->format($this->raw($row));
    }

    public function format(string|Badgeable|VendorStatus|null $value): ?string
    {
        return match (true) {
            $value === null => null,
            ! is_string($value) => $value->label(),
            $this->type === ColumnType::Money => Money::of($value)->format(),
            $this->type === ColumnType::Number => Quantity::format($value),
            $this->type === ColumnType::Percent => Quantity::format($value).'%',
            $this->type === ColumnType::Date => Date::parse($value)->format('d/m/Y'),
            default => $value,
        };
    }
}
