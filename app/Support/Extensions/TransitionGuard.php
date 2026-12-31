<?php

namespace App\Support\Extensions;

use App\Support\Exceptions\BusinessRuleException;

/** Syarat tambahan dari Extensions sebelum status dokumen berubah. */
interface TransitionGuard
{
    /**
     * Berjalan di dalam transaksi, sebelum status disimpan. Dokumen masih berstatus lama.
     *
     * @throws BusinessRuleException Untuk menolak. Pesannya tampil ke pengguna.
     */
    public function check(StatusChange $change): void;
}
