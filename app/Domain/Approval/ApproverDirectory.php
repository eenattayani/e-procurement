<?php

namespace App\Domain\Approval;

use App\Domain\Administration\Models\Division;
use App\Domain\Administration\Models\User;
use App\Domain\Approval\Enums\ApproverType;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Approval\Models\ApprovalRuleStep;
use App\Domain\Approval\Models\ApprovalStep;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Settings\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Menerjemahkan tingkat approval menjadi orang yang memegang jabatannya saat ini. */
class ApproverDirectory
{
    public function __construct(private readonly Settings $settings) {}

    /** Satu orang hanya memutuskan satu tingkat, kecuali diizinkan lewat pengaturan (K-09). */
    public function allowsRepeatedApprover(): bool
    {
        return $this->settings->boolean('approval.allow_same_approver');
    }

    /**
     * Pemegang jabatan yang masih boleh memutuskan tingkat ini, di luar penerima delegasi.
     *
     * @return Collection<int, User>
     */
    public function eligible(ApprovalStep $step): Collection
    {
        $request = $step->request;

        return $this->holders($step, $request->division_id)
            ->whereNotIn('id', $this->barred($request))
            ->values();
    }

    /** @return list<int> Pembuat dokumen dan orang yang sudah memutuskan tingkat lain. */
    public function barred(ApprovalRequest $request): array
    {
        return [...$request->excluded_user_ids, ...($this->allowsRepeatedApprover() ? [] : $this->acted($request))];
    }

    /**
     * Memastikan setiap tingkat dapat diputuskan orang yang berbeda, agar dokumen tidak macet di tengah jalan.
     *
     * @param  iterable<ApprovalRuleStep|ApprovalStep>  $steps
     * @param  list<int>  $barred
     */
    public function ensureAssignable(iterable $steps, ?int $divisionId, array $barred): void
    {
        /** @var array<int, int> $assigned Pengguna dan indeks tingkatnya */
        $assigned = [];
        $candidates = [];

        foreach ($steps as $index => $step) {
            $candidates[$index] = $this->holders($step, $divisionId)->pluck('id')->diff($barred)->values()->all();
            $visited = [];

            $isAssigned = $this->allowsRepeatedApprover()
                ? $candidates[$index] !== []
                : $this->assign($index, $candidates, $assigned, $visited);

            if (! $isAssigned) {
                throw new BusinessRuleException(__('Tingkat :sequence (:approver) tidak memiliki penyetuju yang sah. Pembuat dokumen tidak boleh menyetujui, dan satu orang hanya boleh memutuskan satu tingkat. Hubungi administrator untuk melengkapi kepala divisi, peran, atau matriks persetujuan.', [
                    'sequence' => $step->sequence, 'approver' => $step->approverLabel(),
                ]));
            }
        }
    }

    /** @return Collection<int, User> */
    private function holders(ApprovalRuleStep|ApprovalStep $step, ?int $divisionId): Collection
    {
        $query = User::query()->where('is_active', true)->orderBy('id');

        match ($step->approver_type) {
            ApproverType::User => $query->whereKey($step->user_id),
            ApproverType::Role => $query->whereHas('roles', fn (Builder $roles) => $roles->whereKey($step->role_id)),
            ApproverType::DivisionHead => $query->whereIn('id', Division::query()->whereKey($divisionId)->whereNotNull('head_user_id')->select('head_user_id')),
        };

        return $query->get();
    }

    /** @return list<int> */
    private function acted(ApprovalRequest $request): array
    {
        return $request->steps()->whereNotNull('acted_by')->get()
            ->flatMap(fn (ApprovalStep $step): array => [$step->acted_by, $step->on_behalf_of_id])
            ->filter()->unique()->values()->all();
    }

    /**
     * Pencocokan bipartit: memindahkan orang yang sudah terpilih bila tingkat sebelumnya punya pilihan lain.
     *
     * @param  array<int, list<int>>  $candidates
     * @param  array<int, int>  $assigned
     * @param  array<int, true>  $visited
     */
    private function assign(int $index, array $candidates, array &$assigned, array &$visited): bool
    {
        foreach ($candidates[$index] as $user) {
            if (isset($visited[$user])) {
                continue;
            }

            $visited[$user] = true;

            if (! isset($assigned[$user]) || $this->assign($assigned[$user], $candidates, $assigned, $visited)) {
                $assigned[$user] = $index;

                return true;
            }
        }

        return false;
    }
}
