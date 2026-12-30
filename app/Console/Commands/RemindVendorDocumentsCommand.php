<?php

namespace App\Console\Commands;

use App\Domain\Vendor\Actions\SendVendorDocumentReminders;
use Illuminate\Console\Command;

class RemindVendorDocumentsCommand extends Command
{
    protected $signature = 'vendors:remind-documents';

    protected $description = 'Mengingatkan vendor tentang dokumen yang akan kedaluwarsa';

    public function handle(SendVendorDocumentReminders $action): int
    {
        $this->info(__(':count pengingat dikirim.', ['count' => $action->execute()]));

        return self::SUCCESS;
    }
}
