<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Administration\Models\User;
use App\Domain\Integration\Models\ApiToken;
use App\Http\Api\Field;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Dipakai integrasi untuk memeriksa sambungan dan masa berlaku tokennya. */
class TokenController
{
    /** @return array<string, Field> */
    public static function fields(): array
    {
        return [
            'name' => Field::text(__('Nama token')),
            'owner' => Field::text(__('Pemilik akun'), 'tokenable.name'),
            'scopes' => Field::strings(__('Cakupan'), 'abilities'),
            'expires_at' => Field::dateTime(__('Berlaku sampai')),
        ];
    }

    public function __invoke(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var ApiToken $token */
        $token = $user->currentAccessToken();

        return new JsonResponse(['data' => Field::read(self::fields(), $token)]);
    }
}
