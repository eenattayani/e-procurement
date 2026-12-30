<?php

namespace App\Domain\Vendor\Actions;

use App\Domain\Vendor\Enums\ReviewStatus;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Domain\Vendor\Models\VendorDocument;
use App\Domain\Vendor\VendorNotifier;
use App\Support\Settings\Settings;
use App\Support\Templates\TemplateCode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Dijalankan harian. Setiap dokumen mendapat satu pengingat per ambang. Bila jadwal sempat mati,
 * ambang terdekat yang terlewat tetap dikirim saat jadwal hidup kembali.
 */
class SendVendorDocumentReminders extends VendorAction
{
    public function __construct(private readonly Settings $settings, private readonly VendorNotifier $notifier) {}

    /** @return int Jumlah pengingat yang dikirim */
    public function execute(): int
    {
        $thresholds = array_map(intval(...), explode(',', $this->settings->string('vendor.document_reminder_days')));
        sort($thresholds);

        $today = CarbonImmutable::parse(VendorDocument::today(), 'UTC');
        $sent = 0;

        VendorDocument::query()
            ->with(['vendor', 'type'])
            ->where('status', ReviewStatus::Verified)
            ->whereBetween('expires_at', [$today->toDateString(), $today->addDays(max($thresholds))->toDateString()])
            ->whereRelation('vendor', 'status', VendorStatus::Active)
            ->whereHas('type', fn (Builder $query) => $query->where('is_active', true))
            ->chunkById(200, function ($documents) use ($thresholds, $today, &$sent): void {
                foreach ($documents as $document) {
                    $daysLeft = (int) $today->diffInDays($document->expires_at->toDateString());
                    $threshold = collect($thresholds)->first(fn (int $days): bool => $days >= $daysLeft);

                    if ($threshold !== null && $this->remind($document, $threshold, $daysLeft)) {
                        $sent++;
                    }
                }
            });

        return $sent;
    }

    private function remind(VendorDocument $document, int $threshold, int $daysLeft): bool
    {
        return $this->transact(null, function () use ($document, $threshold, $daysLeft): bool {
            // Unique constraint menjamin satu pengingat walau jadwal berjalan dua kali bersamaan.
            $isFirst = DB::table('vendor_reminders')->insertOrIgnore([
                'subject_type' => $document->getMorphClass(), 'subject_id' => $document->id, 'days_before' => $threshold, 'sent_at' => now(),
            ]) === 1;

            if ($isFirst) {
                $this->notifier->vendor($document->vendor, TemplateCode::VendorDocumentExpiring, [
                    'jenis' => $document->type->name,
                    'tanggal' => (string) $document->expires_at?->format('d/m/Y'),
                    'sisa_hari' => (string) $daysLeft,
                ]);
            }

            return $isFirst;
        });
    }
}
