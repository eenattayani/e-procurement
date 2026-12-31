<?php

use App\Domain\Administration\Models\Division;
use App\Domain\Administration\Models\User;
use App\Domain\Approval\ApprovalInbox;
use App\Domain\Budget\Models\Budget;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Models\Contract;
use App\Domain\Integration\Models\ApiToken;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Invoicing\PayablesAging;
use App\Domain\Master\Models\Item;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Performance\Enums\EvaluationStatus;
use App\Domain\Performance\Models\VendorEvaluation;
use App\Domain\Receiving\Enums\ReceiptStatus;
use App\Domain\Receiving\Models\Receipt;
use App\Domain\Reporting\Report;
use App\Domain\Reporting\ReportFilter;
use App\Domain\Reporting\ReportRegistry;
use App\Domain\Requisition\Enums\ProcurementMethod;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Enums\SourcingType;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorUser;
use App\Domain\Vendor\VendorEligibility;
use App\Domain\Vendor\VendorReadiness;
use App\Support\Imports\ImportBatch;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('private');
    config(['demo.password' => 'KataSandi12345']);
});

it('membuat data peragaan yang konsisten lewat Action', function () {
    $this->seed(DemoSeeder::class);
    $vendor = fn (int $number): Vendor => VendorUser::query()->where('email', sprintf('vendor%02d@demo.test', $number))->sole()->vendor;

    expect(Date::hasTestNow())->toBeFalse()
        ->and(Division::query()->count())->toBe(5)->and(User::query()->count())->toBe(15)
        ->and(ImportBatch::query()->whereNull('target_type')->sole()->only(['success', 'failed']))->toBe(['success' => 2, 'failed' => 2])
        ->and(Item::query()->count())->toBe(60)->and(Vendor::query()->count())->toBe(15)
        ->and(User::query()->get()->every(fn (User $user) => $user->hasAnyRole($user->getRoleNames()->all()) && Hash::check('KataSandi12345', $user->password)))->toBeTrue()
        ->and(Vendor::query()->distinct()->pluck('status')->all())->toEqualCanonicalizing([
            VendorStatus::Registered, VendorStatus::Verification, VendorStatus::Revision, VendorStatus::Active, VendorStatus::Inactive,
        ]);

    // Vendor dengan dokumen kedaluwarsa tetap aktif tetapi tidak layak diundang.
    expect(app(VendorEligibility::class)->isEligible($vendor(1)))->toBeTrue()
        ->and(app(VendorEligibility::class)->reasons($vendor(7)))->toBe(['Dokumen wajib Sertifikat Badan Usaha sudah kedaluwarsa.'])
        ->and(app(VendorReadiness::class)->missingForActivation($vendor(12)))->toBe([])
        ->and(app(VendorReadiness::class)->missingForSubmission($vendor(14)))->toBe([]);

    // Setiap keadaan PR yang sudah ada layarnya dapat diperagakan, dan anggaran cocok dengan ledger.
    expect(PurchaseRequisition::query()->distinct()->pluck('status')->all())->toEqualCanonicalizing([
        RequisitionStatus::Draft, RequisitionStatus::Submitted, RequisitionStatus::Revision, RequisitionStatus::Approved, RequisitionStatus::Rejected, RequisitionStatus::Cancelled,
        RequisitionStatus::InSourcing, RequisitionStatus::PartiallyOrdered, RequisitionStatus::Ordered,
    ])->and(PurchaseRequisition::query()->where('status', RequisitionStatus::Approved)->pluck('method')->all())->toContain(ProcurementMethod::Direct, ProcurementMethod::Rfq);
    $this->artisan('budget:reconcile')->assertSuccessful();

    // RFQ dan PO tersedia pada setiap tahap yang memiliki layar.
    expect(SourcingPackage::query()->where('type', SourcingType::Rfq)->distinct()->pluck('status')->all())->toEqualCanonicalizing([
        SourcingStatus::Draft, SourcingStatus::Published, SourcingStatus::Closed, SourcingStatus::Evaluation, SourcingStatus::AwardApproval, SourcingStatus::Awarded, SourcingStatus::Cancelled,
    ])->and(PurchaseOrder::query()->distinct()->pluck('status')->all())->toEqualCanonicalizing([
        OrderStatus::Draft, OrderStatus::PendingApproval, OrderStatus::Approved, OrderStatus::Sent, OrderStatus::Acknowledged,
        OrderStatus::PartiallyReceived, OrderStatus::Received, OrderStatus::Closed,
    ]);

    expect(SourcingPackage::query()->where('type', SourcingType::Tender)->distinct()->pluck('status')->all())->toEqualCanonicalizing([
        SourcingStatus::Draft, SourcingStatus::Published, SourcingStatus::SubmissionClosed, SourcingStatus::Opened, SourcingStatus::Evaluation, SourcingStatus::AwardApproval,
        SourcingStatus::Objection, SourcingStatus::Completed, SourcingStatus::Failed,
    ])->and(SourcingPackage::query()->where('type', SourcingType::Tender)->get()->contains(fn (SourcingPackage $package): bool => $package->acceptsBids()))->toBeTrue();

    // Kontrak hampir berakhir, kontrak menunggu persetujuan, dan invoice pada setiap tahap (PRD 7).
    expect(Contract::query()->where('status', ContractStatus::Active)->whereBetween('ends_at', [now()->toDateString(), now()->addDays(30)->toDateString()])->exists())->toBeTrue()
        ->and(Contract::query()->where('status', ContractStatus::PendingApproval)->exists())->toBeTrue()
        ->and(Receipt::query()->distinct()->pluck('status')->all())->toEqualCanonicalizing([ReceiptStatus::Draft, ReceiptStatus::Inspected, ReceiptStatus::Posted])
        ->and(Invoice::query()->distinct()->pluck('status')->all())->toEqualCanonicalizing([
            InvoiceStatus::Draft, InvoiceStatus::Submitted, InvoiceStatus::Verification, InvoiceStatus::Mismatch, InvoiceStatus::Approved, InvoiceStatus::PartiallyPaid, InvoiceStatus::Paid,
        ])->and(app(PayablesAging::class)->summary()['d30']['count'])->toBeGreaterThan(0);

    // Riwayat 12 bulan: setiap bulan punya PO disetujui, dan penghematan serta umur proses terhitung (PRD 7, M15).
    $manager = User::query()->where('email', 'manager@demo.test')->sole();
    $registry = app(ReportRegistry::class);

    // Pada awal bulan, bulan berjalan memang belum punya PO, jadi yang diperiksa adalah PO terbarunya.
    expect(PurchaseOrder::query()->max('created_at'))->toBeGreaterThan(now()->subDays(15)->toDateTimeString());

    foreach (range(1, 11) as $month) {
        $start = now('Asia/Jakarta')->startOfMonth()->subMonths($month);
        $filter = (new ReportFilter(segment: 'committing'))->forMonth($start->year, $start->month);
        expect($registry->find('orders')->totals($manager, $filter)['rows'])->toBeGreaterThan(0, $start->format('Y-m'));
    }

    expect($registry->find('savings')->totals($manager, new ReportFilter)['columns']['amount'])->toBeGreaterThan('0')
        ->and((int) $registry->find('cycle-time')->totals($manager, new ReportFilter)['columns']['completed_days'])->toBeBetween(1, 60)
        ->and(PurchaseOrder::query()->oldest('id')->value('created_at')->isBefore(now()->subMonths(11)))->toBeTrue()
        ->and(User::query()->max('created_at'))->toBeLessThan((string) PurchaseRequisition::query()->min('created_at'))
        ->and(Budget::query()->get()->every(fn (Budget $budget): bool => ! $budget->available()->isNegative()))->toBeTrue();

    // Penilaian vendor pada setiap status, dengan grade yang bervariasi dan tren lebih dari satu periode.
    $final = VendorEvaluation::query()->where('status', EvaluationStatus::Final)->get();
    expect(VendorEvaluation::query()->distinct()->pluck('status')->all())->toEqualCanonicalizing(EvaluationStatus::cases())
        ->and($final->pluck('grade')->unique()->count())->toBeGreaterThan(1)->and($final->groupBy('vendor_id')->max(fn ($group): int => $group->count()))->toBeGreaterThan(2);

    // Setiap penyetuju punya antrean.
    foreach (['head', 'head2', 'manager', 'management', 'finance', 'legal2'] as $approver) {
        expect(app(ApprovalInbox::class)->pendingFor(User::query()->where('email', "{$approver}@demo.test")->sole())->count())->toBeGreaterThan(0);
    }

    expect(ApiToken::query()->sole()->tokenable->email)->toBe('finance@demo.test');

    // Halaman daftar dan laporan tidak boleh menjalankan query yang sama untuk setiap baris (PRD 6).
    Livewire::withoutLazyLoading();
    $reports = array_map(fn (Report $report): string => "reports/{$report->key()}", $registry->visibleTo($manager));
    $lists = [
        'manager' => ['', 'plans', 'requisitions', 'sourcing', 'tenders', 'purchase-orders', 'contracts', 'receipts', 'vendors', 'vendor-evaluations', 'approvals', ...$reports],
        'finance' => ['', 'budgets', 'invoices', 'payables-aging', 'plan-realization'],
        'admin' => ['', 'users', 'divisions', 'roles', 'items', 'categories', 'audit-trail', 'login-logs', 'api-tokens', 'data-imports'],
        'vendor01' => ['', 'opportunities', 'orders', 'contracts', 'invoices'],
    ];

    foreach ($lists as $name => $paths) {
        $isVendor = $name === 'vendor01';
        $account = $isVendor ? VendorUser::query()->where('email', 'vendor01@demo.test')->sole() : User::query()->where('email', "{$name}@demo.test")->sole();

        foreach ($paths as $path) {
            $this->flushSession();
            Auth::forgetGuards();
            $this->actingAs($account, $isVendor ? 'vendor' : 'web');
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(rtrim(($isVendor ? '/vendor/' : '/admin/').$path, '/'))->assertOk();
            $repeats = array_filter(array_count_values(array_map(fn (array $query): string => (string) preg_replace('/\bin \([\d?, ]+\)/', 'in (?)', $query['query']), DB::getQueryLog())), fn (int $count): bool => $count > 5);
            DB::disableQueryLog();
            expect($repeats)->toBe([], "{$name}: {$path}");
        }
    }

    // Dijalankan dua kali pada database yang sama harus ditolak.
    expect(fn () => $this->seed(DemoSeeder::class))->toThrow(RuntimeException::class, 'sudah berisi');
});

it('menolak berjalan di production tanpa mode demo', function () {
    $this->app['env'] = 'production';
    expect(fn () => app(DemoSeeder::class)->run())->toThrow(RuntimeException::class, 'DEMO_MODE');
});

it('menolak berjalan tanpa kata sandi yang kuat', function (?string $password) {
    config(['demo.password' => $password]);
    expect(fn () => app(DemoSeeder::class)->run())->toThrow(RuntimeException::class, 'DEMO_PASSWORD');
})->with([null, 'demo']);
