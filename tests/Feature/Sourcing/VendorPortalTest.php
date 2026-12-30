<?php

use App\Domain\Evaluation\Actions\LockEvaluation;
use App\Domain\Ordering\Actions\RevisePurchaseOrder;
use App\Domain\Ordering\Actions\SavePurchaseOrder;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Sourcing\Actions\AnswerQuestion;
use App\Domain\Sourcing\Actions\AskQuestion;
use App\Domain\Sourcing\Actions\RequestClarification;
use App\Domain\Sourcing\Actions\StartNegotiation;
use App\Domain\Sourcing\Models\Bid;
use App\Domain\Sourcing\SealedBidReader;
use App\Filament\Vendor\Resources\Opportunities\Pages\ListOpportunities;
use App\Filament\Vendor\Resources\Opportunities\Pages\PrepareBid;
use App\Filament\Vendor\Resources\Opportunities\Pages\ViewOpportunity;
use App\Filament\Vendor\Resources\Opportunities\RelationManagers\ClarificationsRelationManager;
use App\Filament\Vendor\Resources\Opportunities\RelationManagers\QuestionsRelationManager;
use App\Filament\Vendor\Resources\Orders\Pages\ListOrders;
use App\Filament\Vendor\Resources\Orders\Pages\ViewOrder;
use App\Support\Files\PrivateFile;
use Tests\Market;

use function Pest\Livewire\livewire;

beforeEach(fn () => $this->market = new Market);

it('mengirim, mengganti, dan menarik penawaran dari portal', function () {
    $package = $this->market->published();
    [$laptop, $printer] = $package->items()->get()->all();
    [$owner, $rival] = $this->market->vendors;
    actingInVendor($owner);

    livewire(ListOpportunities::class)->assertCanSeeTableRecords([$package]);
    $view = livewire(ViewOpportunity::class, ['record' => $package->id])->assertSee('Penawaran tersegel')->assertActionVisible('bid')->assertActionHidden('withdraw')
        ->assertDontSee([$rival->vendor->name, $this->market->evaluator->name, $this->market->office->officer->name]);
    expect($view->get('data'))->toBeEmpty();

    livewire(PrepareBid::class, ['record' => $package->id])
        ->fillForm(['delivery_days' => '14', 'valid_until' => now()->addDays(30)->toDateString(), 'files' => [pdfUpload('harga.pdf')]])
        ->set("data.items.{$laptop->id}.unit_price", '4.500.000')->call('submit')->assertHasErrors(["data.items.{$printer->id}.unit_price"])
        ->set("data.items.{$printer->id}.unit_price", '1.900.000')->set("data.items.{$printer->id}.discount", '100.000')->assertSee('Rp52.500.000')
        ->call('submit')->assertHasNoErrors()->assertNotified('Penawaran diterima');
    $bid = Bid::query()->sole();
    expect(app(SealedBidReader::class)->forVendor($owner, $bid)['files'][0]['name'])->toBe('harga.pdf');

    livewire(ViewOpportunity::class, ['record' => $package->id])->assertSee(['Rp52.500.000', $bid->receipt_code, 'harga.pdf']);
    livewire(PrepareBid::class, ['record' => $package->id])->assertFormSet(["items.{$laptop->id}.unit_price" => '4.500.000'])
        ->set("data.items.{$laptop->id}.unit_price", '4.400.000')->call('submit')->assertHasNoErrors();
    $latest = Bid::query()->latest('id')->firstOrFail();
    expect($latest->version)->toBe(2)->and(app(SealedBidReader::class)->forVendor($owner, $latest)['files'])->toHaveCount(1);

    livewire(ViewOpportunity::class, ['record' => $package->id])->callAction('withdraw')->assertHasNoActionErrors();
    expect($package->currentRound()->firstOrFail()->submittedCount())->toBe(0);

    actingInVendor($rival);
    livewire(ViewOpportunity::class, ['record' => $package->id])->assertDontSee([$latest->receipt_code, 'harga.pdf', $owner->vendor->name, 'Rp52.500.000']);
});

it('menutup formulir penawaran setelah batas waktu', function () {
    $package = $this->market->published();
    actingInVendor($this->market->vendors[0]);
    $page = livewire(PrepareBid::class, ['record' => $package->id])->fillForm(['delivery_days' => '1', 'valid_until' => now()->addMonths(3)->toDateString()]);
    foreach ($package->items()->pluck('id') as $id) {
        $page->set("data.items.{$id}.unit_price", '1000');
    }
    $this->travelTo($package->submission_deadline->addSecond());
    $page->call('submit')->assertNotified('Tidak dapat diproses');
    livewire(PrepareBid::class, ['record' => $package->id])->assertRedirect();
    livewire(ViewOpportunity::class, ['record' => $package->id])->assertActionHidden('bid')->assertActionHidden('ask');
    expect(Bid::query()->count())->toBe(0);
});

it('menyembunyikan RFQ, PO, dan berkas vendor lain walau ID atau URL ditebak', function () {
    $package = $this->market->published(['vendor_ids' => array_map(fn ($account) => $account->vendor_id, $this->market->vendors)]);
    $this->market->bid($package, 0, ['5000000', '2000000'], ['files' => [pdfUpload('rahasia.pdf')]]);
    $file = PrivateFile::query()->where('is_sealed', true)->sole();
    $order = $this->market->sentOrder();
    $draft = $this->market->draft();
    $outsider = $this->market->vendor();

    actingInVendor($outsider);
    livewire(ListOpportunities::class)->assertCanNotSeeTableRecords([$package, $draft]);
    livewire(ListOrders::class)->assertCanNotSeeTableRecords([$order]);
    foreach ([ViewOpportunity::class => $package, PrepareBid::class => $package, ViewOrder::class => $order] as $page => $record) {
        livewire($page, ['record' => $record->id])->assertNotFound();
    }
    $this->get(ViewOpportunity::getUrl(['record' => $package->id]))->assertNotFound();
    $this->get(ViewOrder::getUrl(['record' => $order->id]))->assertNotFound();
    $this->get(route('orders.pdf', ['order' => $order->id]))->assertNotFound();
    $this->get(route('files.download', $file->uuid))->assertNotFound();

    actingInVendor($this->market->vendors[2]);
    livewire(ViewOpportunity::class, ['record' => $draft->id])->assertNotFound();
    $this->get(route('files.download', $file->uuid))->assertNotFound();
});

it('menganonimkan tanya jawab bagi peserta lain', function () {
    $package = $this->market->published();
    [$asker, $other] = $this->market->vendors;
    $question = app(AskQuestion::class)->execute($asker, $package, 'Kami PT Penanya, apakah boleh merek lain?');
    $open = fn () => livewire(QuestionsRelationManager::class, ['ownerRecord' => $package->refresh(), 'pageClass' => ViewOpportunity::class]);

    actingInVendor($other);
    $open()->assertCanNotSeeTableRecords([$question]);
    app(AnswerQuestion::class)->execute($this->market->office->officer, $question, ['published_question' => 'Apakah boleh merek lain?', 'answer' => 'Boleh setara']);
    $open()->assertSee(['Apakah boleh merek lain?', 'Boleh setara'])->assertDontSee(['PT Penanya', $asker->vendor->name, 'Pertanyaan Anda']);
    actingInVendor($asker);
    $open()->assertSee(['PT Penanya', 'Pertanyaan Anda']);
    livewire(ViewOpportunity::class, ['record' => $package->id])->callAction('ask', ['question' => 'Pertanyaan kedua'])->assertHasNoActionErrors();
    expect($package->questions()->count())->toBe(2);
});

it('menangani klarifikasi, negosiasi, dan hasil milik sendiri', function () {
    $package = $this->market->opened();
    $officer = $this->market->office->officer;
    $clarification = app(RequestClarification::class)->execute($officer, $package, ['participant_id' => $this->market->participant($package, 1)->id, 'question' => 'Mohon jelaskan garansi']);
    [$loser, $winner] = $this->market->vendors;

    actingInVendor($loser);
    expect(ClarificationsRelationManager::canViewForRecord($package, ViewOpportunity::class))->toBeFalse();
    livewire(ClarificationsRelationManager::class, ['ownerRecord' => $package, 'pageClass' => ViewOpportunity::class])->assertForbidden();
    actingInVendor($winner);
    livewire(ClarificationsRelationManager::class, ['ownerRecord' => $package, 'pageClass' => ViewOpportunity::class])
        ->callTableAction('answer', $clarification, ['answer' => 'Dua tahun'])->assertHasNoTableActionErrors();
    expect($clarification->refresh()->answer)->toBe('Dua tahun');

    $this->market->score($package, [['80', '80'], ['80', '80'], ['80', '80']]);
    app(LockEvaluation::class)->execute($officer, $package);
    app(StartNegotiation::class)->execute($officer, $package, ['participant_ids' => [$this->market->participant($package, 1)->id], 'deadline' => now()->addDay()->toIso8601String(), 'note' => 'Harap harga terbaik']);
    [$laptop] = $package->items()->get()->all();

    actingInVendor($loser);
    livewire(ViewOpportunity::class, ['record' => $package->id])->assertActionHidden('bid')->assertDontSee('Harap harga terbaik');
    actingInVendor($winner);
    livewire(ViewOpportunity::class, ['record' => $package->id])->assertSee('Harap harga terbaik')->assertActionVisible('bid');
    livewire(PrepareBid::class, ['record' => $package->id])->set("data.items.{$laptop->id}.unit_price", '6.000.000')->call('submit')->assertNotified('Tidak dapat diproses')
        ->set("data.items.{$laptop->id}.unit_price", '4.300.000')->call('submit')->assertHasNoErrors();

    $package = $this->market->propose($this->market->open($package));
    actingInVendor($loser);
    livewire(ViewOpportunity::class, ['record' => $package->id])->assertSee('Evaluasi')->assertDontSee('Persetujuan pemenang');
    $this->market->approve($package);
    livewire(ViewOpportunity::class, ['record' => $package->id])->assertSee('Belum terpilih')->assertDontSee([$winner->vendor->name, 'Peringkat']);
    actingInVendor($winner);
    livewire(ViewOpportunity::class, ['record' => $package->id])->assertSee('Penawaran Anda terpilih');
});

it('menampilkan versi PO terakhir yang dikirim dan menerima konfirmasi', function () {
    $order = $this->market->sentOrder();
    $winner = $this->market->vendors[1];
    actingInVendor($winner);
    livewire(ListOrders::class)->assertCanSeeTableRecords([$order])->assertSee('Rp52.600.000');
    livewire(ViewOrder::class, ['record' => $order->id])->assertSee(['Rp52.600.000', 'Gudang utama'])->callAction('acknowledge', ['note' => 'Siap'])->assertHasNoActionErrors();
    expect($order->refresh()->status)->toBe(OrderStatus::Acknowledged);

    $officer = $this->market->office->officer;
    $revised = app(RevisePurchaseOrder::class)->execute($officer, $order, 'Alasan internal');
    app(SavePurchaseOrder::class)->execute($officer, $this->market->orderData($order->award, ['5', '0'], ['delivery_address' => 'Alamat belum disetujui', 'lock_version' => $revised->lock_version]), $revised);
    foreach ([ListOrders::class => [], ViewOrder::class => ['record' => $order->id]] as $page => $parameters) {
        livewire($page, $parameters)->assertSee(['Sedang direvisi', 'Rp52.600.000'])->assertDontSee(['Rp22.500.000', 'Alamat belum disetujui']);
    }
    livewire(ViewOrder::class, ['record' => $order->id])->assertActionHidden('acknowledge');
});

it('menolak akun vendor nonaktif', function () {
    $package = $this->market->published();
    $account = $this->market->vendors[0];
    $account->forceFill(['is_active' => false])->save();
    actingInVendor($account);
    livewire(ListOpportunities::class)->assertForbidden();
    livewire(ViewOpportunity::class, ['record' => $package->id])->assertForbidden();
});
