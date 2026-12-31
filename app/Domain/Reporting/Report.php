<?php

namespace App\Domain\Reporting;

use App\Domain\Administration\Models\Division;
use App\Domain\Administration\Models\User;
use App\Domain\Reporting\Enums\ColumnTotal;
use App\Support\CustomFields\CustomFieldDefinition;
use App\Support\CustomFields\CustomFieldEntity;
use App\Support\CustomFields\CustomFieldType;
use App\Support\CustomFields\CustomFieldValue;
use App\Support\Exceptions\ModuleDisabledException;
use App\Support\Modules\Module;
use App\Support\Modules\Modules;
use App\Support\Settings\Settings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya sumber angka untuk layar laporan, ekspor, dan dashboard, sehingga ketiganya selalu sama (PRD M01).
 * Hak baca dan status modul diperiksa di query(), bukan hanya di layar.
 */
abstract class Report
{
    abstract public function key(): string;

    abstract public function label(): string;

    abstract public function description(): string;

    /** Hak lihat tanpa memeriksa modul. */
    abstract protected function authorized(User $user): bool;

    /** @return list<ReportColumn> */
    abstract public function columns(User $user, ReportFilter $filter): array;

    /** @return Builder<covariant Model> */
    abstract protected function rows(User $user, ReportFilter $filter): Builder;

    public function module(): ?Module
    {
        return null;
    }

    /** @return array<string, string> Kelompok baris, biasanya status dokumen */
    public function segments(User $user): array
    {
        return [];
    }

    /** @return list<string> Saringan yang berlaku: period, division, category */
    public function filters(): array
    {
        return ['period', 'division', 'category'];
    }

    /** @return Builder<Division> */
    public function divisions(User $user): Builder
    {
        return Division::query();
    }

    /** Laporan yang dibuka dari halamannya sendiri tidak tampil di daftar. */
    public function isListed(): bool
    {
        return true;
    }

    public function customFieldEntity(): ?CustomFieldEntity
    {
        return null;
    }

    public function canView(User $user): bool
    {
        return $user->is_active && ($this->module() === null || app(Modules::class)->isEnabled($this->module())) && $this->authorized($user);
    }

    /** @return Builder<covariant Model> */
    final public function query(User $user, ReportFilter $filter): Builder
    {
        if ($this->module() !== null && ! app(Modules::class)->isEnabled($this->module())) {
            throw new ModuleDisabledException($this->module());
        }

        if (! $this->canView($user)) {
            throw new AuthorizationException(__('Anda tidak berhak melihat laporan ini.'));
        }

        $query = $this->rows($user, $filter);

        // Kelompok yang tidak dikenal tidak boleh diam-diam menampilkan semua baris.
        return $filter->segment !== null && ! array_key_exists($filter->segment, $this->segments($user)) ? $query->whereRaw('1 = 0') : $query;
    }

    /** @return array{rows: int, columns: array<string, string|null>} */
    public function totals(User $user, ReportFilter $filter): array
    {
        $columns = array_filter($this->columns($user, $filter), fn (ReportColumn $column): bool => $column->total !== null);
        $query = $this->summary($user, $filter)->selectRaw('COUNT(*) as row_count');

        foreach ($columns as $column) {
            $name = $query->getGrammar()->wrap($column->key);
            $query->selectRaw($column->total === ColumnTotal::Sum ? "COALESCE(SUM({$name}), 0) as {$name}" : "ROUND(AVG({$name}), 1) as {$name}");
        }

        $row = (array) $query->first();
        $totals = [];

        foreach ($columns as $column) {
            $totals[$column->key] = isset($row[$column->key]) ? (string) $row[$column->key] : null;
        }

        return ['rows' => (int) ($row['row_count'] ?? 0), 'columns' => $totals];
    }

    /** Baris laporan sebagai tabel turunan, untuk dijumlah atau dikelompokkan. */
    public function summary(User $user, ReportFilter $filter): QueryBuilder
    {
        return DB::query()->fromSub($this->query($user, $filter)->toBase()->reorder(), 'report_rows');
    }

    /** @return list<ReportColumn> Kolom layar ditambah field tambahan yang ditandai tampil di ekspor (PRD 9.1) */
    public function exportColumns(User $user, ReportFilter $filter): array
    {
        $entity = $this->customFieldEntity();
        $fields = $entity === null ? [] : CustomFieldDefinition::query()->activeFor($entity)->where('show_in_export', true)->get()
            ->map(function (CustomFieldDefinition $field): ReportColumn {
                $value = fn (Model $row): ?string => $this->customValue($row, $field);

                return match ($field->type) {
                    CustomFieldType::Date => ReportColumn::date("custom_{$field->key}", $field->label, $value),
                    CustomFieldType::Number => ReportColumn::number("custom_{$field->key}", $field->label, value: $value),
                    default => ReportColumn::text("custom_{$field->key}", $field->label, $value),
                };
            })->values()->all();

        return [...$this->columns($user, $filter), ...$fields];
    }

    /** @return Builder<covariant Model> */
    public function exportQuery(User $user, ReportFilter $filter): Builder
    {
        return $this->query($user, $filter)->when($this->customFieldEntity() !== null, fn (Builder $query) => $query->with('customFieldValues.definition'));
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    protected function createdWithin(Builder $query, ReportFilter $filter): Builder
    {
        return $query->when($filter->fromUtc(), fn (Builder $q, string $from) => $q->where($q->qualifyColumn('created_at'), '>=', $from))
            ->when($filter->untilUtc(), fn (Builder $q, string $until) => $q->where($q->qualifyColumn('created_at'), '<', $until));
    }

    protected static function createdColumn(string $label): ReportColumn
    {
        $timezone = app(Settings::class)->timezone();

        return ReportColumn::date('created_at', $label, fn (Model $row): ?string => $row->getAttribute('created_at')?->timezone($timezone)->toDateString());
    }

    private function customValue(Model $row, CustomFieldDefinition $field): ?string
    {
        $value = $row->getRelationValue('customFieldValues')?->first(fn (CustomFieldValue $stored): bool => $stored->definition->is($field))?->value();

        return match (true) {
            $value === null, $value === '' => null,
            is_bool($value) => $value ? __('Ya') : __('Tidak'),
            default => $value,
        };
    }
}
