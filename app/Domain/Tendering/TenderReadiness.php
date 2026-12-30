<?php

namespace App\Domain\Tendering;

use App\Domain\Evaluation\Enums\CommitteeRole;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Tendering\Enums\ScheduleStage;
use App\Domain\Tendering\Models\TenderSchedule;

/** Syarat tambahan tender sebelum dipublikasikan. Dipanggil PackageReadiness. */
class TenderReadiness
{
    /** Pembukaan membutuhkan dua anggota panitia berbeda (PRD 4.6). */
    public const int MIN_COMMITTEE = 2;

    /** @return list<string> */
    public function problems(SourcingPackage $package): array
    {
        $schedule = $package->schedules()->get()->mapWithKeys(fn (TenderSchedule $schedule): array => [$schedule->stage->value => $schedule->scheduled_at]);
        [$registration, $aanwijzing, $opening, $announcement] = array_map(fn (ScheduleStage $stage) => $schedule->get($stage->value), [ScheduleStage::Registration, ScheduleStage::Aanwijzing, ScheduleStage::Opening, ScheduleStage::Announcement]);
        $deadline = $package->submission_deadline;
        $members = $package->members()->get();

        return array_values(array_filter([
            $registration === null ? __('Isi batas pendaftaran.') : null,
            $registration?->isPast() ? __('Batas pendaftaran sudah lewat.') : null,
            $registration !== null && $deadline !== null && $registration->gt($deadline) ? __('Batas pendaftaran tidak boleh setelah batas penawaran.') : null,
            $aanwijzing?->isPast() ? __('Waktu aanwijzing sudah lewat.') : null,
            $aanwijzing !== null && $deadline !== null && $aanwijzing->gte($deadline) ? __('Aanwijzing harus sebelum batas penawaran.') : null,
            $opening === null ? __('Isi waktu pembukaan penawaran.') : null,
            $opening !== null && $deadline !== null && $opening->lt($deadline) ? __('Pembukaan penawaran tidak boleh sebelum batas penawaran.') : null,
            $announcement !== null && $opening !== null && $announcement->lt($opening) ? __('Rencana pengumuman tidak boleh sebelum pembukaan penawaran.') : null,
            $members->count() < self::MIN_COMMITTEE ? __('Pilih minimal :min anggota panitia.', ['min' => self::MIN_COMMITTEE]) : null,
            $members->isNotEmpty() && $members->where('role', CommitteeRole::Chair)->count() !== 1 ? __('Pilih ketua panitia.') : null,
            $package->isTwoEnvelope() && ! $package->hasTechnicalCriteria() ? __('Tender dua sampul memerlukan kriteria teknis.') : null,
        ]));
    }
}
