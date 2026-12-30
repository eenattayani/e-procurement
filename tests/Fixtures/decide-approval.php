<?php

// Dijalankan sebagai proses terpisah oleh uji akses bersamaan: waktu mulai, ID pengguna, ID tingkat.

use App\Domain\Administration\Models\User;
use App\Domain\Approval\Actions\DecideApproval;
use App\Domain\Approval\Enums\ApprovalDecision;
use App\Domain\Approval\Models\ApprovalStep;
use App\Support\Exceptions\BusinessRuleException;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';

(require __DIR__.'/../../bootstrap/app.php')->make(Kernel::class)->bootstrap();

$user = User::query()->findOrFail((int) $argv[2]);
$step = ApprovalStep::query()->with('request')->findOrFail((int) $argv[3]);

while (microtime(true) < (float) $argv[1]) {
    usleep(500);
}

try {
    app(DecideApproval::class)->execute($user, $step, ApprovalDecision::Approve);
    echo 'disetujui';
} catch (BusinessRuleException $exception) {
    echo 'ditolak: '.$exception->getMessage();
}
