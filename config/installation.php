<?php

return [

    // Kode yang diminta wizard instalasi. Hanya diketahui pemegang akses server, sehingga orang lain
    // tidak dapat mengambil alih instalasi yang belum selesai. Tidak dipakai lagi setelah wizard terkunci.
    'token' => env('INSTALL_TOKEN'),

];
