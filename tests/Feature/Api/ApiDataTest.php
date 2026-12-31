<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Budget\BudgetLedger;
use App\Domain\Budget\Models\Budget;
use App\Domain\Integration\Enums\ApiScope;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Master\Models\Category;
use App\Domain\Master\Models\Item;
use App\Domain\Sourcing\Models\Bid;
use App\Http\Api\OpenApi;
use App\Support\Audit\AuditEntry;
use App\Support\Files\PrivateFile;
use App\Support\Settings\UpdateSettings;
use Illuminate\Support\Facades\DB;
use Tests\Agreement;
use Tests\Billing;
use Tests\Depot;
use Tests\Integration;
use Tests\Market;

/** Seluruh jenis dokumen yang dapat dibaca, lewat Action yang sebenarnya. */
function documentsForApi(): Billing
{
    $billing = new Billing(new Depot(new Market(1)));
    $order = $billing->depot->order(['tax_id' => Billing::tax()->id]);
    $billing->depot->posted($order, ['10', '4'], ['9', '4']);
    $billing->verifiedBank();
    $invoice = $billing->approved($billing->submitted($order, ['9', '4']));
    $billing->pay($invoice, '1000000');
    (new Agreement($billing->depot->market))->active();

    return $billing;
}

it('menjawab setiap daftar dan rincian sesuai skema OpenAPI', function () {
    $billing = documentsForApi();
    (new Item(['code' => 'KRS', 'name' => 'Kursi', 'category_id' => $billing->depot->market->category->id, 'unit_id' => $billing->depot->market->office->unit()->id]))->forceFill(['type' => 'goods'])->save();
    $integration = new Integration($billing->finance);

    foreach (OpenApi::READABLE as $path => $controller) {
        $list = json_decode($integration->get("{$path}?sort=id")->assertOk()->getContent());
        expect($list->data)->not->toBeEmpty($path);
        Integration::matches($list->meta, ['$ref' => '#/components/schemas/Page']);

        foreach ($list->data as $record) {
            Integration::matches($record, ['$ref' => "#/components/schemas/{$controller::name()}Summary"], $path);
            Integration::matches(json_decode($integration->get("{$path}/{$record->id}")->assertOk()->getContent())->data, ['$ref' => "#/components/schemas/{$controller::name()}"], "{$path}/{$record->id}");
        }
    }

    $invoice = $integration->get('invoices')->json('data.0');
    expect($invoice)->toMatchArray(['status' => 'partially_paid', 'paid_total' => '1000000.00'])->and(bcadd($invoice['outstanding'], $invoice['paid_total'], 2))->toBe($invoice['payable']);
    $content = $integration->get('vendors/'.$billing->vendor->vendor_id)->getContent();
    // Rekening bank dan tautan verifikasi PO tidak ikut.
    expect($content)->not->toContain('1234567890')->not->toContain('account')->and($integration->get('purchase-orders/'.$invoice['purchase_order']['id'])->getContent())->not->toContain('verification_token');
});

it('menyaring, mengurutkan, dan membagi halaman', function () {
    $category = Category::factory()->create();
    $unit = (new Workplace)->unit();

    foreach (range(1, 3) as $index) {
        $item = new Item(['code' => "BRG-{$index}", 'name' => "Barang {$index}", 'category_id' => $category->id, 'unit_id' => $unit->id, 'is_active' => $index !== 2]);
        $item->forceFill(['type' => 'goods', 'updated_at' => now()->subDays(10 - $index)])->save();
    }

    $integration = new Integration(internalUser(RoleName::Finance));
    $codes = fn (string $query): array => array_column($integration->get("items?{$query}")->assertOk()->json('data'), 'code');
    expect($codes(''))->toBe(['BRG-3', 'BRG-2', 'BRG-1'])->and($codes('sort=id&per_page=2'))->toBe(['BRG-1', 'BRG-2'])->and($codes('sort=id&per_page=2&page=2'))->toBe(['BRG-3'])
        ->and($codes('is_active=false'))->toBe(['BRG-2'])->and($codes('code=BRG-1'))->toBe(['BRG-1'])
        ->and($codes('updated_since='.urlencode(now()->subDays(8)->subHour()->toIso8601ZuluString())))->toBe(['BRG-3', 'BRG-2'])
        ->and($codes('updated_since='.urlencode(now('Asia/Jakarta')->subDays(7)->subHour()->toIso8601String())))->toBe(['BRG-3']);
    $integration->get('items?per_page=2')->assertJsonPath('meta', ['page' => 1, 'per_page' => 2, 'total' => 3, 'last_page' => 2]);

    foreach (['per_page=101', 'per_page=0', 'sort=name', 'is_active=mungkin', 'updated_since=kemarin', 'updated_since=2027-01-01', 'code[]=x'] as $query) {
        $integration->get("items?{$query}")->assertUnprocessable();
    }
    $integration->get('purchase-orders?status=palsu')->assertUnprocessable()->assertJsonStructure(['message', 'errors' => ['status']]);
});

it('membatasi PR dan anggaran ke divisi pemilik token', function () {
    $own = new Workplace;
    $other = new Workplace;
    $budget = $own->budget();
    $foreign = $other->budget();
    $requisition = $own->submitted($budget);
    $hidden = $other->submitted($foreign);
    $own->requester->givePermissionTo('api_tokens.create');
    $integration = new Integration($own->requester);

    expect(array_column($integration->get('purchase-requisitions')->json('data'), 'id'))->toBe([$requisition->id])
        ->and(array_column($integration->get('budgets')->json('data'), 'id'))->toBe([$budget->id]);
    $integration->get("purchase-requisitions/{$requisition->id}")->assertOk();
    $integration->get("purchase-requisitions/{$hidden->id}")->assertNotFound();
    $integration->get("budgets/{$foreign->id}")->assertNotFound();
    $integration->get('purchase-requisitions?division_code='.$other->division->code)->assertOk()->assertJsonPath('data', []);
});

it('tidak menampilkan invoice yang belum diajukan vendor', function () {
    $billing = new Billing(new Depot(new Market(1)));
    $order = $billing->depot->order();
    $billing->depot->posted($order);
    $draft = $billing->draft($order);
    $integration = new Integration($billing->finance);

    $integration->get('invoices')->assertJsonPath('data', []);
    $integration->get("invoices/{$draft->id}")->assertNotFound();
    $integration->send('POST', "invoices/{$draft->id}/payments", ['amount' => '1000'])->assertNotFound();
});

it('tidak membocorkan penawaran tersegel (PRD 4.6)', function () {
    $market = new Market(3);
    $package = $market->published();
    $market->bid($package, 0, ['4321987', '1987321']);
    expect(Bid::query()->count())->toBe(1);

    foreach ([RoleName::SuperAdmin, RoleName::ProcurementOfficer, RoleName::ProcurementManager, RoleName::Auditor] as $role) {
        $user = internalUser($role);
        $user->givePermissionTo('api_tokens.create');
        $integration = new Integration($user);

        foreach (OpenApi::READABLE as $path => $controller) {
            $list = $integration->get("{$path}?per_page=100");
            $contents = [$list->getContent()];

            foreach ($list->json('data') ?? [] as $record) {
                $contents[] = $integration->get("{$path}/{$record['id']}")->getContent();
            }

            foreach ($contents as $content) {
                expect($content)->not->toContain('4321987')->not->toContain('1987321')->not->toContain('ciphertext')->not->toContain((string) $package->number);
            }
        }
    }
});

describe('menulis', function () {
    it('membuat dan mengubah barang dengan aturan yang sama dengan layar', function () {
        $category = Category::factory()->create(['code' => 'ATK']);
        (new Workplace)->unit();
        $integration = new Integration(superAdmin());
        $data = ['code' => 'krt-01', 'name' => 'Kertas A4', 'category_code' => 'atk', 'unit_code' => 'PCS', 'reference_price' => '55000.50'];
        $created = $integration->send('POST', 'items', $data)->assertCreated()->json('data');
        expect($created)->toMatchArray(['code' => 'KRT-01', 'category_code' => 'ATK', 'reference_price' => '55000.50', 'is_active' => true]);

        $entry = AuditEntry::query()->where(['subject_type' => 'item', 'event' => 'created'])->sole();
        expect($entry->causer_id)->toBe($integration->user->id)->and($entry->properties->get('via_api'))->toContain('Akuntansi');

        $integration->send('PATCH', "items/{$created['id']}", ['name' => 'Kertas A4 80 gram'])->assertOk()->assertJsonPath('data.name', 'Kertas A4 80 gram')->assertJsonPath('data.reference_price', '55000.50');
        $integration->send('PATCH', "items/{$created['id']}", ['reference_price' => null])->assertOk()->assertJsonPath('data.reference_price', null);

        $integration->send('POST', 'items', $data)->assertUnprocessable()->assertJsonStructure(['errors' => ['code']]);
        $integration->send('POST', 'items', [...$data, 'code' => 'B', 'category_code' => 'TIDAK-ADA'])->assertUnprocessable()->assertJsonStructure(['errors' => ['category_code']]);
        $integration->send('POST', 'items', ['code' => 'B', 'name' => 'B', 'unit_code' => 'PCS'])->assertUnprocessable()->assertJsonStructure(['errors' => ['category_code']]);
        $integration->send('POST', 'items', [...$data, 'code' => 'B', 'reference_price' => 0.1])->assertUnprocessable()->assertJsonStructure(['errors' => ['reference_price']]);
        $category->forceFill(['is_active' => false])->save();
        $integration->send('POST', 'items', [...$data, 'code' => 'B'])->assertUnprocessable()->assertJsonStructure(['errors' => ['category_code']]);
        $integration->send('PATCH', 'items/999999', ['name' => 'X'])->assertNotFound();
        expect(Item::query()->count())->toBe(1);
    });

    it('membuat anggaran dan menetapkan alokasinya lewat buku mutasi', function () {
        $office = new Workplace;
        $integration = new Integration($office->finance);
        $data = ['fiscal_year' => 2027, 'code' => 'OPS', 'name' => 'Operasional', 'division_code' => $office->division->code, 'funding_source' => 'Opex', 'allocated' => '50000000'];
        $id = $integration->send('POST', 'budgets', $data)->assertCreated()->assertJsonPath('data.allocated', '50000000.00')->assertJsonPath('data.category_code', null)->json('data.id');
        $integration->send('POST', 'budgets', $data)->assertUnprocessable()->assertJsonStructure(['errors' => ['code']]);
        $integration->send('POST', 'budgets', [...$data, 'code' => 'B', 'division_code' => null])->assertUnprocessable()->assertJsonStructure(['errors' => ['division_code']]);

        // Permintaan yang terulang tidak membukukan dua kali.
        foreach ([1, 2] as $ignored) {
            $integration->send('PUT', "budgets/{$id}/allocation", ['allocated' => '75000000.00', 'reason' => 'Revisi'])->assertOk()->assertJsonPath('data.available', '75000000.00');
        }

        $budget = Budget::query()->findOrFail($id);
        expect($budget->entries()->count())->toBe(2)->and(app(BudgetLedger::class)->discrepancies())->toBe([]);
        $integration->send('PUT', "budgets/{$id}/allocation", ['allocated' => '1'])->assertUnprocessable()->assertJsonStructure(['errors' => ['reason']]);
        $integration->send('PUT', "budgets/{$id}/allocation", ['allocated' => 1.5, 'reason' => 'x'])->assertUnprocessable()->assertJsonStructure(['errors' => ['allocated']]);
        DB::table('budgets')->where('id', $id)->update(['reserved' => '60000000']);
        $integration->send('PUT', "budgets/{$id}/allocation", ['allocated' => '10', 'reason' => 'Potong'])->assertUnprocessable()->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'sudah terpakai'));
    });

    it('mencatat pembayaran sebagian sampai lunas dengan bukti', function () {
        $billing = new Billing(new Depot(new Market(1)));
        $order = $billing->depot->order();
        $billing->depot->posted($order);
        $submitted = $billing->submitted($order);
        $integration = new Integration($billing->finance, [ApiScope::PaymentsWrite]);
        $payment = ['amount' => '4000000', 'paid_at' => now('Asia/Jakarta')->toDateString(), 'reference' => 'TRF-1', 'file' => pdfUpload('bukti.pdf')];
        $path = "invoices/{$submitted->id}/payments";
        $integration->send('POST', $path, $payment)->assertUnprocessable()->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'tidak tersedia'));
        $billing->verifiedBank();
        $invoice = $billing->approved($submitted);

        $integration->send('POST', $path, [...$payment, 'file' => null])->assertUnprocessable()->assertJsonStructure(['errors' => ['file']]);
        $integration->send('POST', $path, [...$payment, 'amount' => '9000001'])->assertUnprocessable()->assertJsonStructure(['errors' => ['amount']]);
        $integration->send('POST', $path, $payment)->assertCreated()->assertJsonPath('data.status', 'partially_paid')->assertJsonPath('data.outstanding', '5000000.00')->assertJsonPath('data.payments.0.reference', 'TRF-1');
        $integration->send('POST', $path, $payment)->assertUnprocessable()->assertJsonStructure(['errors' => ['reference']]);
        $integration->send('POST', $path, [...$payment, 'reference' => 'TRF-2', 'amount' => '5000000'])->assertCreated()->assertJsonPath('data.status', 'paid');

        expect($invoice->refresh()->status)->toBe(InvoiceStatus::Paid)->and($invoice->payments()->count())->toBe(2)->and(PrivateFile::query()->where('collection', 'payment_proof')->count())->toBe(2);
        $integration->get('invoices')->assertForbidden();
    });
});

it('tidak memicu N+1 pada daftar', function () {
    // last_used_at token hanya ditulis bila detiknya berubah, sehingga jumlah query bergantung jam tanpa ini.
    $this->freezeSecond();
    app(UpdateSettings::class)->execute(superAdmin(), ['api.rate_limit' => 1000]);
    $office = new Workplace;
    $budget = $office->budget();
    $integration = new Integration($office->finance);
    $count = function (string $path) use ($integration): int {
        $integration->get($path)->assertOk();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $integration->get($path)->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $office->submitted($budget);
    $before = $count('purchase-requisitions');
    $office->submitted($budget);
    $office->submitted($budget);
    expect($count('purchase-requisitions'))->toBe($before);
});
