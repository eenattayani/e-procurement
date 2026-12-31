<?php

namespace App\Domain\Integration\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Integration\Models\ApiToken;
use App\Support\Actions\Action;
use App\Support\Audit\Audit;

/** Tetap berjalan saat modul REST API mati, karena mencabut akses tidak boleh terhalang. */
class RevokeApiToken extends Action
{
    public function execute(User $actor, ApiToken $token): void
    {
        $this->authorize($actor, 'delete', $token);

        $this->transact($actor, function () use ($token): void {
            $this->revoke($token);
        });
    }

    /** Dipanggil di dalam transaksi saat akunnya dinonaktifkan. */
    public function revokeAll(User $owner): void
    {
        $owner->tokens()->get()->each(fn (ApiToken $token) => $this->revoke($token));
    }

    private function revoke(ApiToken $token): void
    {
        Audit::record('api_token.revoked', $token, old: ['name' => $token->name, 'scopes' => implode(', ', $token->abilities)]);
        $token->delete();
    }
}
