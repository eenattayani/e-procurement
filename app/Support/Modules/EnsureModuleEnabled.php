<?php

namespace App\Support\Modules;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Middleware route: ->middleware('module:planning'). Berlaku untuk web dan API. */
class EnsureModuleEnabled
{
    public function __construct(private readonly Modules $modules) {}

    public function handle(Request $request, Closure $next, string $module): Response
    {
        $this->modules->ensureEnabled(Module::from($module));

        return $next($request);
    }
}
