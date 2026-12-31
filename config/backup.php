<?php

return [

    // Folder tempat deploy/backup/backup.sh menulis hasilnya (BACKUP_STATUS_DIR). Aplikasi hanya membacanya (K-28).
    'status_path' => env('BACKUP_STATUS_PATH', storage_path('app/backup')),

    // Jadwalnya harian. Dua jam tambahan memberi waktu bagi proses yang lama.
    'max_age_hours' => 26,

];
