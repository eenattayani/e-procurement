<?php

// Dijalankan sebagai proses terpisah oleh uji akses bersamaan: waktu mulai, ID petugas, ID PR, dan isi PO dalam JSON base64.

use App\Domain\Administration\Models\User;
use App\Domain\Ordering\Actions\SavePurchaseOrder;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Support\Exceptions\BusinessRuleException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';

(require __DIR__.'/../../bootstrap/app.php')->make(Kernel::class)->bootstrap();

$user = User::query()->findOrFail((int) $argv[2]);
$requisition = PurchaseRequisition::query()->findOrFail((int) $argv[3]);
$data = json_decode((string) base64_decode($argv[4]), true);

while (microtime(true) < (float) $argv[1]) {
    usleep(500);
}

try {
    app(SavePurchaseOrder::class)->execute($user, $data, $requisition);
    echo 'dibuat';
} catch (BusinessRuleException|ValidationException $exception) {
    echo 'ditolak: '.$exception->getMessage();
}
