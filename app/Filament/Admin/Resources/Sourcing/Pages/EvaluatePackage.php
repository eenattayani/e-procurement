<?php

namespace App\Filament\Admin\Resources\Sourcing\Pages;

use App\Domain\Evaluation\Actions\DeclareConflict;
use App\Domain\Evaluation\Actions\SaveScores;
use App\Domain\Evaluation\Enums\CriterionStage;
use App\Domain\Evaluation\Models\CommitteeMember;
use App\Domain\Evaluation\Models\EvaluationCriterion;
use App\Domain\Evaluation\Models\EvaluationScore;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\LatestOffers;
use App\Domain\Sourcing\Models\Bid;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Filament\Admin\Resources\Sourcing\PackageForm;
use App\Filament\Admin\Resources\Sourcing\SourcingResource;
use App\Filament\Concerns\RunsActions;
use App\Support\Files\PrivateFile;
use App\Support\Money\Quantity;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Pernyataan konflik kepentingan dan nilai milik evaluator yang sedang login. Nilai evaluator lain tidak ditampilkan.
 *
 * @property-read Schema $form
 */
class EvaluatePackage extends Page
{
    use InteractsWithRecord, RunsActions;

    protected static string $resource = SourcingResource::class;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        abort_unless(Gate::allows('evaluate', $this->package()), 403);
        $this->fillScores();
    }

    public function getTitle(): string|Htmlable
    {
        return __('Penilaian :number', ['number' => $this->package()->number]);
    }

    public function getSubheading(): string
    {
        return $this->package()->title;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedSchema::make('form')]);
    }

    public function form(Schema $schema): Schema
    {
        $member = $this->member();

        return $schema->statePath('data')->components(match (true) {
            $member->has_conflict === null => [Callout::make(__('Pernyataan konflik kepentingan'))->warning()
                ->description(__('Nyatakan ada atau tidaknya hubungan dengan peserta sebelum menilai. Gunakan tombol di atas.'))],
            $member->has_conflict => [Callout::make(__('Anda menyatakan ada konflik kepentingan'))->danger()->description(__('Nilai Anda tidak dihitung untuk paket ini.'))],
            $this->package()->status !== SourcingStatus::Evaluation => [Callout::make($this->package()->status === SourcingStatus::Opened ? __('Evaluasi belum dimulai') : __('Penawaran belum dibuka'))->info()->description(__('Penilaian dapat diisi setelah penawaran dibuka dan evaluasi dimulai.'))],
            $this->package()->isScoringLocked() => [Callout::make(__('Hasil evaluasi sudah dikunci'))->info()->description(__('Nilai tidak dapat diubah lagi.'))],
            default => $this->participantSections($member),
        });
    }

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        $canDeclare = fn (bool $isClear): bool => ! $this->package()->isScoringLocked() && $this->package()->status->isCommitteePhase()
            && ($isClear ? $this->member()->has_conflict === null : $this->member()->has_conflict !== true);

        return [
            Action::make('clear')->label(__('Saya bebas konflik'))->visible(fn (): bool => $canDeclare(true))->requiresConfirmation()
                ->modalDescription(__('Saya tidak memiliki hubungan keluarga, kepemilikan, atau kepentingan keuangan dengan peserta mana pun.'))
                ->action(fn () => $this->declare(['has_conflict' => false])),
            Action::make('conflict')->label(__('Laporkan konflik'))->color('danger')->outlined()->visible(fn (): bool => $canDeclare(false))
                ->modalDescription(__('Pernyataan konflik tidak dapat dicabut, dan Anda tidak dapat menilai paket ini.'))
                ->schema([Textarea::make('note')->label(__('Penjelasan'))->required()->maxLength(1000)])
                ->action(fn (array $data) => $this->declare(['has_conflict' => true, 'note' => $data['note']])),
            Action::make('back')->label(__('Lihat :type', ['type' => $this->package()->type->label()]))->color('gray')->url(static::getResource()::getUrl('view', ['record' => $this->package()])),
        ];
    }

    public function saveScores(int $participantId): void
    {
        $key = "p{$participantId}";
        $scores = array_map(function (mixed $row): array {
            $row = is_array($row) ? $row : [];

            return [...$row, 'score' => PackageForm::decimal(is_scalar($row['score'] ?? null) ? (string) $row['score'] : null)];
        }, (array) data_get($this->data, "{$key}.scores", []));

        $this->resetErrorBag();
        self::runAction(fn () => app(SaveScores::class)->execute(auth()->user(), $this->package(), $participantId, $scores), "data.{$key}");
        Notification::make()->success()->title(__('Nilai disimpan'))->send();
    }

    /** @param array<string, mixed> $data */
    private function declare(array $data): void
    {
        self::runInModal(fn () => app(DeclareConflict::class)->execute(auth()->user(), $this->package(), $data));
        Notification::make()->success()->title(__('Pernyataan disimpan'))->send();
        $this->redirect(static::getResource()::getUrl('evaluate', ['record' => $this->package()]));
    }

    /** @return list<Component> */
    private function participantSections(CommitteeMember $member): array
    {
        $criteria = $this->package()->criteria()->get();
        $done = $member->scores()->toBase()->selectRaw('participant_id, COUNT(*) as total')->groupBy('participant_id')->pluck('total', 'participant_id');

        return array_values(app(LatestOffers::class)->openedBids($this->package())->groupBy('participant_id')
            ->map(fn (Collection $bids, int $participantId): Section => $this->participantSection($bids, $participantId, $criteria->all(), (int) ($done[$participantId] ?? 0) >= $criteria->count()))->all());
    }

    /**
     * @param  Collection<int, Bid>  $bids
     * @param  array<int, EvaluationCriterion>  $criteria
     */
    private function participantSection(Collection $bids, int $participantId, array $criteria, bool $isDone): Section
    {
        $offer = $bids->last();
        $files = $bids->flatMap(fn (Bid $bid) => $bid->openedFiles());

        return Section::make((string) $offer?->participant?->vendor?->name)
            ->key("participant-{$participantId}")->statePath("p{$participantId}")->collapsible()
            ->description($isDone ? __('Nilai Anda sudah lengkap.') : __('Belum Anda nilai.'))
            ->schema([
                Grid::make(['default' => 1, 'sm' => 3])->schema([
                    TextEntry::make('delivery')->label(__('Waktu kirim'))->state($offer?->deliveryDays() === null ? '-' : __(':days hari', ['days' => $offer->deliveryDays()])),
                    TextEntry::make('offer_note')->label(__('Catatan peserta'))->state($offer?->openedNote())->placeholder('-'),
                    TextEntry::make('files')->label(__('Dokumen'))->placeholder(__('Tidak ada'))->html()->listWithLineBreaks()
                        ->state($files->map(fn (PrivateFile $file): string => '<a class="text-primary-600 underline" target="_blank" href="'.e($file->url()).'">'.e($file->original_name).'</a>')->values()->all()),
                ]),
                ...array_map(fn (EvaluationCriterion $criterion): Grid => Grid::make(['default' => 1, 'sm' => 2])->schema([
                    $criterion->stage === CriterionStage::Administrative
                        ? Radio::make("scores.{$criterion->id}.passed")->label($criterion->name)->options(['1' => __('Lulus'), '0' => __('Gugur')])->inline()
                        : TextInput::make("scores.{$criterion->id}.score")->label(__(':name (bobot :weight%)', ['name' => $criterion->name, 'weight' => Quantity::format((string) $criterion->weight)]))->inputMode('decimal')->placeholder('0-100'),
                    Textarea::make("scores.{$criterion->id}.note")->label(__('Catatan'))->rows(1)->autosize()->maxLength(1000),
                ]), $criteria),
            ])
            ->footerActions([Action::make("save{$participantId}")->label(__('Simpan nilai'))->action(fn () => $this->saveScores($participantId))]);
    }

    private function fillScores(): void
    {
        $scores = $this->member()->scores()->get();
        $data = [];

        foreach (app(LatestOffers::class)->openedBids($this->package())->pluck('participant_id')->unique() as $participantId) {
            foreach ($this->package()->criteria()->get() as $criterion) {
                $score = $scores->first(fn (EvaluationScore $score): bool => $score->participant_id === $participantId && $score->criterion_id === $criterion->id);
                $data["p{$participantId}"]['scores'][$criterion->id] = [
                    'passed' => $score?->passed === null ? null : ($score->passed ? '1' : '0'),
                    'score' => $score?->score === null ? null : Quantity::format($score->score), 'note' => $score?->note,
                ];
            }
        }

        $this->form->fill($data);
    }

    private function member(): CommitteeMember
    {
        return once(fn (): CommitteeMember => $this->package()->members()->where('user_id', auth()->id())->firstOrFail());
    }

    private function package(): SourcingPackage
    {
        /** @var SourcingPackage */
        return $this->getRecord();
    }
}
