<?php

namespace App\Support\Modules;

use App\Support\Exceptions\ModuleDisabledException;
use Illuminate\Support\Facades\Cache;

class Modules
{
    public const string CACHE_KEY = 'module-states';

    /** @var array<string, bool>|null */
    private ?array $states = null;

    public function isEnabled(Module $module): bool
    {
        $this->states ??= Cache::rememberForever(
            self::CACHE_KEY,
            fn (): array => ModuleState::query()->toBase()->pluck('is_enabled', 'module')->map(fn (mixed $value): bool => (bool) $value)->all(),
        );

        return $this->states[$module->value] ?? true;
    }

    public function ensureEnabled(Module $module): void
    {
        if (! $this->isEnabled($module)) {
            throw new ModuleDisabledException($module);
        }
    }

    public function flush(): void
    {
        $this->states = null;
        Cache::forget(self::CACHE_KEY);
    }
}
