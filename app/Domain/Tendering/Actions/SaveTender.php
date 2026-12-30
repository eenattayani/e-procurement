<?php

namespace App\Domain\Tendering\Actions;

use App\Domain\Sourcing\Actions\SavePackage;
use App\Domain\Sourcing\Enums\SourcingType;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\Models\SourcingParticipant;
use App\Domain\Tendering\Enums\EnvelopeMode;
use App\Domain\Tendering\Enums\ScheduleStage;
use App\Domain\Tendering\Enums\TenderAccess;
use App\Support\Modules\Module;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\Rule;

/** Membuat atau mengubah tender selama draft. Aturan item, kriteria, dan bobotnya sama dengan RFQ. */
class SaveTender extends SavePackage
{
    /** Isian jadwal di formulir dan tahapnya. */
    public const array SCHEDULE_FIELDS = [
        'registration_deadline' => ScheduleStage::Registration, 'aanwijzing_at' => ScheduleStage::Aanwijzing, 'opening_at' => ScheduleStage::Opening, 'announcement_at' => ScheduleStage::Announcement,
    ];

    protected function module(): Module
    {
        return Module::Tendering;
    }

    protected function type(): SourcingType
    {
        return SourcingType::Tender;
    }

    protected function rules(): array
    {
        return [
            'access' => ['required', Rule::enum(TenderAccess::class)],
            'envelope_mode' => ['required', Rule::enum(EnvelopeMode::class)],
            'objection_days' => ['required', 'integer', 'between:0,30'],
            'chair_id' => ['nullable', 'integer', 'in_array:evaluator_ids.*'],
            ...array_fill_keys(array_keys(self::SCHEDULE_FIELDS), ['nullable', 'date']),
            'aanwijzing_place' => ['nullable', 'required_with:aanwijzing_at', 'string', 'max:255'],
        ];
    }

    protected function labels(): array
    {
        return [
            'access' => __('Peserta tender'), 'envelope_mode' => __('Jumlah sampul'), 'objection_days' => __('Masa sanggah'), 'chair_id' => __('Ketua panitia'), 'evaluator_ids.*' => __('Panitia'),
            'registration_deadline' => __('Batas pendaftaran'), 'aanwijzing_at' => __('Waktu aanwijzing'), 'aanwijzing_place' => __('Tempat atau tautan aanwijzing'), 'opening_at' => __('Waktu pembukaan'), 'announcement_at' => __('Rencana pengumuman'),
        ];
    }

    protected function attributes(array $validated): array
    {
        return ['access' => $validated['access'], 'envelope_mode' => $validated['envelope_mode']];
    }

    protected function saveDetails(SourcingPackage $package, array $validated): void
    {
        $package->tender()->updateOrCreate([], ['objection_days' => (int) $validated['objection_days']]);

        // Tender terbuka tidak punya undangan. Pesertanya mendaftar sendiri.
        if ($package->access === TenderAccess::Open) {
            $package->participants()->get()->each(fn (SourcingParticipant $participant) => $participant->delete());
        }

        foreach (self::SCHEDULE_FIELDS as $field => $stage) {
            if (blank($validated[$field] ?? null)) {
                $package->schedules()->where('stage', $stage)->get()->each(fn ($schedule) => $schedule->delete());

                continue;
            }

            $package->schedules()->updateOrCreate(['stage' => $stage], [
                'scheduled_at' => Date::parse($validated[$field])->utc(), 'place' => $stage === ScheduleStage::Aanwijzing ? $validated['aanwijzing_place'] : null,
            ]);
        }
    }
}
