<?php

namespace App\Domain\Vendor;

use App\Domain\Administration\Models\User;
use App\Domain\Vendor\Models\Vendor;
use App\Support\Audit\AuditEntry;
use App\Support\Settings\Settings;
use Illuminate\Database\Eloquent\Builder;

/** Linimasa dibaca dari audit trail, sehingga tidak ada riwayat kedua yang dapat berbeda. */
class VendorTimeline
{
    /** Catatan internal yang memang ditujukan untuk vendor. */
    private const array NOTES_FOR_VENDOR = ['vendor.revision_requested', 'vendor.deactivated'];

    public function __construct(private readonly Settings $settings) {}

    /** @return list<array{time: string, label: string, actor: string, note: string|null}> */
    public function entries(Vendor $vendor, bool $forVendor): array
    {
        return AuditEntry::query()
            ->with('causer')
            ->where(['subject_type' => $vendor->getMorphClass(), 'subject_id' => $vendor->id])
            ->where('event', 'like', 'vendor.%')
            ->when($forVendor, fn (Builder $query) => $query->where('event', 'not like', 'vendor.blacklist%'))
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(fn (AuditEntry $entry): array => [
                'time' => (string) $entry->created_at?->timezone($this->settings->timezone())->format('d/m/Y H:i'),
                'label' => (string) __("audit.events.{$entry->event}"),
                'actor' => $this->actor($entry, $forVendor),
                'note' => $forVendor && ! in_array($entry->event, self::NOTES_FOR_VENDOR, true) ? null : $entry->properties?->get('note'),
            ])
            ->values()
            ->all();
    }

    private function actor(AuditEntry $entry, bool $forVendor): string
    {
        return match (true) {
            $entry->causer === null => $entry->event === 'vendor.registered' ? __('Pendaftaran mandiri') : __('Sistem'),
            $forVendor && $entry->causer instanceof User => __('Tim pengadaan'),
            default => (string) $entry->causer->getAttribute('name'),
        };
    }
}
