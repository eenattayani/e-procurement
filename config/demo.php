<?php

return [

    // Data demo hanya untuk peragaan. Di production, seeder menolak berjalan bila mode ini mati.
    'enabled' => (bool) env('DEMO_MODE', false),

    // Kata sandi semua akun demo. Tidak ada nilai bawaan agar tidak terpasang tanpa sengaja.
    'password' => env('DEMO_PASSWORD'),

];
