<?php

namespace App\Domain\Vendor;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\User;
use App\Domain\Vendor\Enums\VendorUserRole;
use App\Domain\Vendor\Models\Vendor;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Support\Facades\Notification;

/** Pesan dikirim lewat antrean setelah transaksi selesai. */
class VendorNotifier
{
    /** @param array<string, string> $data */
    public function vendor(Vendor $vendor, TemplateCode $code, array $data = []): void
    {
        $accounts = $vendor->users()
            ->where(['is_active' => true, 'role' => VendorUserRole::Owner])
            ->whereNotNull('email_verified_at')
            ->get();

        Notification::send($accounts, new TemplatedNotification($code, ['vendor' => $vendor->name, ...$data], url('/vendor'), __('Buka portal vendor')));
    }

    /** @param array<string, string> $data */
    public function staff(Permission $permission, Vendor $vendor, TemplateCode $code, array $data = []): void
    {
        $users = User::query()->permission($permission->value)->where('is_active', true)->get();

        Notification::send($users, new TemplatedNotification(
            $code,
            ['vendor' => $vendor->name, 'nomor' => (string) $vendor->number, ...$data],
            route('filament.admin.resources.vendors.view', $vendor),
            __('Buka data vendor'),
        ));
    }
}
