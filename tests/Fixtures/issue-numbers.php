<?php

// Dijalankan sebagai proses terpisah oleh uji akses bersamaan.

use App\Support\Numbering\DocumentNumberGenerator;
use App\Support\Numbering\DocumentType;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

(require __DIR__.'/../../bootstrap/app.php')->make(Kernel::class)->bootstrap();

// Semua proses mulai pada saat yang sama agar benar-benar berebut.
while (microtime(true) < (float) $argv[1]) {
    usleep(500);
}

foreach (range(1, (int) $argv[2]) as $ignored) {
    echo DB::transaction(fn () => app(DocumentNumberGenerator::class)->next(DocumentType::PurchaseRequisition), 5).PHP_EOL;
}
