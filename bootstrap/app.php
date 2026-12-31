<?php

use App\Http\Api\ApiErrors;
use App\Http\Middleware\EnsureApiAccess;
use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\LimitFailedApiLogins;
use App\Http\Middleware\SecurityHeaders;
use App\Support\Modules\EnsureModuleEnabled;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // API selalu menjawab 401. Halaman panel memakai pengalihan milik Filament sendiri.
        $middleware->redirectGuestsTo(fn (): ?string => null);
        // Tanpa ini Laravel memindahkan pemeriksaan token ke depan status modul dan penahan penebak token.
        $middleware->prependToPriorityList(AuthenticatesRequests::class, LimitFailedApiLogins::class);
        $middleware->prependToPriorityList(LimitFailedApiLogins::class, EnsureModuleEnabled::class);
        // Tautan di email dibangun dari alamat permintaan, jadi host selain APP_URL ditolak. Tidak berlaku di lokal.
        $middleware->trustHosts(at: fn (): array => ['^'.preg_quote((string) parse_url((string) config('app.url'), PHP_URL_HOST)).'$'], subdomains: false);
        $middleware->append([SecurityHeaders::class, EnsureInstalled::class]);
        $middleware->alias(['module' => EnsureModuleEnabled::class, 'scope' => EnsureApiAccess::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['current_password', 'password', 'password_confirmation', 'passwordConfirmation', 'currentPassword', 'code', 'recoveryCode']);
        $exceptions->render(ApiErrors::render(...));
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
