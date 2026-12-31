<?php

// Dijalankan sebagai proses terpisah oleh uji akses bersamaan: waktu mulai, ID petugas, ID invoice, nominal, dan nomor referensi.

use App\Domain\Administration\Models\User;
use App\Domain\Invoicing\Actions\RecordInvoicePayment;
use App\Domain\Invoicing\Models\Invoice;
use App\Support\Exceptions\BusinessRuleException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';

(require __DIR__.'/../../bootstrap/app.php')->make(Kernel::class)->bootstrap();

Storage::fake('private');
$user = User::query()->findOrFail((int) $argv[2]);
$invoice = Invoice::query()->findOrFail((int) $argv[3]);
$data = ['amount' => $argv[4], 'paid_at' => Invoice::today(), 'reference' => $argv[5], 'file' => UploadedFile::fake()->createWithContent('bukti.pdf', "%PDF-1.4\n%%EOF")];

while (microtime(true) < (float) $argv[1]) {
    usleep(500);
}

try {
    app(RecordInvoicePayment::class)->execute($user, $invoice, $data);
    echo 'dibayar';
} catch (BusinessRuleException|ValidationException $exception) {
    echo 'ditolak: '.$exception->getMessage();
}
