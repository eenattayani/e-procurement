<?php

namespace App\Domain\Sourcing\Actions;

use App\Domain\Administration\Models\User;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\SourcingNotifier;
use App\Domain\Tendering\Enums\ScheduleStage;
use App\Domain\Tendering\Models\TenderSchedule;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Templates\TemplateCode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Validator;

/** Hanya sebelum batas waktu lewat, dengan alasan dan pemberitahuan ke semua peserta (PRD 4.6). */
class ExtendDeadline extends SourcingAction
{
    public function __construct(private readonly SourcingNotifier $notifier) {}

    /** @param array<string, mixed> $data */
    public function execute(User $actor, SourcingPackage $package, array $data): SourcingPackage
    {
        $this->authorize($actor, 'manage', $package);
        $validated = Validator::make($data, ['deadline' => ['required', 'date'], 'reason' => ['required', 'string', 'max:1000'], 'registration_deadline' => ['nullable', 'date', 'after:now', 'before_or_equal:deadline']],
            attributes: ['deadline' => __('Batas waktu baru'), 'reason' => __('Alasan'), 'registration_deadline' => __('Batas pendaftaran baru')])->validate();

        return $this->transact($actor, function () use ($actor, $package, $validated): SourcingPackage {
            $package = $this->lock($package, SourcingStatus::Published);
            $round = $this->lockCurrentRound($package);
            $old = $round->deadline;
            $new = Date::parse($validated['deadline'])->utc();

            if (! $package->acceptsBids()) {
                throw new BusinessRuleException(__('Batas waktu sudah lewat, sehingga tidak dapat diperpanjang.'));
            }

            if ($new->lte($old)) {
                throw new BusinessRuleException(__('Batas waktu baru harus setelah :old.', ['old' => $this->notifier->time($old)]));
            }

            $package->extensions()->make(['old_deadline' => $old, 'new_deadline' => $new, 'reason' => $validated['reason']])->forceFill(['extended_by' => $actor->id])->save();
            $round->fill(['deadline' => $new])->save();
            $package->fill(['submission_deadline' => $new])->save();
            $this->moveSchedules($package, $new, isset($validated['registration_deadline']) ? Date::parse($validated['registration_deadline'])->utc() : null);
            Audit::record('sourcing.extended', $package, ['submission_deadline' => $this->notifier->time($old)], ['submission_deadline' => $this->notifier->time($new)], ['note' => $validated['reason']]);
            $this->notifier->participants($package, TemplateCode::RfqExtended, ['alasan' => $validated['reason']]);

            return $package;
        });
    }

    /** Pembukaan tender tidak boleh mendahului batas penawaran yang baru. */
    private function moveSchedules(SourcingPackage $package, Carbon $deadline, ?Carbon $registration): void
    {
        if (! $package->isTender()) {
            return;
        }

        if ($registration !== null) {
            $package->schedules()->updateOrCreate(['stage' => ScheduleStage::Registration], ['scheduled_at' => $registration]);
        }

        $order = [ScheduleStage::Opening, ScheduleStage::Announcement];
        $package->schedules()->whereIn('stage', $order)->where('scheduled_at', '<', $deadline)->get()->each(fn (TenderSchedule $schedule) => $schedule->fill(['scheduled_at' => $deadline])->save());
    }
}
