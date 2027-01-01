<?php

use App\Domain\Contract\Actions\RecordContractGuarantee;
use App\Domain\Tendering\Actions\RecordGuarantee;
use Illuminate\Validation\ValidationException;
use Tests\Agreement;
use Tests\Market;

/** Pukul 01.00 WIB, UTC masih tanggal kemarin. Masa berlaku mengikuti tanggal perusahaan (audit A-05). */
it('menolak masa berlaku penawaran yang sudah lewat menurut tanggal perusahaan', function () {
    $market = new Market;
    $package = $market->published();
    $this->travelTo($package->submission_deadline->copy()->subDays(3)->setTime(18, 0));
    $today = now('Asia/Jakarta');
    $bid = fn (string $date) => $market->bid($package, 0, ['5000000', '2000000'], ['valid_until' => $date]);

    expect(fn () => $bid($today->copy()->subDay()->toDateString()))->toThrow(ValidationException::class)
        ->and($bid($today->toDateString())->exists)->toBeTrue();
});

it('menolak jaminan yang sudah lewat menurut tanggal perusahaan', function () {
    $market = new Market;
    $deal = new Agreement($market);
    $contract = $deal->active();
    $award = $market->tenderCompleted()->awards()->sole();
    $this->travelTo(now()->addDay()->setTime(18, 0));
    $data = fn (string $number, string $date): array => ['issuer' => 'Bank Contoh', 'number' => $number, 'amount' => '5000000', 'valid_until' => $date, 'type' => 'performance', 'vendor_id' => $award->vendor_id];
    $today = now('Asia/Jakarta')->toDateString();
    $yesterday = now('Asia/Jakarta')->subDay()->toDateString();

    expect(fn () => app(RecordContractGuarantee::class)->execute($deal->legal, $contract, $data('J-1', $yesterday)))->toThrow(ValidationException::class)
        ->and(app(RecordContractGuarantee::class)->execute($deal->legal, $contract, $data('J-2', $today))->exists)->toBeTrue()
        ->and(fn () => app(RecordGuarantee::class)->execute($market->office->officer, $award->package, $data('J-3', $yesterday)))->toThrow(ValidationException::class)
        ->and(app(RecordGuarantee::class)->execute($market->office->officer, $award->package, $data('J-4', $today))->exists)->toBeTrue();
});
