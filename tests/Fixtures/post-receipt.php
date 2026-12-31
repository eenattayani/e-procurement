<?php

// Dijalankan sebagai proses terpisah oleh uji akses bersamaan: waktu mulai, ID petugas gudang, ID penerimaan.

use App\Domain\Administration\Models\User;
use App\Domain\Receiving\Actions\PostReceipt;
use App\Domain\Receiving\Models\Receipt;
use App\Support\Exceptions\BusinessRuleException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';

(require __DIR__.'/../../bootstrap/app.php')->make(Kernel::class)->bootstrap();

Storage::fake('private');
$user = User::query()->findOrFail((int) $argv[2]);
$receipt = Receipt::query()->findOrFail((int) $argv[3]);

while (microtime(true) < (float) $argv[1]) {
    usleep(500);
}

try {
    app(PostReceipt::class)->execute($user, $receipt);
    echo 'disahkan';
} catch (BusinessRuleException|ValidationException $exception) {
    echo 'ditolak: '.$exception->getMessage();
}
