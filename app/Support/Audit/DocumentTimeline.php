<?php

namespace App\Support\Audit;

use App\Support\Settings\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Linimasa dokumen internal, dibaca dari audit trail agar tidak ada riwayat kedua yang dapat berbeda. */
class DocumentTimeline
{
    public function __construct(private readonly Settings $settings) {}

    /**
     * @param  list<string>  $groups  Awalan peristiwa, misalnya `requisition` dan `approval`
     * @return list<array{time: string, label: string, actor: string, note: string|null}>
     */
    public function entries(Model $document, array $groups): array
    {
        return AuditEntry::query()->with(['causer', 'onBehalfOf'])
            ->where(['subject_type' => $document->getMorphClass(), 'subject_id' => $document->getKey()])
            ->where(function (Builder $query) use ($groups): void {
                foreach ($groups as $group) {
                    $query->orWhere('event', 'like', "{$group}.%");
                }
            })
            ->latest('id')->limit(100)->get()
            ->map(fn (AuditEntry $entry): array => [
                'time' => (string) $entry->created_at?->timezone($this->settings->timezone())->format('d/m/Y H:i'),
                'label' => $this->label($entry),
                'actor' => $this->actor($entry),
                'note' => $entry->properties?->get('note'),
            ])->values()->all();
    }

    private function label(AuditEntry $entry): string
    {
        $label = (string) __("audit.events.{$entry->event}");
        $approver = $entry->properties?->get('approver');

        return $approver === null ? $label : "{$label} ({$approver})";
    }

    private function actor(AuditEntry $entry): string
    {
        $name = $entry->causer === null ? __('Sistem') : (string) $entry->causer->getAttribute('name');

        return $entry->onBehalfOf === null ? $name : __(':name atas nama :principal', ['name' => $name, 'principal' => $entry->onBehalfOf->name]);
    }
}
