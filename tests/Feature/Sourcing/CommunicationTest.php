<?php

use App\Domain\Evaluation\Actions\LockEvaluation;
use App\Domain\Sourcing\Actions\AnswerClarification;
use App\Domain\Sourcing\Actions\AnswerQuestion;
use App\Domain\Sourcing\Actions\AskQuestion;
use App\Domain\Sourcing\Actions\RequestClarification;
use App\Domain\Sourcing\Actions\StartNegotiation;
use App\Domain\Sourcing\LatestOffers;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\Market;

beforeEach(function () {
    $this->market = new Market;
    $this->officer = $this->market->office->officer;
});

it('menjawab pertanyaan ke semua peserta tanpa identitas penanya', function () {
    Notification::fake();
    $package = $this->market->published();
    $question = app(AskQuestion::class)->execute($this->market->vendors[0], $package, 'Apakah garansi 3 tahun? - PT A');
    $name = $this->market->vendors[0]->vendor->name;

    Notification::assertSentTo($this->officer, TemplatedNotification::class, fn (TemplatedNotification $sent): bool => $sent->code === TemplateCode::RfqQuestionAsked && ! str_contains(json_encode($sent->data), $name));

    app(AnswerQuestion::class)->execute($this->officer, $question, ['published_question' => 'Apakah garansi 3 tahun?', 'answer' => 'Ya']);
    foreach ($this->market->vendors as $account) {
        Notification::assertSentTo($account, TemplatedNotification::class, fn (TemplatedNotification $sent): bool => $sent->code === TemplateCode::RfqQuestionAnswered && ! str_contains(json_encode($sent->data), 'garansi'));
    }

    expect($question->refresh()->published_question)->toBe('Apakah garansi 3 tahun?')
        ->and($this->market->vendors[1]->can('view', $question))->toBeFalse()
        ->and(fn () => app(AnswerQuestion::class)->execute($this->officer, $question, ['published_question' => 'x', 'answer' => 'Tidak']))->toThrow(BusinessRuleException::class)
        ->and(fn () => app(AskQuestion::class)->execute($this->market->vendor(), $package, 'Boleh ikut?'))->toThrow(AuthorizationException::class);

    $this->travelTo($package->submission_deadline);
    expect(fn () => app(AskQuestion::class)->execute($this->market->vendors[0], $package, 'Terlambat?'))->toThrow(BusinessRuleException::class);
});

it('meminta klarifikasi tanpa mengubah harga', function () {
    $package = $this->market->opened();
    $participant = $this->market->participant($package, 0);
    $before = app(LatestOffers::class)->prices($package)[$participant->id];
    $clarification = app(RequestClarification::class)->execute($this->officer, $package, ['participant_id' => $participant->id, 'question' => 'Merek apa?']);

    expect(fn () => app(AnswerClarification::class)->execute($this->market->vendors[1], $clarification, 'Merek B'))->toThrow(AuthorizationException::class);
    app(AnswerClarification::class)->execute($this->market->vendors[0], $clarification, 'Merek A');
    expect($clarification->refresh()->answer)->toBe('Merek A')
        ->and(fn () => app(AnswerClarification::class)->execute($this->market->vendors[0], $clarification, 'Merek C'))->toThrow(BusinessRuleException::class)
        ->and(array_map(fn ($price) => $price->total, app(LatestOffers::class)->prices($package)[$participant->id]))->toBe(array_map(fn ($price) => $price->total, $before));

    $sealed = $this->market->published();
    expect(fn () => app(RequestClarification::class)->execute($this->officer, $sealed, ['participant_id' => $this->market->participant($sealed, 0)->id, 'question' => 'x']))->toThrow(BusinessRuleException::class);
});

it('menjalankan negosiasi tersegel dan memakai harga terakhir', function () {
    $package = $this->market->evaluated();
    [$a, $b] = [$this->market->participant($package, 0), $this->market->participant($package, 1)];
    expect($package->results()->where('participant_id', $b->id)->value('rank'))->toBe(1);

    app(StartNegotiation::class)->execute($this->officer, $package, ['participant_ids' => [$a->id, $b->id], 'deadline' => now()->addDays(2)->toIso8601String(), 'note' => 'Harga terbaik']);

    expect(fn () => $this->market->propose($package))->toThrow(BusinessRuleException::class, 'Buka dulu')
        ->and(fn () => $this->market->bid($package, 2, ['1000000', '1000000']))->toThrow(BusinessRuleException::class, 'tidak termasuk peserta')
        ->and(fn () => $this->market->bid($package, 0, ['5000001', '2000000']))->toThrow(BusinessRuleException::class, 'tidak boleh lebih tinggi');

    $bid = $this->market->bid($package, 0, ['4000000', '1500000']);
    expect($this->officer->can('view', $bid))->toBeFalse()
        ->and(app(LatestOffers::class)->prices($package)[$a->id][$package->items()->first()->id]->unit_price)->toBe('5000000.00');

    $package = $this->market->open($package);
    expect(app(LatestOffers::class)->prices($package)[$a->id][$package->items()->first()->id]->unit_price)->toBe('4000000.00')
        // Vendor kedua tidak mengirim, sehingga harga lamanya tetap berlaku.
        ->and(app(LatestOffers::class)->prices($package)[$b->id][$package->items()->first()->id]->unit_price)->toBe('4500000.00')
        ->and($package->results()->where('participant_id', $a->id)->value('rank'))->toBe(1)
        ->and($package->results()->where('participant_id', $b->id)->value('rank'))->toBe(2)
        // Nilai teknis tidak berubah karena negosiasi hanya mengenai harga.
        ->and($package->results()->where('participant_id', $a->id)->value('technical_score'))->toBe('80.0000');
});

it('menolak negosiasi sebelum evaluasi dikunci atau dengan peserta yang gugur', function () {
    $package = $this->market->opened();
    $data = fn (int $vendor): array => ['participant_ids' => [$this->market->participant($package, $vendor)->id], 'deadline' => now()->addDays(2)->toIso8601String()];
    expect(fn () => app(StartNegotiation::class)->execute($this->officer, $package, $data(0)))->toThrow(BusinessRuleException::class, 'Kunci hasil evaluasi');

    $this->market->score($package, [['80', '80'], ['50', '50'], ['80', '80']]);
    app(LockEvaluation::class)->execute($this->officer, $package);
    expect(fn () => app(StartNegotiation::class)->execute($this->officer, $package, $data(1)))->toThrow(BusinessRuleException::class, 'lulus evaluasi')
        ->and(fn () => app(StartNegotiation::class)->execute($this->officer, $package, [...$data(0), 'deadline' => now()->subDay()->toIso8601String()]))->toThrow(ValidationException::class);
});
