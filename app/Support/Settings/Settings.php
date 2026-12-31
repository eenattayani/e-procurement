<?php

namespace App\Support\Settings;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

class Settings
{
    public const string CACHE_KEY = 'settings';

    /** @var array<string, mixed>|null */
    private ?array $overrides = null;

    public function __construct(private readonly SettingsRegistry $registry) {}

    public function get(string $key): mixed
    {
        $definition = $this->registry->get($key);
        $overrides = $this->overrides();

        if (! array_key_exists($key, $overrides)) {
            return $definition->default;
        }

        $value = $overrides[$key];

        if ($definition->type === SettingType::Secret && is_string($value)) {
            $value = Crypt::decryptString($value);
        }

        return $definition->cast($value);
    }

    public function string(string $key): string
    {
        return (string) $this->get($key);
    }

    public function integer(string $key): int
    {
        return (int) $this->get($key);
    }

    public function boolean(string $key): bool
    {
        return (bool) $this->get($key);
    }

    /** @return list<string> */
    public function list(string $key): array
    {
        return array_values((array) $this->get($key));
    }

    public function timezone(): string
    {
        return $this->string('identity.timezone');
    }

    /** Membaca nilai di dalam transaksi berjalan tanpa menulisnya ke cache bersama. */
    public function reload(): void
    {
        $this->overrides = $this->stored();
    }

    public function flush(): void
    {
        $this->overrides = null;
        Cache::forget(self::CACHE_KEY);
    }

    /** @return array<string, mixed> Nilai rahasia tetap terenkripsi di cache. */
    private function overrides(): array
    {
        return $this->overrides ??= Cache::rememberForever(self::CACHE_KEY, $this->stored(...));
    }

    /** @return array<string, mixed> */
    private function stored(): array
    {
        return Setting::query()->get()->pluck('value', 'key')->all();
    }
}
