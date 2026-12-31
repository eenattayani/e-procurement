<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Administration\Models\Division;
use App\Domain\Administration\Models\User;
use App\Domain\Approval\Actions\CreateApprovalDelegation;
use App\Domain\Approval\Actions\DecideApproval;
use App\Domain\Approval\Enums\ApprovalDecision;
use App\Domain\Approval\Enums\ApprovalStepStatus;
use App\Domain\Approval\Models\Approvable;
use App\Domain\Approval\Models\ApprovalDelegation;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Approval\Models\ApprovalStep;
use App\Domain\Budget\Actions\SaveBudget;
use App\Domain\Budget\Models\Budget;
use App\Domain\Master\Models\Category;
use App\Domain\Master\Models\Unit;
use App\Domain\Planning\Actions\SavePlanItem;
use App\Domain\Planning\Actions\SaveProcurementPlan;
use App\Domain\Planning\Actions\SubmitPlan;
use App\Domain\Planning\Models\ProcurementPlan;
use App\Domain\Planning\PlanItemSheet;
use App\Domain\Requisition\Actions\SaveRequisition;
use App\Domain\Requisition\Actions\SubmitRequisition;
use App\Domain\Requisition\Enums\RequisitionStatus;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Domain\Vendor\Actions\ActivateVendor;
use App\Domain\Vendor\Actions\ReviewVendorBankAccount;
use App\Domain\Vendor\Actions\ReviewVendorDocument;
use App\Domain\Vendor\Actions\SaveVendor;
use App\Domain\Vendor\Actions\SaveVendorContact;
use App\Domain\Vendor\Actions\SubmitVendorBankAccount;
use App\Domain\Vendor\Actions\SubmitVendorDocument;
use App\Domain\Vendor\Actions\SubmitVendorForVerification;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorDocumentType;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Spreadsheets\XlsxFile;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');
// Uji akses bersamaan memakai database dasar tanpa transaksi, juga saat test berjalan paralel. Kunci ini membuatnya bergantian
// dan terlepas sendiri saat koneksi ditutup di akhir test.
pest()->extend(TestCase::class)->beforeEach(function () {
    expect((int) DB::scalar("select get_lock('eprocurement_concurrency', 120)"))->toBe(1);
})->in('Concurrency');

/** TRUNCATE karena mutasi anggaran dan audit dijaga trigger sehingga tidak dapat dihapus baris demi baris. */
function wipeTestDatabase(): void
{
    $connection = DB::connection();
    expect($connection->getDatabaseName())->toStartWith('eprocurement_test');
    Schema::withoutForeignKeyConstraints(function () use ($connection): void {
        foreach (array_diff(Schema::getTableListing($connection->getDatabaseName(), schemaQualified: false), ['migrations']) as $table) {
            if ($connection->table($table)->exists()) {
                $connection->table($table)->truncate();
            }
        }
    });
    test()->seed();
}

/**
 * Menjalankan skrip fixture yang sama pada saat bersamaan di proses terpisah.
 *
 * @param  list<list<string>>  $calls  Argumen setelah waktu mulai
 * @return list<string>
 */
function runTogether(string $fixture, array $calls): array
{
    $start = (string) (microtime(true) + 6);
    $env = ['APP_ENV' => 'testing', 'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array', 'DB_DATABASE' => DB::connection()->getDatabaseName()];
    $processes = array_map(function (array $arguments) use ($fixture, $start, $env): Process {
        $process = new Process([PHP_BINARY, base_path("tests/Fixtures/{$fixture}"), $start, ...$arguments], base_path(), $env, null, 60);
        $process->start();

        return $process;
    }, $calls);

    return array_map(function (Process $process): string {
        expect($process->wait())->toBe(0, $process->getErrorOutput().$process->getOutput());

        return trim($process->getOutput());
    }, $processes);
}

function internalUser(RoleName ...$roles): User
{
    return User::factory()->withMfa()->role(...$roles)->create()->refresh();
}

function superAdmin(): User
{
    return internalUser(RoleName::SuperAdmin);
}

function actingInAdmin(User $user): User
{
    Filament::setCurrentPanel('admin');
    test()->actingAs($user, 'web');

    return $user;
}

function actingInVendor(VendorUser $user): VendorUser
{
    Filament::setCurrentPanel('vendor');
    test()->actingAs($user, 'vendor');

    return $user;
}

function pdfUpload(string $name = 'berkas.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF");
}

/** @return array<string, mixed> */
function vendorProfile(array $overrides = []): array
{
    return [
        'name' => 'PT Uji '.fake()->unique()->numerify('####'), 'npwp' => fake()->unique()->numerify('################'), 'nib' => fake()->unique()->numerify('#############'),
        'address' => 'Jalan Contoh 1', 'city' => 'Bandung', 'province' => 'Jawa Barat', 'phone' => '022-1234567', 'email' => 'kantor@contoh.test',
        'categories' => [Category::factory()->create()->id], ...$overrides,
    ];
}

function documentData(VendorDocumentType $type, array $overrides = []): array
{
    return ['type_id' => $type->id, 'number' => 'DOK-'.$type->code, 'file' => pdfUpload(), ...($type->has_expiry ? ['expires_at' => now()->addYear()->toDateString()] : []), ...$overrides];
}

function bankData(array $overrides = []): array
{
    return ['bank_name' => 'Bank Contoh', 'account_number' => '1234567890', 'account_holder' => 'PT Uji', 'file' => pdfUpload(), ...$overrides];
}

/** Akun pengelola dari vendor yang sudah lengkap tetapi belum diajukan. */
function completeVendorOwner(): VendorUser
{
    $owner = VendorUser::factory()->create(['vendor_id' => Vendor::factory()->create(['status' => VendorStatus::Registered])->id]);
    $vendor = app(SaveVendor::class)->execute($owner, vendorProfile(), $owner->vendor);
    app(SaveVendorContact::class)->execute($owner, $vendor, ['name' => 'Rina', 'phone' => '0811-222-333']);
    app(SubmitVendorBankAccount::class)->execute($owner, $vendor, bankData());

    foreach (VendorDocumentType::query()->mandatory()->get() as $type) {
        app(SubmitVendorDocument::class)->execute($owner, $vendor, documentData($type));
    }

    return $owner->refresh();
}

function submittedVendor(): Vendor
{
    $owner = completeVendorOwner();

    return app(SubmitVendorForVerification::class)->execute($owner, $owner->vendor);
}

/** Melalui seluruh alur Action, bukan status yang ditulis langsung. */
function activeVendor(): Vendor
{
    $vendor = submittedVendor();
    $officer = internalUser(RoleName::ProcurementOfficer);

    $vendor->documents()->get()->each(fn ($document) => app(ReviewVendorDocument::class)->execute($officer, $document, true));
    $vendor->bankAccounts()->get()->each(fn ($account) => app(ReviewVendorBankAccount::class)->execute(internalUser(RoleName::Finance), $account, true));

    return app(ActivateVendor::class)->execute($officer, $vendor);
}

/** Satu divisi beserta orang yang dibutuhkan alur PR. */
final class Workplace
{
    public Division $division;

    public User $requester;

    public User $head;

    public User $officer;

    public User $manager;

    public User $management;

    public User $finance;

    public function __construct()
    {
        $this->division = Division::factory()->create();
        $this->requester = $this->member(RoleName::Requester);
        $this->head = $this->member(RoleName::DivisionHead);
        $this->division->forceFill(['head_user_id' => $this->head->id])->save();
        $this->officer = internalUser(RoleName::ProcurementOfficer);
        $this->manager = internalUser(RoleName::ProcurementManager);
        $this->management = internalUser(RoleName::Management);
        $this->finance = internalUser(RoleName::Finance);
    }

    public function member(RoleName ...$roles): User
    {
        $user = internalUser(...$roles);
        $user->forceFill(['division_id' => $this->division->id])->save();

        return $user->refresh();
    }

    /** @param array<string, mixed> $overrides */
    public function budget(string $allocated = '100000000', array $overrides = []): Budget
    {
        return app(SaveBudget::class)->execute($this->finance, [
            'fiscal_year' => now()->addMonth()->year, 'division_id' => $this->division->id, 'category_id' => null, 'code' => fake()->unique()->bothify('AGR-####'),
            'name' => 'Operasional', 'funding_source' => 'Opex', 'is_active' => true, 'allocated' => $allocated, ...$overrides,
        ]);
    }

    /** @param array<string, mixed> $overrides */
    public function line(?Budget $budget, string $price = '1000000', array $overrides = []): array
    {
        return [
            'category_id' => $budget?->category_id ?? Category::factory()->create()->id, 'description' => 'Laptop kerja', 'unit_id' => $this->unit()->id,
            'quantity' => '1', 'estimated_price' => $price, 'budget_id' => $budget?->id, ...$overrides,
        ];
    }

    /** @param array<string, mixed> $overrides */
    public function requisition(?Budget $budget, string $price = '1000000', array $overrides = []): PurchaseRequisition
    {
        return app(SaveRequisition::class)->execute($this->requester, [
            'title' => 'Kebutuhan kerja', 'priority' => 'normal', 'needed_at' => now()->addMonth()->toDateString(), 'unplanned_reason' => 'Kebutuhan mendadak',
            'items' => [$this->line($budget, $price)], ...$overrides,
        ]);
    }

    public function submitted(?Budget $budget, string $price = '1000000'): PurchaseRequisition
    {
        return app(SubmitRequisition::class)->execute($this->requester, $this->requisition($budget, $price));
    }

    /** Melewati semua tingkat dengan penyetuju yang sebenarnya. */
    public function approved(?Budget $budget, string $price = '1000000'): PurchaseRequisition
    {
        return $this->approvedLines($budget, [$this->line($budget, $price)]);
    }

    /** @param list<array<string, mixed>> $lines */
    public function approvedLines(?Budget $budget, array $lines): PurchaseRequisition
    {
        $requisition = app(SubmitRequisition::class)->execute($this->requester, $this->requisition($budget, overrides: ['items' => $lines]));

        foreach ([$this->head, $this->manager, $this->management] as $approver) {
            // Matriks dapat berbeda dari bawaan, jadi hanya penyetuju tingkat yang sedang berjalan yang memutuskan.
            if ($requisition->refresh()->status === RequisitionStatus::Submitted && $approver->can('decide', $requisition->approvalRequests()->latest('id')->firstOrFail())) {
                decide($approver, $requisition);
            }
        }

        return $requisition->refresh();
    }

    /** @param list<array<string, mixed>> $items */
    public function draftPlan(array $items = [[]], ?int $year = null): ProcurementPlan
    {
        $plan = app(SaveProcurementPlan::class)->execute($this->requester, ['fiscal_year' => $year ?? now()->addMonth()->year]);

        foreach ($items as $item) {
            app(SavePlanItem::class)->execute($this->requester, $plan, planItemData($item));
        }

        return $plan;
    }

    /** @param list<array<string, mixed>> $items */
    public function activePlan(array $items = [[]], ?int $year = null): ProcurementPlan
    {
        $plan = app(SubmitPlan::class)->execute($this->requester, $this->draftPlan($items, $year));
        decide($this->head, $plan);

        return $plan->refresh();
    }

    public function unit(): Unit
    {
        return Unit::query()->firstOrCreate(['code' => 'PCS'], ['name' => 'Buah', 'decimal_places' => 0]);
    }
}

function planItemData(array $overrides = []): array
{
    return ['category_id' => $overrides['category_id'] ?? Category::factory()->create()->id, 'name' => 'Laptop', 'funding_source' => 'Opex', 'estimated_amount' => '50000000', 'planned_month' => 3, ...$overrides];
}

function currentStep(Approvable $document): ApprovalStep
{
    return ApprovalStep::query()->where('status', ApprovalStepStatus::Pending)->whereIn('request_id', $document->approvalRequests()->select('id'))->firstOrFail();
}

function decide(User $actor, Approvable $document, ApprovalDecision $decision = ApprovalDecision::Approve, ?string $note = null): ApprovalRequest
{
    return app(DecideApproval::class)->execute($actor, currentStep($document), $decision, $note ?? ($decision === ApprovalDecision::Approve ? null : 'Perlu diperbaiki'));
}

function delegate(User $from, User $to, array $overrides = []): ApprovalDelegation
{
    $today = ApprovalDelegation::today();

    return app(CreateApprovalDelegation::class)->execute($from, ['delegate_id' => $to->id, 'starts_at' => $today, 'ends_at' => $today, 'reason' => 'Cuti', ...$overrides]);
}

/** @param list<list<string|int>> $rows */
function sheet(array $rows, ?array $headers = null): UploadedFile
{
    $path = app(XlsxFile::class)->write($headers ?? array_values(PlanItemSheet::columns()), $rows);

    return UploadedFile::fake()->createWithContent('rencana.xlsx', (string) file_get_contents($path));
}
