<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\OpenApi;
use Illuminate\Http\JsonResponse;

class OpenApiController
{
    public function __invoke(OpenApi $api): JsonResponse
    {
        return new JsonResponse($api->document(), options: JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }
}
