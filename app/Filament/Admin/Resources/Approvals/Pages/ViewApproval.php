<?php

namespace App\Filament\Admin\Resources\Approvals\Pages;

use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Performance\Models\VendorEvaluation;
use App\Domain\Planning\Models\ProcurementPlan;
use App\Domain\Requisition\Models\ProcurementMethodChange;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Vendor\Models\VendorBlacklist;
use App\Filament\Admin\Approvals\DecidesApprovals;
use App\Filament\Admin\Resources\Approvals\ApprovalResource;
use App\Filament\Admin\Resources\ProcurementPlans\ProcurementPlanResource;
use App\Filament\Admin\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Filament\Admin\Resources\Requisitions\RequisitionResource;
use App\Filament\Admin\Resources\Sourcing\SourcingResource;
use App\Filament\Admin\Resources\Tenders\TenderResource;
use App\Filament\Admin\Resources\VendorEvaluations\VendorEvaluationResource;
use App\Filament\Admin\Resources\Vendors\VendorResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;

class ViewApproval extends ViewRecord
{
    use DecidesApprovals;

    protected static string $resource = ApprovalResource::class;

    public function getTitle(): string|Htmlable
    {
        return $this->approval()->subject;
    }

    protected function getHeaderActions(): array
    {
        return [
            ...$this->decisionActions(),
            Action::make('open')->label(__('Buka dokumen'))->color('gray')->url(fn (): ?string => $this->documentUrl())->visible(fn (): bool => $this->documentUrl() !== null),
        ];
    }

    protected function decidableRequest(): ?ApprovalRequest
    {
        return $this->approval();
    }

    private function approval(): ApprovalRequest
    {
        /** @var ApprovalRequest */
        return $this->getRecord();
    }

    private function documentUrl(): ?string
    {
        $document = $this->approval()->approvable;

        [$resource, $record] = match (true) {
            $document instanceof PurchaseRequisition => [RequisitionResource::class, $document],
            $document instanceof ProcurementMethodChange => [RequisitionResource::class, $document->requisition],
            $document instanceof ProcurementPlan => [ProcurementPlanResource::class, $document],
            $document instanceof VendorBlacklist => [VendorResource::class, $document->vendor],
            $document instanceof SourcingPackage => [$document->isTender() ? TenderResource::class : SourcingResource::class, $document],
            $document instanceof PurchaseOrder => [PurchaseOrderResource::class, $document],
            $document instanceof VendorEvaluation => [VendorEvaluationResource::class, $document],
            default => [null, null],
        };

        return $resource !== null && $resource::canAccess() && $resource::canView($record) ? $resource::getUrl('view', ['record' => $record]) : null;
    }
}
