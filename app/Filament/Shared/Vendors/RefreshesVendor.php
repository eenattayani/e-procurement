<?php

namespace App\Filament\Shared\Vendors;

use Livewire\Attributes\On;

/** Untuk halaman detail vendor, agar kotak status mengikuti perubahan di tabel dokumen dan rekening. */
trait RefreshesVendor
{
    #[On('vendor-changed')]
    public function refreshVendor(): void
    {
        $this->getRecord()->refresh();
    }
}
