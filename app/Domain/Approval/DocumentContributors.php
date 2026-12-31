<?php

namespace App\Domain\Approval;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\Enums\ApprovalStatus;
use App\Domain\Approval\Models\Approvable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Siapa saja yang pernah menyusun isi sebuah dokumen, bukan hanya yang pertama membukanya (PRD 2 butir 1 sampai 3).
 * Dicatat oleh Action yang mengubah isi, di dalam transaksi dan kunci dokumennya.
 */
class DocumentContributors
{
    public function record(User $user, Model $document): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Penyusun dokumen hanya boleh dicatat di dalam transaksi dokumennya.');
        }

        DB::table('document_contributors')->upsert(
            [['document_type' => $document->getMorphClass(), 'document_id' => $document->getKey(), 'user_id' => $user->id, 'cycle' => $this->cycle($document), 'created_at' => now()]],
            ['document_type', 'document_id', 'user_id', 'cycle'],
            ['user_id'],
        );
    }

    /** @return list<int> Penyusun isi yang belum pernah disetujui. Isi versi sebelumnya sudah diputuskan orang lain. */
    public function pending(Model $document): array
    {
        return $this->ids($document->getMorphClass(), [$document->getKey()], $this->cycle($document));
    }

    /**
     * @param  list<int>  $documentIds
     * @return list<int> Semua penyusun sepanjang umur dokumen
     */
    public function ever(string $documentType, array $documentIds): array
    {
        return $this->ids($documentType, $documentIds);
    }

    /**
     * @param  list<int>  $documentIds
     * @return list<int>
     */
    private function ids(string $type, array $documentIds, ?int $cycle = null): array
    {
        return DB::table('document_contributors')->where('document_type', $type)->whereIn('document_id', $documentIds)
            ->when($cycle !== null, fn ($query) => $query->where('cycle', $cycle))
            ->distinct()->pluck('user_id')->map(intval(...))->values()->all();
    }

    private function cycle(Model $document): int
    {
        return $document instanceof Approvable ? $document->approvalRequests()->where('status', ApprovalStatus::Approved)->count() : 0;
    }
}
