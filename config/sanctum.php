<?php

return [

    // Hanya bearer token. Sesi panel tidak pernah berlaku sebagai akses API.
    'guard' => [],
    'stateful' => [],
    'routes' => false,

    // Masa berlaku ditentukan per token (expires_at).
    'expiration' => null,

    // Awalan tetap memudahkan pemindai rahasia mengenali token yang bocor.
    'token_prefix' => 'eproc_',

];
