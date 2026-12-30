<?php

namespace App\Filament\Vendor\Resources\Opportunities;

use App\Domain\Evaluation\Enums\AwardStatus;
use App\Domain\Evaluation\Models\Award;
use App\Domain\Sourcing\Enums\ParticipantStatus;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Tendering\Models\TenderAddendum;
use App\Domain\Tendering\Models\TenderObjection;
use App\Domain\Tendering\Models\TenderSchedule;
use App\Filament\Shared\Display;
use App\Filament\Vendor\Resources\Opportunities\Pages\ViewOpportunity;
use App\Filament\Vendor\VendorAccount;
use App\Support\Files\PrivateFile;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;

/** Bagian tender untuk vendor. Peserta lain, daftar hadir, sanggahan pihak lain, dan nilai tidak ditampilkan. */
final class OpportunityTenderSections
{
    /** @return list<Section> */
    public static function details(SourcingPackage $package): array
    {
        $vendorId = VendorAccount::current()->vendor_id;
        $detail = $package->tender()->firstOrFail();
        $addenda = $package->addenda()->with('files')->get();
        $aanwijzing = $package->aanwijzing()->with('minutes')->first();
        $objections = $package->objections()->with('files')->whereRelation('participant', 'vendor_id', $vendorId)->get();
        $winners = $detail->announced_at === null ? '' : $package->awards()->with('vendor')->where('status', AwardStatus::Approved)->get()->map(fn (Award $award): string => (string) $award->vendor?->name)->unique()->implode(', ');

        return array_values(array_filter([
            Section::make(__('Jadwal dan ketentuan tender'))->columns(['default' => 1, 'sm' => 2, 'lg' => 3])->schema([
                Display::badgeEntry('registration', __('Kepesertaan Anda'))->state($package->participants()->where('vendor_id', $vendorId)->first()?->status)->placeholder(__('Belum terdaftar')),
                TextEntry::make('tender_access')->label(__('Peserta tender'))->state($package->access->label()),
                TextEntry::make('tender_envelopes')->label(__('Jumlah sampul'))->state($package->envelope_mode->label()),
                ...$package->schedules()->get()->map(fn (TenderSchedule $schedule): TextEntry => TextEntry::make("schedule_{$schedule->stage->value}")->label($schedule->stage->label())->state($schedule->scheduled_at)->dateTime('d/m/Y H:i')->helperText($schedule->place))->all(),
                TextEntry::make('tender_objection')->label(__('Masa sanggah'))->state($detail->objection_days === 0 ? __('Tidak ada') : __(':days hari kerja', ['days' => $detail->objection_days])),
                TextEntry::make('aanwijzing_minutes')->label(__('Berita acara aanwijzing'))->visible($aanwijzing?->minutes !== null)->html()->state(self::file($aanwijzing?->minutes)),
            ]),
            $addenda->isEmpty() ? null : Section::make(__('Addendum'))->schema([
                RepeatableEntry::make('addendum_rows')->hiddenLabel()->state(fn () => $addenda)
                    ->table([TableColumn::make(__('Nomor')), TableColumn::make(__('Isi perubahan')), TableColumn::make(__('Berkas')), TableColumn::make(__('Waktu'))])
                    ->schema([
                        TextEntry::make('number')->label(__('Nomor')),
                        TextEntry::make('title')->label(__('Isi perubahan'))->weight('bold')->helperText(fn (TenderAddendum $record): string => $record->content),
                        TextEntry::make('file_links')->label(__('Berkas'))->html()->listWithLineBreaks()->placeholder('-')->state(fn (TenderAddendum $record): array => $record->files->map(fn (PrivateFile $file): ?string => self::file($file))->all()),
                        TextEntry::make('created_at')->label(__('Waktu'))->dateTime('d/m/Y H:i'),
                    ]),
            ]),
            $winners === '' ? null : Section::make(__('Pengumuman'))->columns(['default' => 1, 'sm' => 3])->schema([
                TextEntry::make('winners')->label(__('Pemenang'))->state($winners)->weight('bold'),
                TextEntry::make('announced_at')->label(__('Diumumkan'))->state($detail->announced_at)->dateTime('d/m/Y H:i'),
                TextEntry::make('objection_ends_at')->label(__('Sanggahan paling lambat'))->state($detail->objection_ends_at)->dateTime('d/m/Y H:i')->placeholder(__('Tanpa masa sanggah')),
            ]),
            $objections->isEmpty() ? null : Section::make(__('Sanggahan Anda'))->schema([
                RepeatableEntry::make('objection_rows')->hiddenLabel()->state(fn () => $objections)
                    ->table([TableColumn::make(__('Waktu')), TableColumn::make(__('Isi sanggahan')), TableColumn::make(__('Berkas')), TableColumn::make(__('Status')), TableColumn::make(__('Jawaban'))])
                    ->schema([
                        TextEntry::make('submitted_at')->label(__('Waktu'))->dateTime('d/m/Y H:i'), TextEntry::make('content')->label(__('Isi sanggahan')),
                        TextEntry::make('file_links')->label(__('Berkas'))->html()->placeholder('-')->state(fn (TenderObjection $record): array => $record->files->map(fn (PrivateFile $file): ?string => self::file($file))->all()),
                        Display::badgeEntry('status'), TextEntry::make('response')->label(__('Jawaban'))->placeholder(__('Belum dijawab')),
                    ]),
            ]),
        ]));
    }

    /** Hanya untuk vendor yang belum terdaftar. */
    public static function notice(SourcingPackage $package): ?Callout
    {
        if (! $package->acceptsBids() || $package->participants()->where(['vendor_id' => VendorAccount::current()->vendor_id, 'status' => ParticipantStatus::Registered])->exists()) {
            return null;
        }

        return ViewOpportunity::isRegistrable($package)
            ? Callout::make(__('Daftar sebelum menawar'))->warning()->description(__('Daftarkan perusahaan Anda sebelum batas pendaftaran untuk bertanya dan mengirim penawaran.'))
            : Callout::make(__('Pendaftaran ditutup'))->info()->description(__('Batas pendaftaran tender ini sudah lewat.'));
    }

    private static function file(?PrivateFile $file): ?string
    {
        return $file === null ? null : OpportunityInfolist::link($file->url(), $file->original_name);
    }
}
