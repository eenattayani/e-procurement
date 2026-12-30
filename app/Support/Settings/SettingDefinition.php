<?php

namespace App\Support\Settings;

use App\Support\Money\Money;
use Closure;

final readonly class SettingDefinition
{
    /**
     * @param  list<mixed>  $rules
     * @param  (Closure(): array<string, string>)|null  $options
     */
    public function __construct(
        public string $key,
        public SettingType $type,
        public SettingGroup $group,
        public string $label,
        public mixed $default = null,
        public array $rules = [],
        public ?string $help = null,
        public ?Closure $options = null,
    ) {}

    /** Nama field formulir. Titik pada kunci diartikan sebagai array oleh Livewire. */
    public function field(): string
    {
        return str_replace('.', '__', $this->key);
    }

    /** @return array<string, string> */
    public function optionList(): array
    {
        return $this->options ? ($this->options)() : [];
    }

    public function isRequired(): bool
    {
        return in_array('required', $this->rules, true);
    }

    public function cast(mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }

        return match ($this->type) {
            SettingType::Integer => (int) $value,
            SettingType::Money => Money::of((string) $value)->amount,
            SettingType::Boolean => (bool) $value,
            SettingType::MultiSelect => array_values((array) $value),
            default => (string) $value,
        };
    }
}
