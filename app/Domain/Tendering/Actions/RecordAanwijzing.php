<?php

namespace App\Domain\Tendering\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Sourcing\Enums\ParticipantStatus;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\SourcingNotifier;
use App\Domain\Tendering\Enums\ScheduleStage;
use App\Domain\Tendering\Models\AanwijzingRecord;
use App\Domain\Tendering\TenderMinutes;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Templates\TemplateCode;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Validator;

/** Mencatat aanwijzing dan menerbitkan berita acaranya ke semua peserta. Koreksi setelahnya memakai addendum. */
class RecordAanwijzing extends TenderAction
{
    public function __construct(private readonly TenderMinutes $minutes, private readonly SourcingNotifier $notifier) {}

    /** @param array<string, mixed> $data */
    public function execute(User $actor, SourcingPackage $package, array $data): AanwijzingRecord
    {
        $this->authorize($actor, 'conduct', $package);
        $validated = Validator::make($data, [
            'held_at' => ['required', 'date', 'before_or_equal:now'], 'place' => ['required', 'string', 'max:255'], 'summary' => ['required', 'string', 'max:20000'],
            'participant_ids' => ['nullable', 'array'], 'participant_ids.*' => ['integer', 'distinct'],
        ], attributes: ['held_at' => __('Waktu pelaksanaan'), 'place' => __('Tempat'), 'summary' => __('Penjelasan'), 'participant_ids' => __('Peserta hadir')])->validate();

        return $this->transact($actor, function () use ($actor, $package, $validated): AanwijzingRecord {
            $package = $this->lock($package, SourcingStatus::Published);
            $held = Date::parse($validated['held_at'])->utc();
            $scheduled = $package->scheduledAt(ScheduleStage::Aanwijzing);

            if (! $package->acceptsBids()) {
                throw new BusinessRuleException(__('Batas penawaran sudah lewat. Berita acara tidak lagi berguna bagi peserta.'));
            }

            if ($package->aanwijzing()->exists()) {
                throw new BusinessRuleException(__('Berita acara aanwijzing sudah diterbitkan. Gunakan addendum untuk perubahan.'));
            }

            if ($scheduled === null || $held->lt($scheduled->copy()->startOfMinute())) {
                throw new BusinessRuleException($scheduled === null ? __('Tender ini tidak menjadwalkan aanwijzing.') : __('Aanwijzing dijadwalkan pada :time.', ['time' => $this->notifier->time($scheduled)]));
            }

            $attendees = array_values(array_map(intval(...), $validated['participant_ids'] ?? []));

            if ($package->participants()->whereKey($attendees)->where('status', ParticipantStatus::Registered)->count() !== count($attendees)) {
                throw new BusinessRuleException(__('Peserta hadir harus peserta yang sudah terdaftar.'));
            }

            $record = $package->aanwijzing()->make(['held_at' => $held, 'place' => $validated['place'], 'summary' => $validated['summary']]);
            $record->forceFill(['recorded_by' => $actor->id])->save();
            $record->attendees()->sync($attendees);
            $this->minutes->aanwijzing($actor, $package, $record);
            Audit::record('sourcing.aanwijzing_recorded', $package, properties: ['note' => __(':count peserta hadir.', ['count' => count($attendees)])]);
            $this->notifier->participants($package, TemplateCode::TenderAanwijzing);

            return $record;
        });
    }
}
