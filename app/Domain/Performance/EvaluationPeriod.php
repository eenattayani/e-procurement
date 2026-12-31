<?php

namespace App\Domain\Performance;

use App\Domain\Performance\Enums\PeriodType;
use App\Support\Settings\Settings;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/** Satu masa penilaian, ditulis 2026-Q1, 2026-S1, atau 2026. */
final readonly class EvaluationPeriod
{
    private function __construct(public PeriodType $type, public int $year, public int $index) {}

    public static function parse(string $key): self
    {
        if (preg_match('/^(20\d{2})(?:-(?:Q([1-4])|S([12])))?$/', $key, $match) !== 1) {
            throw new InvalidArgumentException("Periode tidak valid: {$key}");
        }

        return match (true) {
            isset($match[3]) => new self(PeriodType::Semester, (int) $match[1], (int) $match[3]),
            isset($match[2]) => new self(PeriodType::Quarter, (int) $match[1], (int) $match[2]),
            default => new self(PeriodType::Year, (int) $match[1], 1),
        };
    }

    public static function containing(CarbonImmutable $date, PeriodType $type): self
    {
        return new self($type, $date->year, intdiv($date->month - 1, $type->months()) + 1);
    }

    /** @return list<self> Periode yang sudah berakhir menurut tanggal perusahaan, dari yang terbaru. */
    public static function ended(int $count = 8): array
    {
        $settings = app(Settings::class);
        $period = self::containing(CarbonImmutable::parse(now($settings->timezone())->toDateString()), PeriodType::from($settings->string('performance.period')));
        $periods = [];

        while (count($periods) < $count) {
            $periods[] = $period = $period->previous();
        }

        return $periods;
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $period): array => [$period->key(), $period->label()], self::ended()), 1, 0);
    }

    public function key(): string
    {
        return match ($this->type) {
            PeriodType::Quarter => "{$this->year}-Q{$this->index}",
            PeriodType::Semester => "{$this->year}-S{$this->index}",
            PeriodType::Year => (string) $this->year,
        };
    }

    public function label(): string
    {
        return match ($this->type) {
            PeriodType::Quarter => __('Triwulan :index :year', ['index' => ['I', 'II', 'III', 'IV'][$this->index - 1], 'year' => $this->year]),
            PeriodType::Semester => __('Semester :index :year', ['index' => ['I', 'II'][$this->index - 1], 'year' => $this->year]),
            PeriodType::Year => __('Tahun :year', ['year' => $this->year]),
        };
    }

    public function start(): CarbonImmutable
    {
        return CarbonImmutable::create($this->year, ($this->index - 1) * $this->type->months() + 1, 1, 0, 0, 0, 'UTC') ?? throw new InvalidArgumentException('Periode tidak valid.');
    }

    public function end(): CarbonImmutable
    {
        return $this->start()->addMonthsNoOverflow($this->type->months())->subDay();
    }

    public function previous(): self
    {
        return self::containing($this->start()->subDay(), $this->type);
    }
}
