<?php

namespace App\Domain\Contract;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\User;
use App\Domain\Contract\Models\Contract;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Support\Facades\Notification;

/** Pesan kontrak, dikirim lewat antrean setelah transaksi selesai. */
class ContractNotifier
{
    /** @param array<string, string> $data */
    public function vendor(Contract $contract, TemplateCode $code, array $data = []): void
    {
        $accounts = VendorUser::query()->where(['vendor_id' => $contract->vendor_id, 'is_active' => true])->whereNotNull('email_verified_at')->get();
        Notification::send($accounts, new TemplatedNotification($code, [...$this->data($contract), ...$data], route('filament.vendor.resources.contracts.view', $contract), __('Buka kontrak')));
    }

    /**
     * Pembuat kontrak dan semua pengelola kontrak.
     *
     * @param  array<string, string>  $data
     */
    public function managers(Contract $contract, TemplateCode $code, array $data = []): void
    {
        $users = User::query()->permission(Permission::ContractsManage->value)->where('is_active', true)->get()
            ->merge(User::query()->whereKey($contract->created_by)->where('is_active', true)->get())->unique('id');
        Notification::send($users, new TemplatedNotification($code, [...$this->data($contract), ...$data], route('filament.admin.resources.contracts.view', $contract), __('Buka kontrak')));
    }

    /** @return array<string, string> */
    private function data(Contract $contract): array
    {
        return [
            'nomor' => (string) $contract->number, 'judul' => $contract->title, 'vendor' => (string) $contract->vendor()->first()?->name, 'berakhir' => $contract->ends_at->format('d/m/Y'),
        ];
    }
}
