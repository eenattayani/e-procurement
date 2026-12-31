<?php

namespace App\Http\Middleware;

use App\Domain\Installation\InstallationState;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Selama aplikasi belum dipasang, semua halaman menuju wizard instalasi. */
class EnsureInstalled
{
    /** Yang dibutuhkan wizard sendiri dan pemeriksaan kesehatan server. */
    private const array ALLOWED = ['install', 'livewire-*', 'up'];

    public function __construct(private readonly InstallationState $state) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is(...self::ALLOWED) || $this->state->isInstalled()) {
            return $next($request);
        }

        abort_if($request->expectsJson() || $request->is('api/*'), 503, __('Aplikasi belum dipasang.'));

        return redirect()->route('install');
    }
}
