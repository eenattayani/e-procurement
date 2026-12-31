<?php

namespace App\Http\Api;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\Rule;

/** Saringan daftar: aturan validasi, penerapan ke query, dan skema OpenAPI-nya. */
final readonly class Filter
{
    /**
     * @param  list<mixed>  $rules
     * @param  array<string, mixed>  $schema
     * @param  Closure(Builder<covariant Model>, mixed): mixed  $apply
     */
    public function __construct(public string $description, public array $rules, public array $schema, public Closure $apply) {}

    /** @param class-string<\BackedEnum> $enum */
    public static function enum(string $description, string $column, string $enum): self
    {
        $values = array_column($enum::cases(), 'value');

        return new self($description, ['string', Rule::in($values)], ['type' => 'string', 'enum' => $values], fn (Builder $query, mixed $value) => $query->where($column, $value));
    }

    public static function id(string $description, string $column): self
    {
        return new self($description, ['integer', 'min:1'], ['type' => 'integer', 'minimum' => 1], fn (Builder $query, mixed $value) => $query->where($column, $value));
    }

    public static function exact(string $description, string $column): self
    {
        return new self($description, ['string', 'max:100'], ['type' => 'string', 'maxLength' => 100], fn (Builder $query, mixed $value) => $query->where($column, $value));
    }

    public static function boolean(string $description, string $column): self
    {
        return new self($description, [Rule::in(['0', '1', 'true', 'false'])], ['type' => 'boolean'], fn (Builder $query, mixed $value) => $query->where($column, in_array($value, ['1', 'true'], true)));
    }

    /** Untuk sinkronisasi berkala. Zona waktu wajib ditulis agar tidak ditafsirkan berbeda. */
    public static function updatedSince(): self
    {
        return new self(__('Hanya data yang berubah sejak waktu ini. Contoh: 2027-01-31T00:00:00Z'), ['string', 'date_format:Y-m-d\TH:i:s\Z,Y-m-d\TH:i:sP'], ['type' => 'string', 'format' => 'date-time'],
            fn (Builder $query, mixed $value) => $query->where($query->qualifyColumn('updated_at'), '>=', Date::parse($value)->utc()));
    }
}
