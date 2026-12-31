<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Invoicing\Actions\DiscardInvoice;
use App\Domain\Invoicing\Actions\MatchInvoice;
use App\Domain\Invoicing\Actions\RejectInvoice;
use App\Domain\Invoicing\Actions\ReturnInvoice;
use App\Domain\Invoicing\Actions\SaveInvoice;
use App\Domain\Invoicing\Actions\SubmitInvoice;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Ordering\Actions\AcknowledgePurchaseOrder;
use App\Domain\Ordering\Actions\SavePurchaseOrder;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Files\PrivateFile;
use App\Support\Modules\Module;
use App\Support\Modules\SetModuleState;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Agreement;
use Tests\Billing;
use Tests\Depot;
use Tests\Market;

beforeEach(function () {
    Storage::fake('private');
    $this->market = new Market(1);
    $this->depot = new Depot($this->market);
    $this->billing = new Billing($this->depot);
});

describe('nilai invoice', function () {
    it('dihitung server dari tarif PO, dan invoice terakhir menyerap selisih pembulatan (K-23)', function () {
        // 7 x Rp333.333 dengan diskon Rp100 tidak habis dibagi per tagihan.
        $requisition = $this->market->requisition([['Kursi', '7', '333333'], ['Meja', '3', '777777']]);
        $this->market->quote($requisition);
        $data = $this->market->directData($requisition, overrides: ['tax_id' => Billing::tax()->id, 'withholding_tax_id' => Billing::tax('withholding', '2', 1, 1)->id]);
        $data['lines'][0]['discount'] = '100';
        $order = app(SavePurchaseOrder::class)->execute($this->market->office->officer, $data, $requisition);
        $order = app(AcknowledgePurchaseOrder::class)->execute($this->depot->vendor, $this->market->sentOrder($order));
        $this->depot->posted($order, ['7', '3']);
        $invoices = [$this->billing->submitted($order, ['2', '1']), $this->billing->submitted($order, ['3', '1']), $this->billing->submitted($order, ['2', '1'])];
        $sum = fn (string $column): string => array_reduce($invoices, fn (string $total, Invoice $invoice): string => bcadd($total, $invoice->getAttribute($column), 2), '0');

        foreach (['subtotal', 'discount', 'tax_base', 'tax_total', 'total'] as $column) {
            expect($sum($column))->toBe($order->getAttribute($column), $column);
        }

        $first = $invoices[0];
        expect($first->withholding_total)->toBe(bcround(bcmul($first->tax_base, '0.02', 6), 0).'.00')->and($first->payable)->toBe(bcsub($first->total, $first->withholding_total, 2))
            ->and((string) $first->items()->sum('tax_amount'))->toBe($first->tax_total)->and($first->taxes()->count())->toBe(2);
    });
});

describe('pengajuan oleh vendor', function () {
    it('memberi nomor internal dan memberi tahu Finance', function () {
        Notification::fake();
        $order = $this->depot->order(['tax_id' => Billing::tax()->id]);
        $this->depot->posted($order);
        $draft = $this->billing->draft($order);
        expect($draft->number)->toBeNull()->and($draft->status)->toBe(InvoiceStatus::Draft)->and($draft->only(['tax_base', 'tax_total', 'total']))->toBe(['tax_base' => '9000000.00', 'tax_total' => '990000.00', 'total' => '9990000.00']);
        expect($this->billing->finance->can('view', $draft))->toBeFalse();

        $invoice = app(SubmitInvoice::class)->execute($this->billing->vendor, $draft);
        expect($invoice->number)->toStartWith('INV/')->and($invoice->status)->toBe(InvoiceStatus::Submitted)->and($this->billing->finance->can('view', $invoice))->toBeTrue();
        Notification::assertSentTo($this->billing->finance, TemplatedNotification::class, fn ($notification): bool => $notification->code === TemplateCode::InvoiceSubmitted);
        expect(fn () => app(SaveInvoice::class)->execute($this->billing->vendor, $this->billing->data($order, ['1']), $invoice))->toThrow(AuthorizationException::class);
    });

    it('menolak PO yang belum diterima', function () {
        $order = $this->depot->order();
        expect(fn () => $this->billing->draft($order))->toThrow(BusinessRuleException::class, 'setelah barang');
    });

    it('menuntut berkas invoice, dan faktur pajak bila PO berpajak', function () {
        $order = $this->depot->order(['tax_id' => Billing::tax()->id]);
        $this->depot->posted($order);
        $draft = $this->billing->draft($order, overrides: ['file' => null, 'tax_file' => null, 'tax_invoice_number' => null]);
        expect(app(SubmitInvoice::class)->problems($draft))->toHaveCount(3)->and(fn () => app(SubmitInvoice::class)->execute($this->billing->vendor, $draft))->toThrow(BusinessRuleException::class, 'faktur pajak');

        $bad = UploadedFile::fake()->createWithContent('faktur.pdf', 'bukan pdf');
        expect(fn () => app(SaveInvoice::class)->execute($this->billing->vendor, $this->billing->data($order, ['1'], overrides: ['tax_file' => $bad]), $draft))->toThrow(ValidationException::class);
        $draft = app(SaveInvoice::class)->execute($this->billing->vendor, $this->billing->data($order, ['1']), $draft);
        $draft = app(SaveInvoice::class)->execute($this->billing->vendor, $this->billing->data($order, ['2']), $draft);
        expect($draft->files()->count())->toBe(2)->and(app(SubmitInvoice::class)->execute($this->billing->vendor, $draft)->status)->toBe(InvoiceStatus::Submitted);
    });

    it('memeriksa isian', function (Closure $change, string $error) {
        $order = $this->depot->order();
        $this->depot->posted($order);

        try {
            app(SaveInvoice::class)->execute($this->billing->vendor, $change($this->billing->data($order, ['1'])), $order);
            $this->fail('Seharusnya ditolak.');
        } catch (ValidationException $exception) {
            expect($exception->errors())->toHaveKey($error);
        }
    })->with([
        'nomor kosong' => [fn (array $data): array => [...$data, 'vendor_invoice_number' => ''], 'vendor_invoice_number'],
        'tanggal mendatang' => [fn (array $data): array => [...$data, 'invoice_date' => '2099-01-01'], 'invoice_date'],
        'tanpa jumlah' => [fn (array $data): array => [...$data, 'lines' => []], 'lines'],
        'melebihi PO' => [fn (array $data): array => [...$data, 'lines' => [[...$data['lines'][0], 'quantity' => '11']]], 'lines.0.quantity'],
        'pecahan' => [fn (array $data): array => [...$data, 'lines' => [[...$data['lines'][0], 'quantity' => '1.5']]], 'lines.0.quantity'],
        'harga nol' => [fn (array $data): array => [...$data, 'lines' => [[...$data['lines'][0], 'unit_price' => '0']]], 'lines.0.unit_price'],
    ]);

    it('nomor invoice unik per vendor', function () {
        $order = $this->depot->order();
        $this->depot->posted($order);
        $this->billing->draft($order, ['1'], overrides: ['vendor_invoice_number' => 'A-1']);
        expect(fn () => $this->billing->draft($order, ['1'], overrides: ['vendor_invoice_number' => 'A-1']))->toThrow(ValidationException::class);
        $row = (array) DB::table('invoices')->first();
        unset($row['id'], $row['active_term_key']);
        expect(fn () => DB::table('invoices')->insert($row))->toThrow(UniqueConstraintViolationException::class);
    });

    it('draft dapat dihapus sebelum diajukan, dan dikembalikan untuk diperbaiki', function () {
        Notification::fake();
        $order = $this->depot->order();
        $this->depot->posted($order);
        app(DiscardInvoice::class)->execute($this->billing->vendor, $this->billing->draft($order, ['1']));
        expect(Invoice::query()->count())->toBe(0)->and(PrivateFile::query()->where('collection', 'like', 'invoice%')->count())->toBe(0);

        $invoice = $this->billing->submitted($order, ['1']);
        $number = $invoice->number;
        expect(fn () => app(ReturnInvoice::class)->execute($this->billing->finance, $invoice, ''))->toThrow(ValidationException::class);
        $invoice = app(ReturnInvoice::class)->execute($this->billing->finance, $invoice, 'Tanggal salah');
        expect($invoice->status)->toBe(InvoiceStatus::Draft)->and($invoice->return_reason)->toBe('Tanggal salah')->and(fn () => app(DiscardInvoice::class)->execute($this->billing->vendor, $invoice))->toThrow(BusinessRuleException::class);
        Notification::assertSentTo($this->billing->vendor, TemplatedNotification::class, fn ($notification): bool => $notification->code === TemplateCode::InvoiceReturned);

        $invoice = app(SubmitInvoice::class)->execute($this->billing->vendor, $invoice);
        expect($invoice->number)->toBe($number);
        expect(app(RejectInvoice::class)->execute($this->billing->finance, $invoice, 'Bukan tagihan kami')->status)->toBe(InvoiceStatus::Rejected);
    });
});

describe('invoice termin', function () {
    it('mengambil jumlah dari BAST termin dan hanya satu invoice per termin', function () {
        $contract = (new Agreement($this->market))->active(['terms' => [['name' => 'Tahap 1', 'percentage' => '40'], ['name' => 'Tahap 2', 'percentage' => '60']]]);
        $order = $this->depot->order(['contract_id' => $contract->id], [['Jasa instalasi', '1', '9000000']]);
        [$first, $second] = $contract->terms()->get()->all();
        $this->depot->posted($order, overrides: ['contract_term_id' => $first->id]);

        expect(fn () => $this->billing->draft($order, ['1']))->toThrow(ValidationException::class)
            ->and(fn () => $this->billing->draft($order, overrides: ['contract_term_id' => $second->id]))->toThrow(ValidationException::class);
        $invoice = $this->billing->submitted($order, overrides: ['contract_term_id' => $first->id]);
        expect($invoice->total)->toBe('3600000.00')->and($this->billing->approved($invoice)->status)->toBe(InvoiceStatus::Approved);
        expect(fn () => $this->billing->draft($order, overrides: ['contract_term_id' => $first->id]))->toThrow(ValidationException::class);

        $this->depot->posted($order, overrides: ['contract_term_id' => $second->id]);
        app(SetModuleState::class)->execute(superAdmin(), Module::Contract, false);
        $invoice = $this->billing->approved($this->billing->submitted($order, overrides: ['contract_term_id' => $second->id]));
        expect($invoice->total)->toBe('5400000.00')->and($order->refresh()->status)->toBe(OrderStatus::Received)->and($this->market->budget->refresh()->only(['committed', 'realized']))->toBe(['committed' => '0.00', 'realized' => '9000000.00']);
    });
});

describe('hak akses', function () {
    it('vendor lain ditolak lewat tebakan ID dan URL berkas (M06)', function () {
        $order = $this->depot->order();
        $this->depot->posted($order);
        $invoice = $this->billing->submitted($order, ['1']);
        $other = $this->market->vendor();
        expect(fn () => app(SaveInvoice::class)->execute($other, $this->billing->data($order, ['1']), $order))->toThrow(AuthorizationException::class)
            ->and($other->can('view', $invoice))->toBeFalse();
        actingInVendor($other);
        $this->get("/vendor/invoices/{$invoice->id}")->assertNotFound();
        $this->get('/vendor/invoices/create?order='.$order->id)->assertNotFound();
        $this->get($invoice->files()->first()->url())->assertNotFound();
        $this->get('/vendor/invoices')->assertOk()->assertDontSee($invoice->vendor_invoice_number);
    });

    it('hanya Finance yang memeriksa', function () {
        $order = $this->depot->order();
        $this->depot->posted($order);
        $invoice = $this->billing->submitted($order, ['1']);

        foreach ([RoleName::ProcurementManager, RoleName::Auditor, RoleName::Warehouse, RoleName::SuperAdmin] as $role) {
            $user = internalUser($role);
            expect(fn () => app(MatchInvoice::class)->execute($user, $invoice))->toThrow(AuthorizationException::class)
                ->and(fn () => app(ReturnInvoice::class)->execute($user, $invoice, 'x'))->toThrow(AuthorizationException::class)
                ->and(fn () => app(RejectInvoice::class)->execute($user, $invoice, 'x'))->toThrow(AuthorizationException::class);
        }

        expect(internalUser(RoleName::Requester)->can('view', $invoice))->toBeFalse()->and(internalUser(RoleName::Warehouse)->can('view', $invoice))->toBeFalse()->and(internalUser(RoleName::Auditor)->can('view', $invoice))->toBeTrue();
    });
});
