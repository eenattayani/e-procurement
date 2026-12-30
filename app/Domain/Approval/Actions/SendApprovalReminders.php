<?php

namespace App\Domain\Approval\Actions;

use App\Domain\Approval\ApprovalNotifier;
use App\Domain\Approval\Enums\ApprovalDocumentType;
use App\Domain\Approval\Enums\ApprovalStatus;
use App\Domain\Approval\Enums\ApprovalStepStatus;
use App\Domain\Approval\Models\ApprovalStep;
use App\Support\Actions\Action;
use Illuminate\Database\Eloquent\Builder;

/** Mengingatkan sekali sehari selama tingkat belum diputuskan. Tidak pernah mengubah keputusan. */
class SendApprovalReminders extends Action
{
    public function __construct(private readonly ApprovalNotifier $notifier) {}

    /** @return int Jumlah tingkat yang diingatkan */
    public function execute(): int
    {
        $sent = 0;

        foreach ($this->overdue()->pluck('id') as $id) {
            $sent += $this->transact(null, function () use ($id): int {
                // Diperiksa ulang setelah dikunci, karena keputusan bisa masuk bersamaan.
                $step = $this->overdue()->with('request')->lockForUpdate()->find($id);

                if ($step === null) {
                    return 0;
                }

                $step->forceFill(['reminded_at' => now()])->save();

                return $this->notifier->overdue($step) > 0 ? 1 : 0;
            });
        }

        return $sent;
    }

    /** @return Builder<ApprovalStep> */
    private function overdue(): Builder
    {
        return ApprovalStep::query()
            ->where('status', ApprovalStepStatus::Pending)
            ->where('due_at', '<', now())
            // Selisih satu jam memberi ruang bagi jadwal harian yang berjalan sedikit lebih awal.
            ->where(fn (Builder $query) => $query->whereNull('reminded_at')->orWhere('reminded_at', '<', now()->subHours(23)))
            ->whereHas('request', fn (Builder $request) => $request->where('status', ApprovalStatus::Pending)->whereIn('document_type', ApprovalDocumentType::enabled()));
    }
}
