<?php

namespace App\Domain\Tendering;

use App\Domain\Sourcing\Enums\BidStatus;
use App\Domain\Sourcing\Enums\EnvelopeKind;
use App\Domain\Sourcing\Enums\ParticipantStatus;
use App\Domain\Sourcing\Enums\RoundType;
use App\Domain\Sourcing\Models\Bid;
use App\Domain\Sourcing\Models\BidItemPrice;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\Models\SourcingQuestion;
use App\Domain\Sourcing\SourcingNotifier;
use App\Domain\Tendering\Models\AanwijzingRecord;
use App\Domain\Tendering\Models\BidOpening;
use App\Domain\Tendering\Models\BidOpeningConfirmation;
use App\Support\Files\PrivateFile;
use App\Support\Files\StorePrivateFile;
use App\Support\Money\Money;
use App\Support\Pdf\Letterhead;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplateRenderer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Membuat PDF berita acara dan menyimpannya sekali. Berkasnya tidak dibuat ulang agar isinya tidak berubah. */
class TenderMinutes
{
    public function __construct(
        private readonly Letterhead $letterhead,
        private readonly TemplateRenderer $templates,
        private readonly StorePrivateFile $files,
        private readonly SourcingNotifier $notifier,
    ) {}

    /** Dibaca semua peserta, sehingga daftar hadir dan nama penanya tidak ditulis (PRD 4.6). */
    public function aanwijzing(Model $actor, SourcingPackage $package, AanwijzingRecord $record): PrivateFile
    {
        $questions = $package->questions()->whereNotNull('published_at')->orderBy('published_at')->orderBy('id')->get();

        return $this->store($actor, $package, $record, TemplateCode::AanwijzingMinutes, 'berita-acara-aanwijzing', [
            __('Tender') => "{$package->number} - {$package->title}", __('Waktu') => $this->notifier->time($record->held_at), __('Tempat') => $record->place, __('Dicatat oleh') => (string) $record->recorder?->name,
        ], [
            ['heading' => __('Penjelasan'), 'text' => $record->summary],
            ['heading' => __('Tanya jawab'), 'columns' => [__('Pertanyaan'), __('Jawaban')], 'rows' => $questions->map(fn (SourcingQuestion $question): array => [(string) $question->published_question, (string) $question->answer])->all()],
        ]);
    }

    public function opening(Model $actor, SourcingPackage $package, BidOpening $opening): PrivateFile
    {
        $round = $opening->round()->firstOrFail();
        $bids = $round->bids()->with(['participant.vendor', 'envelopes' => fn ($envelopes) => $envelopes->where('kind', $opening->envelope_kind)->with(['prices', 'files'])])->where('status', BidStatus::Submitted)->orderBy('submitted_at')->orderBy('id')->get();
        $hasPrices = $opening->envelope_kind->hasPrices();
        $rows = $bids->map(function (Bid $bid) use ($hasPrices): array {
            $isOpened = $bid->openedEnvelopes()->isNotEmpty();

            return [
                (string) $bid->participant?->vendor?->name, $bid->receipt_code, $this->notifier->time($bid->submitted_at),
                $isOpened ? (string) $bid->openedFiles()->count() : '-',
                ...($hasPrices ? [$isOpened ? $bid->openedPrices()->reduce(fn (Money $sum, BidItemPrice $price): Money => $sum->add(Money::of($price->total)), Money::zero())->format() : __('Tidak dibuka, tidak lulus evaluasi teknis')] : []),
            ];
        })->all();
        $absent = $round->type === RoundType::Initial && $opening->envelope_kind !== EnvelopeKind::Price
            ? $package->participants()->with('vendor')->where('status', ParticipantStatus::Registered)->whereNotIn('id', $bids->pluck('participant_id'))->get()->map(fn ($participant): string => (string) $participant->vendor?->name)->implode("\n") : '';

        return $this->store($actor, $package, $opening, TemplateCode::OpeningMinutes, 'berita-acara-pembukaan-'.Str::slug($opening->envelope_kind->label()).($round->sequence > 1 ? "-{$round->sequence}" : ''), [
            __('Tender') => "{$package->number} - {$package->title}", __('Putaran') => $round->label(), __('Sampul') => $opening->envelope_kind->label(),
            __('Batas penawaran') => $this->notifier->time($round->deadline), __('Waktu pembukaan') => $this->notifier->time($opening->opened_at ?? now()),
        ], [
            ['heading' => __('Panitia yang membuka'), 'columns' => [__('Nama'), __('Waktu konfirmasi')], 'rows' => $opening->confirmations()->with('user')->get()->map(fn (BidOpeningConfirmation $confirmation): array => [(string) $confirmation->user?->name, $this->notifier->time($confirmation->confirmed_at)])->all()],
            ['heading' => __('Penawaran yang diterima'), 'columns' => [__('Peserta'), __('Tanda terima'), __('Dikirim'), __('Berkas'), ...($hasPrices ? [__('Total sebelum pajak')] : [])], 'rows' => $rows],
            ...($absent === '' ? [] : [['heading' => __('Terdaftar tetapi tidak menawar'), 'text' => $absent]]),
        ]);
    }

    /**
     * @param  array<string, string>  $facts
     * @param  list<array<string, mixed>>  $sections
     */
    private function store(Model $actor, SourcingPackage $package, Model $owner, TemplateCode $code, string $name, array $facts, array $sections): PrivateFile
    {
        $text = $this->templates->render($code, ['nomor' => (string) $package->number, 'judul' => $package->title]);

        return $this->files->generated($actor, $this->letterhead->render('pdf.minutes', ['title' => $text['subject'], 'closing' => $text['body'], 'number' => (string) $package->number, 'facts' => $facts, 'sections' => $sections]),
            "{$name}.pdf", 'minutes', $owner);
    }
}
