<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Master\Models\Tax;
use App\Domain\Ordering\Actions\CancelPurchaseOrder;
use App\Domain\Ordering\Actions\RevisePurchaseOrder;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Ordering\PurchaseOrderPdf;
use App\Support\Settings\UpdateSettings;
use App\Support\Templates\SaveTemplate;
use App\Support\Templates\TemplateCode;
use Illuminate\Validation\ValidationException;
use Tests\Market;

beforeEach(function () {
    $this->market = new Market;
    $this->verify = fn (PurchaseOrder $order, int $version) => $this->get(app(PurchaseOrderPdf::class)->verificationUrl($order->verification_token, $version));
});

it('memberi PDF hanya kepada yang berhak, dan versi terkirim kepada vendor', function () {
    $order = $this->market->order($this->market->awarded());
    $url = route('orders.pdf', $order);
    $this->get($url)->assertNotFound();

    actingInAdmin($this->market->office->officer);
    expect($this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent())->toStartWith('%PDF');
    actingInAdmin($this->market->office->requester);
    $this->get($url)->assertNotFound();
    auth('web')->logout();

    actingInVendor($this->market->vendors[1]);
    $this->get($url)->assertNotFound();
    $this->market->sentOrder($order);
    $this->get($url)->assertOk();
    $this->get("{$url}?version=2")->assertNotFound();
    auth('vendor')->logout();
    actingInVendor($this->market->vendors[0]);
    $this->get($url)->assertNotFound();
    auth('vendor')->logout();

    // Revisi yang belum dikirim tidak terlihat vendor.
    app(RevisePurchaseOrder::class)->execute($this->market->office->officer, $order->refresh(), 'Ubah jadwal');
    $this->market->approvedOrder($order->refresh());
    actingInVendor($this->market->vendors[1]);
    $this->get("{$url}?version=2")->assertNotFound();
    expect($this->get($url)->assertOk()->headers->get('Content-Disposition'))->toContain('-v1.pdf');
});

it('memverifikasi dokumen lewat kode QR sesuai versinya', function () {
    $order = $this->market->order($this->market->awarded());
    ($this->verify)($order, 1)->assertNotFound()->assertSee('Dokumen tidak ditemukan')->assertDontSee($order->number);

    $this->market->sentOrder($order);
    ($this->verify)($order, 1)->assertOk()->assertSee('Dokumen sah')->assertSee($order->number)->assertSee('Rp52.600.000')->assertDontSee('Laptop');

    app(RevisePurchaseOrder::class)->execute($this->market->office->officer, $order->refresh(), 'Ubah jadwal');
    ($this->verify)($order, 1)->assertSee('Sedang direvisi');
    $this->market->sentOrder($order->refresh());
    ($this->verify)($order, 1)->assertSee('Versi lama');
    ($this->verify)($order, 2)->assertSee('Dokumen sah');

    app(CancelPurchaseOrder::class)->execute($this->market->office->officer, $order->refresh(), 'Batal');
    ($this->verify)($order, 2)->assertSee('PO dibatalkan');
    $this->get(route('orders.verify', ['token' => str_repeat('a', 40)]))->assertNotFound();
});

it('memuat kop, isi PO, dan teks penutup dari template', function () {
    app(UpdateSettings::class)->execute(superAdmin(), ['identity.company_name' => 'PT Pembeli Jaya', 'identity.address' => 'Jalan Kop 9', 'identity.letterhead' => 'Telepon 021']);
    app(SaveTemplate::class)->execute(superAdmin(), TemplateCode::OrderDocument, ['subject' => 'SURAT PESANAN', 'body' => 'Rujuk {{ nomor }} <b>tebal</b>']);
    expect(fn () => app(SaveTemplate::class)->execute(superAdmin(), TemplateCode::OrderDocument, ['subject' => 'x', 'body' => '{{ nama }}']))->toThrow(ValidationException::class);

    $order = $this->market->approvedOrder($this->market->order($this->market->awarded()));
    $html = null;
    view()->composer('pdf.purchase-order', function ($view) use (&$html): void {
        $html ??= view()->file(resource_path('views/pdf/purchase-order.blade.php'), $view->getData())->render();
    });
    app(PurchaseOrderPdf::class)->version($order->versions()->sole());
    expect($html)->toContain('PT Pembeli Jaya', 'Jalan Kop 9', 'SURAT PESANAN', $order->number, 'Rp52.600.000', 'data:image/png;base64', $this->market->office->manager->name, "Rujuk {$order->number} &lt;b&gt;")
        ->not->toContain('class="draft"');
});

it('menjelaskan faktor DPP di samping tarif agar pajaknya dapat dihitung ulang', function (int $numerator, string $expected, string $amount) {
    $tax = Tax::query()->create(['code' => 'PJK', 'name' => 'Pajak uji', 'kind' => 'addition', 'rate' => '12', 'base_numerator' => $numerator, 'base_denominator' => 12, 'valid_from' => '2020-01-01']);
    $order = $this->market->approvedOrder($this->market->order($this->market->awarded(), overrides: ['tax_id' => $tax->id]));
    $html = null;
    view()->composer('pdf.purchase-order', function ($view) use (&$html): void {
        $html ??= view()->file(resource_path('views/pdf/purchase-order.blade.php'), $view->getData())->render();
    });
    app(PurchaseOrderPdf::class)->version($order->versions()->sole());
    expect($html)->toContain($expected, $amount);
})->with([[11, 'Pajak uji (12% dari 11/12 DPP)', 'Rp5.786.000'], [12, 'Pajak uji (12%)', 'Rp6.312.000']]);

it('mencabut hak lihat PO dari akun yang dinonaktifkan', function () {
    $order = $this->market->order($this->market->awarded());
    $auditor = internalUser(RoleName::Auditor);
    expect($auditor->can('view', $order))->toBeTrue();
    $auditor->forceFill(['is_active' => false])->save();
    expect($auditor->can('view', $order))->toBeFalse();
});
