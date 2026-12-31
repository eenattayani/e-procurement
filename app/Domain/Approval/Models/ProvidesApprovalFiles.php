<?php

namespace App\Domain\Approval\Models;

use App\Support\Files\PrivateFile;
use Illuminate\Support\Collection;

/** Dokumen yang lampirannya perlu dibaca penyetuju di halaman persetujuan. */
interface ProvidesApprovalFiles
{
    /** @return Collection<int, PrivateFile> */
    public function approvalFiles(): Collection;
}
