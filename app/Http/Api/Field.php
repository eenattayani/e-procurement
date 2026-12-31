<?php

namespace App\Http\Api;

use BackedEnum;
use Closure;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;

/**
 * Satu kolom jawaban API: cara membaca nilainya dan skema OpenAPI-nya. Keduanya ditulis di satu tempat agar dokumentasi
 * tidak pernah berbeda dari jawaban sebenarnya.
 */
final readonly class Field
{
    /**
     * @param  array<string, mixed>  $schema
     * @param  Closure(mixed): mixed  $format
     * @param  string|(Closure(Model): mixed)|null  $source  Null berarti nama kolomnya sama dengan nama field
     */
    private function __construct(private array $schema, private Closure $format, private string|Closure|null $source, private bool $nullable) {}

    public static function integer(string $description, string|Closure|null $source = null, bool $nullable = false): self
    {
        return new self(['type' => 'integer', 'description' => $description], fn (mixed $value): int => (int) $value, $source, $nullable);
    }

    public static function text(string $description, string|Closure|null $source = null, bool $nullable = false): self
    {
        return new self(['type' => 'string', 'description' => $description], fn (mixed $value): string => (string) $value, $source, $nullable);
    }

    public static function boolean(string $description, string|Closure|null $source = null): self
    {
        return new self(['type' => 'boolean', 'description' => $description], fn (mixed $value): bool => (bool) $value, $source, false);
    }

    /** Rupiah sebagai teks dua desimal, agar tidak dibulatkan pembaca JSON. */
    public static function money(string $description, string|Closure|null $source = null, bool $nullable = false): self
    {
        return new self(['type' => 'string', 'description' => $description, 'pattern' => '^-?\d+\.\d{2}$', 'example' => '1250000.00'], fn (mixed $value): string => (string) $value, $source, $nullable);
    }

    /** Kuantitas dan persentase, empat desimal. */
    public static function decimal(string $description, string|Closure|null $source = null, bool $nullable = false): self
    {
        return new self(['type' => 'string', 'description' => $description, 'pattern' => '^-?\d+\.\d{4}$', 'example' => '10.0000'], fn (mixed $value): string => (string) $value, $source, $nullable);
    }

    public static function date(string $description, string|Closure|null $source = null, bool $nullable = false): self
    {
        return new self(['type' => 'string', 'format' => 'date', 'description' => $description], fn (DateTimeInterface $value): string => $value->format('Y-m-d'), $source, $nullable);
    }

    public static function dateTime(string $description, string|Closure|null $source = null, bool $nullable = false): self
    {
        return new self(['type' => 'string', 'format' => 'date-time', 'description' => $description.' (UTC)'], fn (DateTimeInterface $value): string => Date::instance($value)->toIso8601ZuluString(), $source, $nullable);
    }

    /** @param class-string<BackedEnum> $enum */
    public static function enum(string $enum, string $description, string|Closure|null $source = null, bool $nullable = false): self
    {
        return new self(['type' => 'string', 'description' => $description.'. '.self::describe($enum), 'enum' => array_column($enum::cases(), 'value')], fn (BackedEnum $value): string => (string) $value->value, $source, $nullable);
    }

    /** @param array<string, self> $fields */
    public static function object(string $description, array $fields, string|Closure|null $source = null, bool $nullable = false): self
    {
        return new self(['description' => $description, ...self::schemaOf($fields)], fn (Model $value): array => self::read($fields, $value), $source, $nullable);
    }

    /** @param array<string, self> $fields */
    public static function collection(string $description, array $fields, string|Closure|null $source = null): self
    {
        return new self(['type' => 'array', 'description' => $description, 'items' => self::schemaOf($fields)],
            fn (iterable $values): array => array_values(collect($values)->map(fn (Model $value): array => self::read($fields, $value))->all()), $source, false);
    }

    public static function strings(string $description, string|Closure|null $source = null): self
    {
        return new self(['type' => 'array', 'description' => $description, 'items' => ['type' => 'string']], fn (array $values): array => array_values($values), $source, false);
    }

    /** Field tambahan yang didefinisikan setiap instalasi, sehingga kuncinya tidak tetap. */
    public static function customFields(): self
    {
        return new self(['type' => 'object', 'description' => __('Field tambahan menurut kuncinya'), 'additionalProperties' => ['type' => ['string', 'boolean', 'null']]],
            fn (array $values): object => (object) $values, fn (Model $record): array => method_exists($record, 'customFields') ? $record->customFields() : [], false);
    }

    /** @param class-string<BackedEnum> $enum */
    private static function describe(string $enum): string
    {
        return implode(', ', array_map(fn (BackedEnum $case): string => "{$case->value}: ".(method_exists($case, 'label') ? $case->label() : $case->name), $enum::cases()));
    }

    /**
     * @param  array<string, self>  $fields
     * @return array<string, mixed>
     */
    public static function read(array $fields, Model $record): array
    {
        $values = [];

        foreach ($fields as $name => $field) {
            $value = $field->source instanceof Closure ? ($field->source)($record) : data_get($record, $field->source ?? $name);
            $values[$name] = $value === null && $field->nullable ? null : ($field->format)($value);
        }

        return $values;
    }

    /**
     * @param  array<string, self>  $fields
     * @return array<string, mixed>
     */
    public static function schemaOf(array $fields): array
    {
        $properties = array_map(function (self $field): array {
            $schema = $field->schema;

            if ($field->nullable) {
                $schema['type'] = [$schema['type'], 'null'];

                if (isset($schema['enum'])) {
                    $schema['enum'][] = null;
                }
            }

            return $schema;
        }, $fields);

        return ['type' => 'object', 'properties' => $properties, 'required' => array_keys($fields)];
    }
}
