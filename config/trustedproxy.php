<?php

return [

    // Alamat proxy HTTPS di depan aplikasi, dipisah koma. Kosong berarti header X-Forwarded-* diabaikan, sehingga alamat IP
    // di log login dan pembatasan percobaan tidak dapat dipalsukan. Pakai * hanya bila aplikasi tidak dapat dihubungi langsung.
    'proxies' => env('TRUSTED_PROXIES') ?: null,

];
