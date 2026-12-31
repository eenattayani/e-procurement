<?php

namespace App\Support\Extensions;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Dikirim setelah transaksi tersimpan. Pendengarnya tidak dapat lagi membatalkan perubahan. */
final readonly class DocumentStatusChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public StatusChange $change) {}
}
