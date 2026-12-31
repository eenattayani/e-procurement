<?php

namespace App\Domain\Reporting;

use App\Domain\Administration\Models\User;
use App\Domain\Reporting\Enums\ColumnTotal;
use App\Domain\Reporting\Enums\ColumnType;
use App\Domain\Reporting\Enums\ExportFormat;
use App\Support\Money\Quantity;
use App\Support\Pdf\Letterhead;
use App\Support\Settings\Settings;
use App\Support\Spreadsheets\XlsxFile;
use Generator;
use Illuminate\Database\Eloquent\Model;
use OpenSpout\Common\Entity\Cell;
use RuntimeException;

/** Menyusun berkas dari kolom dan query yang sama dengan layar. */
class ReportExportWriter
{
    private int $rows = 0;

    public function __construct(private readonly XlsxFile $spreadsheet, private readonly Letterhead $letterhead, private readonly Settings $settings) {}

    /** @return array{string, int} Lokasi berkas sementara, yang dihapus pemanggil, dan jumlah barisnya */
    public function write(Report $report, User $user, ReportFilter $filter, ExportFormat $format): array
    {
        $columns = $report->exportColumns($user, $filter);
        $totals = $report->totals($user, $filter)['columns'];
        $this->rows = 0;
        $path = $format === ExportFormat::Excel ? $this->excel($report, $user, $filter, $columns, $totals) : $this->pdf($report, $user, $filter, $columns, $totals);

        return [$path, $this->rows];
    }

    public function timezone(): string
    {
        return $this->settings->timezone();
    }

    /**
     * @param  list<ReportColumn>  $columns
     * @param  array<string, string|null>  $totals
     */
    private function excel(Report $report, User $user, ReportFilter $filter, array $columns, array $totals): string
    {
        $notes = array_map(fn (string $label, string $value): array => [$label, $value], array_keys($this->facts($report, $user, $filter)), $this->facts($report, $user, $filter));

        foreach ($columns as $column) {
            if ($column->total !== null) {
                $notes[] = [$this->totalLabel($column), $this->cell($column, $totals[$column->key] ?? null)];
            }
        }

        $rows = fn (): Generator => $this->each($report, $user, $filter, fn (Model $row): array => array_map(function (ReportColumn $column) use ($row): string|Cell {
            $value = $column->raw($row);

            return is_string($value) ? $this->cell($column, $value) : (string) $value?->label();
        }, $columns));

        return $this->spreadsheet->write(array_map(fn (ReportColumn $column): string => $column->label, $columns), $rows(), [__('Keterangan') => $notes]);
    }

    /**
     * @param  list<ReportColumn>  $columns
     * @param  array<string, string|null>  $totals
     */
    private function pdf(Report $report, User $user, ReportFilter $filter, array $columns, array $totals): string
    {
        // PDF 1.000 baris memerlukan sekitar 350 MB, di atas batas bawaan PHP.
        if (($limit = ini_parse_quantity((string) ini_get('memory_limit'))) > 0 && $limit < 512 * 1024 * 1024) {
            ini_set('memory_limit', '512M');
        }

        $contents = $this->letterhead->render('pdf.report', [
            'title' => $report->label(), 'facts' => $this->facts($report, $user, $filter), 'columns' => $columns,
            'rows' => iterator_to_array($this->each($report, $user, $filter, fn (Model $row): array => array_map(fn (ReportColumn $column): string => $column->display($row) ?? '-', $columns)), false),
            'totals' => array_map(fn (ReportColumn $column): ?string => $column->total === ColumnTotal::Sum ? $column->format($totals[$column->key] ?? null) : null, $columns),
            'averages' => collect($columns)->filter(fn (ReportColumn $column): bool => $column->total === ColumnTotal::Average)
                ->mapWithKeys(fn (ReportColumn $column): array => [$this->totalLabel($column) => $column->format($totals[$column->key] ?? null) ?? '-'])->all(),
        ], landscape: true);
        $path = (string) tempnam(sys_get_temp_dir(), 'pdf');

        if (file_put_contents($path, $contents) === false) {
            throw new RuntimeException('Berkas sementara gagal ditulis.');
        }

        return $path;
    }

    /**
     * @template T
     *
     * @param  callable(Model): T  $map
     * @return Generator<int, T>
     */
    private function each(Report $report, User $user, ReportFilter $filter, callable $map): Generator
    {
        foreach ($report->exportQuery($user, $filter)->lazy(500) as $row) {
            $this->rows++;

            yield $map($row);
        }
    }

    /** @return array<string, string> */
    private function facts(Report $report, User $user, ReportFilter $filter): array
    {
        return [
            __('Laporan') => $report->label(), ...$filter->describe(),
            ...($filter->segment === null ? [] : [__('Kelompok') => $report->segments($user)[$filter->segment] ?? $filter->segment]),
            __('Dibuat oleh') => $user->name, __('Waktu') => now($this->timezone())->format('d/m/Y H:i'),
        ];
    }

    private function totalLabel(ReportColumn $column): string
    {
        return $column->total === ColumnTotal::Average ? __('Rata-rata :label', ['label' => mb_strtolower($column->label)]) : __('Total :label', ['label' => mb_strtolower($column->label)]);
    }

    private function cell(ReportColumn $column, ?string $value): string|Cell
    {
        return match (true) {
            $value === null => '',
            $column->type === ColumnType::Date => XlsxFile::date($value),
            $column->type === ColumnType::Money => XlsxFile::number($value, '#,##0.00'),
            $column->type->isNumeric() => XlsxFile::number(Quantity::trim($value), $column->type === ColumnType::Percent ? '0.0' : '#,##0.####'),
            default => $value,
        };
    }
}
