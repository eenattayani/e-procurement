<?php

namespace App\Http\Middleware;

use App\Domain\Administration\Models\User;
use App\Domain\Integration\Enums\ApiScope;
use App\Support\Audit\RecordActivity;
use App\Support\Demo\DemoMode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Syarat memakai API: akun aktif, 2FA terpenuhi, dan cakupan token. Izin per data tetap diperiksa Policy. */
class EnsureApiAccess
{
    public function __construct(private readonly DemoMode $demo) {}

    public function handle(Request $request, Closure $next, ?string $scope = null): Response
    {
        $user = $request->user();
        // Vendor tidak memiliki token, dan guard sanctum tidak menerima sesi panel.
        abort_unless($user instanceof User, 401);
        $token = $user->currentAccessToken();
        abort_unless($user->is_active, 403, __('Akun pemilik token ini tidak aktif.'));
        abort_if($user->requiresMfa() && ! $user->hasMfaEnabled() && ! $this->demo->protects($user), 403, __('Pemilik token ini harus mengaktifkan 2FA lebih dulu.'));
        abort_if($scope !== null && ! $token->can(ApiScope::from($scope)->value), 403, __('Token ini tidak memiliki cakupan :scope.', ['scope' => $scope]));

        $request->attributes->set(RecordActivity::API_ATTRIBUTE, "{$token->name} (#{$token->id})");

        return $next($request);
    }
}
