<?php

namespace App\Filament\Admin\Resources\Tenders;

use App\Domain\Sourcing\Enums\RoundType;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\Models\SourcingParticipant;
use App\Domain\Sourcing\Models\SourcingRound;
use App\Domain\Tendering\Actions\ConfirmOpening;
use App\Domain\Tendering\Enums\ObjectionStatus;
use App\Domain\Tendering\Models\BidOpening;
use App\Domain\Tendering\Models\BidOpeningConfirmation;
use App\Domain\Tendering\Models\TenderSchedule;
use App\Domain\Tendering\OpeningPlan;
use App\Filament\Admin\Resources\Sourcing\PackageInfolist;
use App\Filament\Shared\Display;
use App\Support\Files\PrivateFile;
use App\Support\Settings\Settings;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;

/** Bagian halaman paket yang hanya ada pada tender. */
final class TenderSections
{
    /** @return list<Section> */
    public static function details(SourcingPackage $package): array
    {
        $detail = $package->tender()->firstOrFail();
        $schedules = $package->schedules()->get();
        $participants = $package->participants()->with('vendor')->orderBy('id')->get();
        $openings = $package->openings()->with(['round', 'confirmations.user', 'minutes'])->get();
        $aanwijzing = $package->aanwijzing()->with(['attendees.vendor', 'recorder', 'minutes'])->first();

        return array_values(array_filter([
            Section::make(__('Ketentuan dan jadwal tender'))->columns(['default' => 1, 'sm' => 2, 'lg' => 4])->schema([
                TextEntry::make('tender_access')->label(__('Peserta tender'))->state($package->access->label()),
                TextEntry::make('tender_envelopes')->label(__('Jumlah sampul'))->state($package->envelope_mode->label()),
                TextEntry::make('tender_objection')->label(__('Masa sanggah'))->state($detail->objection_days === 0 ? __('Tidak ada') : __(':days hari kerja', ['days' => $detail->objection_days])),
                TextEntry::make('tender_objection_end')->label(__('Masa sanggah berakhir'))->state($detail->objection_ends_at)->dateTime('d/m/Y H:i')->visible($detail->objection_ends_at !== null),
                ...$schedules->map(fn (TenderSchedule $schedule): TextEntry => TextEntry::make("schedule_{$schedule->stage->value}")->label($schedule->stage->label())->state($schedule->scheduled_at)->dateTime('d/m/Y H:i')->helperText($schedule->place))->all(),
                TextEntry::make('tender_announced')->label(__('Diumumkan'))->state($detail->announced_at)->dateTime('d/m/Y H:i')->visible($detail->announced_at !== null),
            ]),
            $package->published_at === null && $participants->isEmpty() ? null : Section::make(__('Peserta'))->collapsible()->schema([
                RepeatableEntry::make('participant_rows')->hiddenLabel()->state(fn () => $participants)->placeholder(__('Belum ada vendor yang mendaftar.'))
                    ->table([TableColumn::make(__('Vendor')), TableColumn::make(__('Status')), TableColumn::make(__('Terdaftar'))])
                    ->schema([
                        TextEntry::make('vendor.name')->label(__('Vendor')), Display::badgeEntry('status'),
                        TextEntry::make('registered_at')->label(__('Terdaftar'))->dateTime('d/m/Y H:i')->placeholder('-'),
                    ]),
            ]),
            $aanwijzing === null ? null : Section::make(__('Aanwijzing'))->collapsible()->columns(['default' => 1, 'sm' => 2, 'lg' => 4])->schema([
                TextEntry::make('aanwijzing_held')->label(__('Waktu pelaksanaan'))->state($aanwijzing->held_at)->dateTime('d/m/Y H:i'),
                TextEntry::make('aanwijzing_place')->label(__('Tempat'))->state($aanwijzing->place),
                TextEntry::make('aanwijzing_recorder')->label(__('Dicatat oleh'))->state($aanwijzing->recorder?->name),
                TextEntry::make('aanwijzing_minutes')->label(__('Berita acara'))->state(self::link($aanwijzing->minutes))->html()->placeholder('-'),
                TextEntry::make('aanwijzing_summary')->label(__('Penjelasan'))->state($aanwijzing->summary)->columnSpanFull()->extraAttributes(['class' => 'whitespace-pre-line']),
                TextEntry::make('aanwijzing_attendees')->label(__('Peserta hadir'))->helperText(__('Tidak dimuat di berita acara untuk peserta.'))->placeholder(__('Tidak ada'))->listWithLineBreaks()->columnSpanFull()
                    ->state($aanwijzing->attendees->map(fn (SourcingParticipant $participant): string => (string) $participant->vendor?->name)->all()),
            ]),
            $openings->isEmpty() ? null : Section::make(__('Pembukaan penawaran'))->collapsible()->schema([
                RepeatableEntry::make('opening_rows')->hiddenLabel()->state(fn () => $openings)
                    ->table([TableColumn::make(__('Putaran')), TableColumn::make(__('Sampul')), TableColumn::make(__('Status')), TableColumn::make(__('Dikonfirmasi')), TableColumn::make(__('Dibuka')), TableColumn::make(__('Berita acara'))])
                    ->schema([
                        TextEntry::make('round_label')->label(__('Putaran'))->state(fn (BidOpening $record): ?string => $record->round?->label()),
                        TextEntry::make('kind_label')->label(__('Sampul'))->state(fn (BidOpening $record): string => $record->envelope_kind->label()),
                        Display::badgeEntry('status'),
                        TextEntry::make('confirmed_by')->label(__('Dikonfirmasi'))->listWithLineBreaks()
                            ->state(fn (BidOpening $record): array => $record->confirmations->map(fn (BidOpeningConfirmation $confirmation): string => $confirmation->user?->name.', '.self::time($confirmation->confirmed_at))->all()),
                        TextEntry::make('opened_at')->label(__('Dibuka'))->dateTime('d/m/Y H:i')->placeholder('-'),
                        TextEntry::make('minutes_link')->label(__('Berita acara'))->html()->placeholder('-')->state(fn (BidOpening $record): ?string => self::link($record->minutes)),
                    ]),
            ]),
        ]));
    }

    /** @return list<Callout> Langkah berikutnya, sesuai tahap tender */
    public static function notices(SourcingPackage $package): array
    {
        $round = $package->currentRound()->firstOrFail();
        $detail = $package->tender()->firstOrFail();

        return match ($package->status) {
            SourcingStatus::Published, SourcingStatus::SubmissionClosed => [$package->acceptsBids()
                ? Callout::make(__('Penawaran masih tersegel'))->info()->description(__('Isi dan pengirim penawaran baru terlihat setelah dua anggota panitia membukanya sesuai jadwal.'))
                : self::opening($package, $round)],
            SourcingStatus::Opened => [Callout::make(__('Penawaran sudah dibuka'))->success()->description(__('Berita acara pembukaan sudah dibuat. Mulai evaluasi agar panitia dapat menilai.'))],
            SourcingStatus::Evaluation => self::evaluation($package, $round),
            SourcingStatus::Awarded => [Callout::make(__('Pemenang disetujui'))->warning()->description(__('Peserta belum mengetahui hasilnya. Umumkan pemenang untuk melanjutkan.'))],
            SourcingStatus::Objection => [match (true) {
                $package->objections()->where('status', ObjectionStatus::Submitted)->exists() => Callout::make(__('Ada sanggahan yang belum dijawab'))->warning()->description(__('Jawab di tab Sanggahan. Tender tidak dapat diselesaikan sebelum semuanya terjawab.')),
                $detail->acceptsObjections() => Callout::make(__('Masa sanggah berjalan'))->info()->description(__('Berakhir :time. PO baru dapat dibuat setelah tender selesai.', ['time' => self::time($detail->objection_ends_at)])),
                default => Callout::make(__('Masa sanggah berakhir'))->success()->description(__('Sistem menyelesaikan tender secara berkala, atau selesaikan sekarang.')),
            }],
            SourcingStatus::Completed => [Callout::make(__('Tender selesai'))->success()->description(__('PO dapat dibuat untuk pemenang.'))],
            default => [],
        };
    }

    /** @return list<Callout> */
    private static function evaluation(SourcingPackage $package, SourcingRound $round): array
    {
        if ($round->opened_at === null) {
            return [$round->isOpenForBids()
                ? Callout::make(__('Negosiasi berjalan'))->info()->description(__('Harga baru tersegel sampai batas waktu negosiasi.')) : self::opening($package, $round)];
        }

        return [match (true) {
            ! $package->isScoringLocked() => PackageInfolist::progress($package),
            $package->evaluation_locked_at === null => self::opening($package, $round),
            $package->objections()->where('status', ObjectionStatus::Accepted)->exists() => Callout::make(__('Sanggahan diterima'))->warning()
                ->description(__('Penetapan sebelumnya dicabut dan nilai tetap terkunci. Usulkan pemenang lain beserta alasannya, atau nyatakan tender gagal lalu buat tender ulang.')),
            default => Callout::make(__('Hasil evaluasi terkunci'))->success()->description(__('Usulkan pemenang, atau mulai negosiasi harga dengan peserta yang lulus.')),
        }];
    }

    private static function opening(SourcingPackage $package, SourcingRound $round): Callout
    {
        $plan = app(OpeningPlan::class);
        $isPrice = $round->opened_at !== null;

        if ($round->type === RoundType::Initial && ! $isPrice && $round->submittedCount() === 0) {
            return Callout::make(__('Tidak ada penawaran'))->danger()->description(__('Nyatakan tender ini gagal, lalu buat tender ulang bila masih dibutuhkan.'));
        }

        if ($isPrice && $plan->qualifiedIds($package) === []) {
            return Callout::make(__('Tidak ada peserta yang lulus evaluasi teknis'))->danger()->description(__('Sampul harga tetap tersegel. Nyatakan tender ini gagal, lalu buat tender ulang bila masih dibutuhkan.'));
        }

        $opensAt = $plan->opensAt($package, $round);

        if (now()->lt($opensAt)) {
            return Callout::make(__('Menunggu jadwal pembukaan'))->info()->description(__('Penawaran dibuka oleh dua anggota panitia mulai :time.', ['time' => self::time($opensAt)]));
        }

        $confirmed = BidOpening::query()->where(['round_id' => $round->id, 'envelope_kind' => $plan->dueKind($package, $round)])->first()?->confirmations()->count() ?? 0;

        return Callout::make($isPrice ? __('Sampul harga siap dibuka') : __('Siap dibuka'))->warning()->description(__(':confirmed dari :required anggota panitia sudah mengonfirmasi.', ['confirmed' => $confirmed, 'required' => ConfirmOpening::REQUIRED])
            .($isPrice ? ' '.__('Hanya sampul peserta yang lulus evaluasi teknis yang dibuka.') : ''));
    }

    private static function link(?PrivateFile $file): ?string
    {
        return $file === null ? null : '<a class="text-primary-600 underline dark:text-primary-400" target="_blank" href="'.e($file->url()).'">'.e($file->original_name).'</a>';
    }

    private static function time(?\DateTimeInterface $at): string
    {
        return $at === null ? '-' : now()->setTimestamp($at->getTimestamp())->timezone(app(Settings::class)->timezone())->format('d/m/Y H:i');
    }
}
