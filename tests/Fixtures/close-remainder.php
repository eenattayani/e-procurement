<?php

// Dijalankan sebagai proses terpisah oleh uji akses bersamaan: waktu mulai, ID petugas, ID PR,
// dan isi PO dalam JSON base64 bila proses ini memesan sisanya, bukan menutupnya.

use App\Domain\Administration\Models\User;
use App\Domain\Ordering\Actions\SavePurchaseOrder;
use App\Domain\Requisition\Actions\CloseRequisitionRemainder;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Support\Exceptions\BusinessRuleException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';

(require __DIR__.'/../../bootstrap/app.php')->make(Kernel::class)->bootstrap();

$user = User::query()->findOrFail((int) $argv[2]);
$requisition = PurchaseRequisition::query()->findOrFail((int) $argv[3]);

while (microtime(true) < (float) $argv[1]) {
    usleep(500);
}

try {
    if (isset($argv[4])) {
        app(SavePurchaseOrder::class)->execute($user, json_decode((string) base64_decode($argv[4]), true), $requisition);
        exit('dipesan');
    }

    app(CloseRequisitionRemainder::class)->execute($user, $requisition, 'Uji bersamaan');
    echo 'ditutup';
} catch (BusinessRuleException|AuthorizationException|ValidationException $exception) {
    echo 'ditolak: '.$exception->getMessage();
}
