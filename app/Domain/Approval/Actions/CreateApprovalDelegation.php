<?php

namespace App\Domain\Approval\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\Enums\ApprovalDocumentType;
use App\Domain\Approval\Models\ApprovalDelegation;
use App\Support\Actions\Action;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Hanya pemilik wewenang yang dapat mendelegasikan. Administrator pun tidak dapat melakukannya untuk orang lain. */
class CreateApprovalDelegation extends Action
{
    /** @param array<string, mixed> $data */
    public function execute(User $actor, array $data): ApprovalDelegation
    {
        $this->authorize($actor, 'create', ApprovalDelegation::class);

        if (($data['document_type'] ?? null) instanceof ApprovalDocumentType) {
            $data['document_type'] = $data['document_type']->value;
        }

        $today = ApprovalDelegation::today();
        $validated = Validator::make($data, [
            'delegate_id' => ['required', 'integer', Rule::notIn([$actor->id]), Rule::exists('users', 'id')->where('is_active', true)],
            'starts_at' => ['required', 'date_format:Y-m-d', "after_or_equal:{$today}"],
            'ends_at' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_at'],
            'document_type' => ['nullable', Rule::enum(ApprovalDocumentType::class)],
            'reason' => ['required', 'string', 'max:500'],
        ], ['delegate_id.not_in' => __('Pilih orang lain sebagai penerima delegasi.')], [
            'delegate_id' => __('Penerima delegasi'), 'starts_at' => __('Mulai'), 'ends_at' => __('Sampai'), 'document_type' => __('Jenis dokumen'), 'reason' => __('Alasan'),
        ])->validate();

        return $this->transact($actor, function () use ($actor, $validated): ApprovalDelegation {
            User::query()->lockForUpdate()->findOrFail($actor->id);

            $overlaps = ApprovalDelegation::query()
                ->where('delegator_id', $actor->id)->whereNull('revoked_at')
                ->where('starts_at', '<=', $validated['ends_at'])->where('ends_at', '>=', $validated['starts_at'])
                ->when($validated['document_type'] ?? null, fn (Builder $query, string $type) => $query->where(fn (Builder $q) => $q->whereNull('document_type')->orWhere('document_type', $type)))
                ->exists();

            if ($overlaps) {
                throw ValidationException::withMessages(['starts_at' => __('Anda sudah memiliki delegasi pada periode ini. Cabut delegasi lama lebih dulu.')]);
            }

            $delegation = new ApprovalDelegation($validated);
            $delegation->delegator()->associate($actor);
            $delegation->save();

            $delegation->delegate?->notify(new TemplatedNotification(TemplateCode::ApprovalDelegated, [
                'pemberi' => $actor->name,
                'mulai' => $delegation->starts_at->format('d/m/Y'),
                'sampai' => $delegation->ends_at->format('d/m/Y'),
                'jenis' => $delegation->document_type?->label() ?? __('Semua dokumen'),
            ], route('filament.admin.resources.approvals.index'), __('Buka kotak masuk')));

            return $delegation;
        });
    }
}
