<?php

namespace Database\Seeders\Concerns;

use App\Domain\Administration\Models\User;
use App\Domain\Approval\Actions\DecideApproval;
use App\Domain\Approval\Enums\ApprovalDecision;
use App\Domain\Approval\Enums\ApprovalStatus;
use App\Domain\Approval\Enums\ApprovalStepStatus;
use App\Domain\Approval\Models\Approvable;
use App\Domain\Approval\Models\ApprovalStep;
use App\Domain\Budget\Actions\SaveBudget;
use App\Domain\Budget\Models\Budget;
use App\Domain\Master\Models\Category;
use App\Domain\Master\Models\Item;
use App\Domain\Planning\Models\ProcurementPlanItem;
use App\Domain\Requisition\Actions\SaveRequisition;
use App\Domain\Requisition\Actions\SubmitRequisition;
use App\Domain\Requisition\Models\PurchaseRequisition;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;

/** Langkah yang dipakai bersama oleh seeder dokumen demo. */
trait BuildsDocuments
{
    /** @var array<string, User> */
    private array $users;

    private CarbonInterface $now;

    private CarbonInterface $needed;

    private ?CarbonInterface $clock = null;

    /** @param array<string, User> $users */
    private function begin(array $users): void
    {
        $this->users = $users;
        $this->clock = Date::getTestNow();
        $this->now = Date::now();
        // Semua kebutuhan jatuh pada satu tahun anggaran, juga bila data demo dibuat pada akhir tahun.
        $this->needed = $this->now->copy()->addDays(45);
    }

    /** Mengembalikan jam seperti sebelum seeder berjalan. */
    private function finish(): void
    {
        Date::setTestNow($this->clock);
    }

    private function daysAgo(int $days): void
    {
        Date::setTestNow($this->now->copy()->subDays($days));
    }

    private function budget(User $member, string $code, string $name, ?string $category, string $allocated): Budget
    {
        return app(SaveBudget::class)->execute($this->users['finance'], [
            'fiscal_year' => $this->needed->year, 'division_id' => $member->division_id, 'category_id' => $category === null ? null : $this->category($category),
            'code' => $code, 'name' => $name, 'funding_source' => 'Opex', 'is_active' => true, 'allocated' => $allocated,
        ]);
    }

    private function category(string $code): int
    {
        return Category::query()->where('code', $code)->firstOrFail()->id;
    }

    /**
     * @param  list<array{string, string, ProcurementPlanItem|Budget}>  $lines  kode barang, jumlah, lalu item rencana atau anggaran
     * @param  array<string, mixed>  $overrides
     */
    private function requisition(User $requester, string $title, array $lines, array $overrides = []): PurchaseRequisition
    {
        return app(SaveRequisition::class)->execute($requester, [
            'title' => $title, 'priority' => 'normal', 'needed_at' => $this->needed->toDateString(),
            'items' => array_map(function (array $line): array {
                [$code, $quantity, $source] = $line;
                $item = Item::query()->where('code', $code)->firstOrFail();

                return [
                    'item_id' => $item->id, 'category_id' => $item->category_id, 'description' => $item->name, 'unit_id' => $item->unit_id, 'quantity' => $quantity, 'estimated_price' => $item->reference_price,
                    'plan_item_id' => $source instanceof ProcurementPlanItem ? $source->id : null, 'budget_id' => $source instanceof ProcurementPlanItem ? $source->budget_id : $source->id,
                ];
            }, $lines),
            ...$overrides,
        ]);
    }

    /** @param array<string, int> $approvals penyetuju dan berapa hari yang lalu */
    private function submit(PurchaseRequisition $requisition, array $approvals = []): void
    {
        app(SubmitRequisition::class)->execute($requisition->requester, $requisition);

        foreach ($approvals as $approver => $days) {
            $this->daysAgo($days);
            $this->decide($approver, $requisition);
        }
    }

    /** @param list<string> $approvers Dicoba berurutan sampai semua tingkat selesai */
    private function approve(Approvable $document, array $approvers): void
    {
        foreach ($approvers as $approver) {
            $request = $document->approvalRequests()->where('status', ApprovalStatus::Pending)->first();

            if ($request !== null && $this->users[$approver]->can('decide', $request)) {
                $this->decide($approver, $document);
            }
        }
    }

    private function decide(string $approver, Approvable $document, ApprovalDecision $decision = ApprovalDecision::Approve, ?string $note = null): void
    {
        $step = ApprovalStep::query()->where('status', ApprovalStepStatus::Pending)->whereIn('request_id', $document->approvalRequests()->select('id'))->firstOrFail();
        app(DecideApproval::class)->execute($this->users[$approver], $step, $decision, $note);
    }
}
