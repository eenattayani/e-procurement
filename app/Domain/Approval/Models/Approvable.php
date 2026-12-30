<?php

namespace App\Domain\Approval\Models;

use App\Domain\Approval\Enums\ApprovalDocumentType;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Kontrak dokumen yang memakai mesin approval. Bagian umumnya ada di HasApprovals.
 *
 * Ketiga metode on...() dijalankan di dalam transaksi keputusan. Bila gagal, keputusannya ikut batal.
 */
interface Approvable
{
    public function approvalDocumentType(): ApprovalDocumentType;

    /** Judul singkat untuk kotak masuk dan notifikasi. */
    public function approvalSubject(): string;

    /** @return numeric-string */
    public function approvalAmount(): string;

    public function approvalDivisionId(): ?int;

    /** @return list<int> Pengguna yang tidak pernah boleh menyetujui dokumen ini. */
    public function approvalCreatorIds(): array;

    /** @return array<string, string> Ringkasan untuk penyetuju. */
    public function approvalDetails(): array;

    /** @return list<array{description: string, quantity: string, amount: string}> Isi dokumen untuk penyetuju */
    public function approvalLines(): array;

    /** Membaca ulang dokumen dengan kunci baris, mengikuti urutan kunci modulnya. */
    public function lockForApproval(): static;

    /** @return MorphMany<ApprovalRequest, covariant \Illuminate\Database\Eloquent\Model> */
    public function approvalRequests(): MorphMany;

    public function onApproved(ApprovalRequest $request): void;

    public function onRejected(ApprovalRequest $request): void;

    public function onRevisionRequested(ApprovalRequest $request): void;
}
