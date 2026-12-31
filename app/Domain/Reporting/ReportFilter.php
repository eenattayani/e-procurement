<?php

namespace App\Domain\Reporting;

use App\Domain\Administration\Models\Division;
use App\Domain\Master\Models\Category;
use App\Domain\Vendor\Models\Vendor;
use App\Support\Settings\Settings;
use Carbon\CarbonImmutable;

/** Saringan yang sama untuk layar laporan, angka dashboard, dan ekspor. Tanggalnya menurut zona waktu perusahaan. */
final readonly class ReportFilter
{
    public function __construct(
        public ?CarbonImmutable $from = null,
        public ?CarbonImmutable $to = null,
        public ?int $divisionId = null,
        public ?int $categoryId = null,
        public ?string $segment = null,
        /** Hanya dipakai halaman Umur utang. */
        public ?int $vendorId = null,
    ) {}

    /** @param array<string, mixed> $data Berasal dari URL, sehingga nilai yang tidak dikenal diabaikan */
    public static function fromArray(array $data): self
    {
        $date = function (mixed $value): ?CarbonImmutable {
            $value = is_string($value) ? substr($value, 0, 10) : '';

            return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $part) === 1 && checkdate((int) $part[2], (int) $part[3], (int) $part[1]) && $part[1] >= '2000'
                ? CarbonImmutable::parse($value, 'UTC') : null;
        };
        $id = fn (mixed $value): ?int => is_numeric($value) && (int) $value > 0 ? (int) $value : null;
        $segment = $data['segment'] ?? null;

        return new self($date($data['from'] ?? null), $date($data['to'] ?? null), $id($data['division'] ?? null), $id($data['category'] ?? null), is_string($segment) && $segment !== '' ? $segment : null, $id($data['vendor'] ?? null));
    }

    public static function forYear(int $year, ?int $divisionId = null, ?string $segment = null): self
    {
        return new self(CarbonImmutable::create($year, 1, 1, 0, 0, 0, 'UTC'), CarbonImmutable::create($year, 12, 31, 0, 0, 0, 'UTC'), $divisionId, null, $segment);
    }

    public function forMonth(int $year, int $month): self
    {
        $start = CarbonImmutable::create($year, $month, 1, 0, 0, 0, 'UTC');

        return new self($start, $start?->endOfMonth()->startOfDay(), $this->divisionId, $this->categoryId, $this->segment, $this->vendorId);
    }

    public function withSegment(?string $segment): self
    {
        return new self($this->from, $this->to, $this->divisionId, $this->categoryId, $segment, $this->vendorId);
    }

    /** @return array<string, string|int> */
    public function toArray(): array
    {
        return array_filter([
            'from' => $this->from?->toDateString(), 'to' => $this->to?->toDateString(), 'division' => $this->divisionId, 'category' => $this->categoryId, 'segment' => $this->segment, 'vendor' => $this->vendorId,
        ], fn (mixed $value): bool => $value !== null);
    }

    /** Awal hari pertama dalam UTC, untuk kolom waktu. */
    public function fromUtc(): ?string
    {
        return $this->from === null ? null : self::utc($this->from);
    }

    /** Awal hari setelah hari terakhir dalam UTC. Batas ini tidak termasuk. */
    public function untilUtc(): ?string
    {
        return $this->to === null ? null : self::utc($this->to->addDay());
    }

    /** @return list<int>|null Kategori terpilih beserta seluruh turunannya */
    public function categoryIds(): ?array
    {
        if ($this->categoryId === null) {
            return null;
        }

        $parents = Category::query()->toBase()->pluck('parent_id', 'id');
        $ids = [$this->categoryId];

        for ($index = 0; $index < count($ids); $index++) {
            foreach ($parents->filter(fn (mixed $parent): bool => (int) $parent === $ids[$index])->keys() as $child) {
                if (! in_array((int) $child, $ids, true)) {
                    $ids[] = (int) $child;
                }
            }
        }

        return $ids;
    }

    /** Tanpa ini nominal dokumen dipakai utuh. Dengan ini hanya bagian yang cocok yang dihitung. */
    public function splitsAmounts(): bool
    {
        return $this->divisionId !== null || $this->categoryId !== null;
    }

    /** @return array<string, string> Untuk judul berkas ekspor */
    public function describe(): array
    {
        return array_filter([
            __('Periode') => $this->from === null && $this->to === null ? '' : ($this->from?->format('d/m/Y') ?? '...').' - '.($this->to?->format('d/m/Y') ?? '...'),
            __('Divisi') => $this->divisionId === null ? '' : (string) Division::query()->whereKey($this->divisionId)->value('name'),
            __('Vendor') => $this->vendorId === null ? '' : (string) Vendor::query()->whereKey($this->vendorId)->value('name'),
            __('Kategori') => $this->categoryId === null ? '' : (string) Category::query()->whereKey($this->categoryId)->value('name'),
        ]);
    }

    private static function utc(CarbonImmutable $day): string
    {
        return CarbonImmutable::parse($day->toDateString(), app(Settings::class)->timezone())->utc()->toDateTimeString();
    }
}
