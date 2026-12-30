<?php

return [

    // Penyedia layanan kode khusus klien di app/Extensions/<Klien>.
    'providers' => array_values(array_filter(array_map(trim(...), explode(',', (string) env('EXTENSION_PROVIDERS', ''))))),

];
