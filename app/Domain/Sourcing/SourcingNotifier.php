<?php

namespace App\Domain\Sourcing;

use App\Domain\Administration\Models\User;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\Models\SourcingParticipant;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Settings\Settings;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Pesan RFQ dan tender. Isinya hanya nomor paket, judul, dan waktu, tidak pernah nominal atau identitas peserta lain (PRD 4.6).
 * Dikirim lewat antrean setelah transaksi selesai.
 */
class SourcingNotifier
{
    public function __construct(private readonly Settings $settings) {}

    /** @param array<string, string> $data */
    public function participants(SourcingPackage $package, TemplateCode $code, array $data = []): void
    {
        foreach ($package->participants()->with('vendor')->get() as $participant) {
            $this->participant($package, $participant, $code, $data);
        }
    }

    /** @param array<string, string> $data */
    public function participant(SourcingPackage $package, SourcingParticipant $participant, TemplateCode $code, array $data = []): void
    {
        if ($participant->vendor !== null) {
            $this->vendor($package, $participant->vendor, $code, $data);
        }
    }

    /** @param array<string, string> $data */
    public function vendor(SourcingPackage $package, Vendor $vendor, TemplateCode $code, array $data = []): void
    {
        $this->send($this->accounts($vendor), $package, $code, ['vendor' => $vendor->name, ...$data], route('filament.vendor.resources.opportunities.view', $package), __('Buka portal vendor'));
    }

    /** @param array<string, string> $data */
    public function owner(SourcingPackage $package, TemplateCode $code, array $data = []): void
    {
        $this->send(User::query()->whereKey($package->created_by)->where('is_active', true)->get(), $package, $code, $data,
            $this->adminUrl($package), __('Buka paket'));
    }

    /**
     * @param  Collection<int, User>  $evaluators
     * @param  array<string, string>  $data
     */
    public function evaluators(SourcingPackage $package, Collection $evaluators, TemplateCode $code, array $data = []): void
    {
        $this->send($evaluators, $package, $code, $data, $this->adminUrl($package), __('Buka paket'));
    }

    /**
     * Semua anggota panitia aktif selain yang melakukan aksi.
     *
     * @param  array<string, string>  $data
     */
    public function committee(SourcingPackage $package, TemplateCode $code, array $data = [], ?int $exceptUserId = null): void
    {
        $this->evaluators($package, User::query()->whereIn('id', $package->members()->select('user_id'))->where('is_active', true)->when($exceptUserId, fn ($query) => $query->whereKeyNot($exceptUserId))->get(), $code, $data);
    }

    private function adminUrl(SourcingPackage $package): string
    {
        return route($package->isTender() ? 'filament.admin.resources.tenders.view' : 'filament.admin.resources.sourcing.view', $package);
    }

    /** @return Collection<int, VendorUser> Semua akun aktif, karena staf vendor juga menyiapkan penawaran */
    private function accounts(Vendor $vendor): Collection
    {
        return VendorUser::query()->where(['vendor_id' => $vendor->id, 'is_active' => true])->whereNotNull('email_verified_at')->get();
    }

    /**
     * @param  Collection<int, covariant User|VendorUser>  $recipients
     * @param  array<string, string>  $data
     */
    private function send(Collection $recipients, SourcingPackage $package, TemplateCode $code, array $data, string $url, string $label): void
    {
        Notification::send($recipients, new TemplatedNotification($code, [
            'paket' => (string) $package->number, 'judul' => $package->title,
            'batas' => $package->submission_deadline === null ? '-' : $this->time($package->submission_deadline), ...$data,
        ], $url, $label));
    }

    public function time(\DateTimeInterface $time): string
    {
        return now()->setTimestamp($time->getTimestamp())->timezone($this->settings->timezone())->format('d/m/Y H:i');
    }
}
