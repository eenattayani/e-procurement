<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Administration\Models\Role;
use App\Domain\Administration\Models\User;
use App\Domain\Approval\Models\ApprovalStep;
use App\Domain\Installation\Actions\CompleteInstallation;
use App\Domain\Installation\Actions\ImportProfile;
use App\Domain\Installation\Enums\ProfileSection;
use App\Domain\Installation\Profile\ProfileFile;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Requisition\Enums\ProcurementMethod;
use App\Filament\Admin\Resources\Contracts\ContractResource;
use App\Filament\Admin\Resources\Tenders\TenderResource;
use App\Support\Modules\Module;
use Tests\Journey;
use Tests\Market;

/** @param list<RoleName> $roles */
function matrix(string $type, string $name, array $roles, bool $withHead = false): array
{
    $steps = array_map(fn (RoleName $role): array => ['approver_type' => 'role', 'role_id' => Role::query()->where('name', $role->value)->value('id')], $roles);

    return ['document_type' => $type, 'name' => $name, 'steps' => [...($withHead ? [['approver_type' => 'division_head']] : []), ...$steps]];
}

/** @return list<string> Peran penyetuju satu jenis dokumen menurut urutan keputusannya */
function decidedBy(string $type): array
{
    return ApprovalStep::query()->whereHas('request', fn ($query) => $query->where('document_type', $type))->orderBy('sequence')->with('actor')->get()
        ->map(fn (ApprovalStep $step): string => User::query()->findOrFail($step->acted_by)->getRoleNames()->first())->all();
}

/**
 * PRD 9.4 butir 1. Setiap instalasi dimulai dari database kosong, dipasang lewat Action wizard, lalu diberi format nomor
 * lewat impor profil. Kodenya sama persis.
 */
it('menjalankan dua instalasi yang konfigurasinya berbeda dari kode yang sama', function (Closure $client) {
    config(['installation.token' => 'kode-instalasi-uji-123']);
    ['install' => $install, 'formats' => $formats, 'expected' => $expected] = $client();

    $admin = app(CompleteInstallation::class)->execute([
        'admin' => ['name' => 'Admin', 'email' => 'admin@klien.test', 'password' => 'KataSandiKuat1'], 'divisions' => [['code' => 'UMUM', 'name' => 'Umum']], ...$install,
    ], 'kode-instalasi-uji-123');
    app(ImportProfile::class)->execute($admin, json_encode([
        'format' => ProfileFile::FORMAT, 'schema_version' => 1, 'app_version' => '0.7.0', 'sections' => ['number_formats' => $formats],
    ], JSON_THROW_ON_ERROR), ProfileSection::cases());

    $journey = new Journey($market = new Market(3));
    $order = $journey->invoice->purchaseOrder;
    $requisition = $order->items()->firstOrFail()->allocations()->firstOrFail()->requisitionItem->requisition;

    expect($journey->method)->toBe($expected['method'])->and($journey->invoice->status)->toBe(InvoiceStatus::Paid)
        ->and($requisition->number)->toMatch($expected['requisition'])->and($order->number)->toMatch($expected['order'])
        ->and(decidedBy('purchase_requisition'))->toBe($expected['requisition_approvers'])
        ->and(decidedBy('purchase_order'))->toBe($expected['order_approvers']);
    $this->artisan('budget:reconcile')->assertSuccessful();

    // Identitas, menu, dan URL mengikuti konfigurasi masing-masing.
    $this->get('/admin/login')->assertOk()->assertSee($expected['product']);
    $this->get('/vendor/login')->assertOk()->assertSee($expected['product']);
    actingInAdmin($market->office->officer);
    $this->get(TenderResource::getUrl())->assertStatus($expected['tender_status']);
    $this->get(ContractResource::getUrl())->assertStatus($expected['contract_status']);
})->with([
    'perusahaan besar dengan semua modul' => [fn (): array => [
        'install' => [
            'settings' => ['identity.product_name' => 'Pengadaan Alfa', 'identity.company_name' => 'PT Alfa Uji', 'identity.primary_color' => '#7c2d12', 'identity.timezone' => 'Asia/Jakarta'],
            'modules' => array_fill_keys(array_column(Module::cases(), 'value'), true),
            'rules' => [
                matrix('purchase_requisition', 'PR', [RoleName::ProcurementManager, RoleName::Management], withHead: true), matrix('award', 'Pemenang', [RoleName::ProcurementManager, RoleName::Management]),
                matrix('purchase_order', 'PO', [RoleName::ProcurementManager, RoleName::Management]), matrix('invoice', 'Invoice', [RoleName::Finance]),
            ],
        ],
        'formats' => [
            ['document_type' => 'pr', 'pattern' => 'ALFA/PR/{YYYY}/{MM}/{SEQ}', 'reset_period' => 'monthly', 'padding' => 5], ['document_type' => 'po', 'pattern' => 'ALFA/PO/{YYYY}/{SEQ}', 'reset_period' => 'yearly', 'padding' => 6],
        ],
        'expected' => [
            'product' => 'Pengadaan Alfa', 'method' => ProcurementMethod::Tender, 'requisition' => '#^ALFA/PR/\d{4}/\d{2}/00001$#', 'order' => '#^ALFA/PO/\d{4}/000001$#', 'tender_status' => 200, 'contract_status' => 200,
            'requisition_approvers' => ['division_head', 'procurement_manager', 'management'], 'order_approvers' => ['procurement_manager', 'management'],
        ],
    ]],
    'perusahaan kecil tanpa tender dan kontrak' => [fn (): array => [
        'install' => [
            'settings' => ['identity.product_name' => 'Belanja Beta', 'identity.company_name' => 'CV Beta Uji', 'identity.primary_color' => '#065f46', 'identity.timezone' => 'Asia/Makassar', 'procurement.direct_max' => '50000000', 'procurement.rfq_max' => '100000000'],
            'modules' => ['planning' => false, 'tendering' => false, 'contract' => false, 'vendor_performance' => false, 'rest_api' => false],
            'rules' => [
                matrix('purchase_requisition', 'PR', [RoleName::Management]), matrix('award', 'Pemenang', [RoleName::ProcurementManager]),
                matrix('purchase_order', 'PO', [RoleName::Finance]), matrix('invoice', 'Invoice', [RoleName::Finance]),
            ],
        ],
        'formats' => [
            ['document_type' => 'pr', 'pattern' => 'BB-{YY}-{SEQ}', 'reset_period' => 'yearly', 'padding' => 3], ['document_type' => 'po', 'pattern' => 'SPK.{SEQ}', 'reset_period' => 'never', 'padding' => 8],
        ],
        'expected' => [
            'product' => 'Belanja Beta', 'method' => ProcurementMethod::Rfq, 'requisition' => '#^BB-\d{2}-001$#', 'order' => '#^SPK\.00000001$#', 'tender_status' => 404, 'contract_status' => 404,
            'requisition_approvers' => ['management'], 'order_approvers' => ['finance'],
        ],
    ]],
]);
