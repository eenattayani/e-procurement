<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Pembatas biasa berjalan setelah token dikenali. Ini menahan penebak token sebelum menyentuh database. */
class LimitFailedApiLogins
{
    private const int ATTEMPTS = 30;

    public function __construct(private readonly RateLimiter $limiter) {}

    public function handle(Request $request, Closure $next): Response
    {
        $key = 'api-unauthenticated:'.$request->ip();

        if ($this->limiter->tooManyAttempts($key, self::ATTEMPTS)) {
            throw new ThrottleRequestsException(headers: ['Retry-After' => $this->limiter->availableIn($key)]);
        }

        $response = $next($request);

        if ($response->getStatusCode() === 401) {
            $this->limiter->hit($key);
        }

        return $response;
    }
}
