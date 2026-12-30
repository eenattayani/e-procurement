<?php

use App\Domain\Administration\Models\Division;
use App\Domain\Administration\Models\User;
use App\Domain\Approval\ApprovalInbox;
use App\Domain\Master\Models\Item;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\PurchaseOrder;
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
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('private');
    config(['demo.password' => 'KataSandi12345']);
});

it('membuat data peragaan yang konsisten lewat Action', function () {
    $this->seed(DemoSeeder::class);
    $vendor = fn (int $number): Vendor => VendorUser::query()->where('email', sprintf('vendor%02d@demo.test', $number))->sole()->vendor;

    expect(Date::hasTestNow())->toBeFalse()
        ->and(Division::query()->count())->toBe(5)->and(User::query()->count())->toBe(15)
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
    ]);

    expect(SourcingPackage::query()->where('type', SourcingType::Tender)->distinct()->pluck('status')->all())->toEqualCanonicalizing([
        SourcingStatus::Draft, SourcingStatus::Published, SourcingStatus::SubmissionClosed, SourcingStatus::Opened, SourcingStatus::Evaluation, SourcingStatus::AwardApproval,
        SourcingStatus::Objection, SourcingStatus::Completed, SourcingStatus::Failed,
    ])->and(SourcingPackage::query()->where('type', SourcingType::Tender)->get()->contains(fn (SourcingPackage $package): bool => $package->acceptsBids()))->toBeTrue();

    // Setiap penyetuju punya antrean: kepala divisi, Procurement Manager, dan Management.
    foreach (['head', 'head2', 'manager', 'management'] as $approver) {
        expect(app(ApprovalInbox::class)->pendingFor(User::query()->where('email', "{$approver}@demo.test")->sole())->count())->toBeGreaterThan(0);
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
