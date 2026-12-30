<?php

namespace App\Support\Modules;

use Filament\Panel;

/** Untuk Resource Filament milik modul opsional: menu hilang dan URL ditolak. */
trait BelongsToModule
{
    abstract public static function getModule(): Module;

    public static function canAccess(): bool
    {
        return app(Modules::class)->isEnabled(static::getModule()) && parent::canAccess();
    }

    /** @return string|array<string> */
    public static function getRouteMiddleware(Panel $panel): string|array
    {
        return [...(array) parent::getRouteMiddleware($panel), 'module:'.static::getModule()->value];
    }
}
