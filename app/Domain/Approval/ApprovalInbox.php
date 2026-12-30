<?php

namespace App\Domain\Approval;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\User;
use App\Domain\Approval\Enums\ApprovalDocumentType;
use App\Domain\Approval\Enums\ApprovalStatus;
use App\Domain\Approval\Enums\ApprovalStepStatus;
use App\Domain\Approval\Enums\ApproverType;
use App\Domain\Approval\Models\ApprovalDelegation;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Approval\Models\ApprovalStep;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya penentu siapa yang boleh memutuskan sebuah tingkat.
 * Kotak masuk, Policy, dan DecideApproval memakai syarat yang sama.
 */
class ApprovalInbox
{
    public function __construct(private readonly ApproverDirectory $directory) {}

    /** @return Builder<ApprovalStep> Tingkat yang menunggu keputusan pengguna ini, termasuk lewat delegasi. */
    public function pendingFor(User $user): Builder
    {
        $principals = $this->principals($user);

        return $this->open()->where(function (Builder $query) use ($principals, $user): void {
            $query->whereRaw('1 = 0');

            foreach ($principals as $principal) {
                $query->orWhere(fn (Builder $q) => $this->constrain($q, $principal, $user));
            }
        });
    }

    /**
     * Atas nama siapa pengguna dapat memutuskan tingkat ini. Wewenang sendiri didahulukan dari delegasi.
     *
     * @return int|null ID pemegang wewenang, atau null bila tidak berwenang
     */
    public function capacity(User $user, ApprovalStep $step): ?int
    {
        foreach ($this->principals($user) as $principal) {
            if ($this->open()->whereKey($step->id)->where(fn (Builder $q) => $this->constrain($q, $principal, $user))->exists()) {
                return $principal['id'];
            }
        }

        return null;
    }

    /** Penyetuju dapat membaca dokumen walau tidak punya izin lihat umum. */
    public function involves(User $user, Model $document): bool
    {
        $ofDocument = fn (Builder $request) => $request->where(['approvable_type' => $document->getMorphClass(), 'approvable_id' => $document->getKey()]);

        return ApprovalStep::query()->whereHas('request', $ofDocument)
            ->where(fn (Builder $query) => $query->where('acted_by', $user->id)->orWhere('on_behalf_of_id', $user->id))->exists()
            || $this->pendingFor($user)->whereHas('request', $ofDocument)->exists();
    }

    /** @return Builder<ApprovalRequest> Yang diajukan, diputuskan, atau menunggu pengguna ini. Izin lihat semua membuka seluruhnya. */
    public function requestsVisibleTo(User $user): Builder
    {
        $query = ApprovalRequest::query();

        return $user->checkPermissionTo(Permission::ApprovalsViewAll->value, 'web') ? $query : $query->where(fn (Builder $own) => $own
            ->where('submitted_by', $user->id)
            ->orWhereHas('steps', fn (Builder $step) => $step->where(fn (Builder $q) => $q->where('acted_by', $user->id)->orWhere('on_behalf_of_id', $user->id)))
            ->orWhereIn('id', $this->pendingFor($user)->select('request_id')));
    }

    /** @return Builder<ApprovalStep> */
    private function open(): Builder
    {
        return ApprovalStep::query()
            ->where('approval_steps.status', ApprovalStepStatus::Pending)
            ->whereHas('request', fn (Builder $request) => $request->where('status', ApprovalStatus::Pending)->whereIn('document_type', ApprovalDocumentType::enabled()));
    }

    /** @return list<array{id: int, type: ApprovalDocumentType|null}> Diri sendiri, lalu pemberi delegasi yang masih berlaku. */
    private function principals(User $user): array
    {
        if (! $user->is_active) {
            return [];
        }

        $delegations = ApprovalDelegation::query()->inEffect()
            ->where('delegate_id', $user->id)
            ->whereRelation('delegator', 'is_active', true)
            ->orderBy('id')->get();

        return [
            ['id' => $user->id, 'type' => null],
            ...$delegations->map(fn (ApprovalDelegation $delegation): array => ['id' => $delegation->delegator_id, 'type' => $delegation->document_type])->all(),
        ];
    }

    /**
     * @param  Builder<ApprovalStep>  $query
     * @param  array{id: int, type: ApprovalDocumentType|null}  $principal
     */
    private function constrain(Builder $query, array $principal, User $actor): void
    {
        $people = array_values(array_unique([$principal['id'], $actor->id]));
        $roles = DB::table(config('permission.table_names.model_has_roles'))
            ->where(['model_type' => $actor->getMorphClass(), 'model_id' => $principal['id']])->select('role_id');

        $query
            ->whereHas('request', function (Builder $request) use ($principal, $people): void {
                $request->when($principal['type'], fn (Builder $q, ApprovalDocumentType $type) => $q->where('document_type', $type));

                // Pembuat tidak boleh memutuskan, baik sendiri maupun sebagai pemberi atau penerima delegasi.
                foreach ($people as $id) {
                    $request->whereJsonDoesntContain('excluded_user_ids', $id);
                }
            })
            ->where(fn (Builder $approver) => $approver
                ->where(fn (Builder $q) => $q->where('approver_type', ApproverType::User)->where('user_id', $principal['id']))
                ->orWhere(fn (Builder $q) => $q->where('approver_type', ApproverType::Role)->whereIn('role_id', $roles))
                ->orWhere(fn (Builder $q) => $q->where('approver_type', ApproverType::DivisionHead)->whereHas('request.division', fn (Builder $division) => $division->where('head_user_id', $principal['id']))));

        if (! $this->directory->allowsRepeatedApprover()) {
            $query->whereNotExists(fn ($other) => $other->from('approval_steps as decided')
                ->whereColumn('decided.request_id', 'approval_steps.request_id')
                ->where(fn ($q) => $q->whereIn('decided.acted_by', $people)->orWhereIn('decided.on_behalf_of_id', $people)));
        }
    }
}
