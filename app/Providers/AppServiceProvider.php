<?php

namespace App\Providers;

use App\Domain\Administration\Listeners\RecordAuthentication;
use App\Domain\Administration\Models\Division;
use App\Domain\Administration\Models\LoginLog;
use App\Domain\Administration\Models\Role;
use App\Domain\Administration\Models\User;
use App\Domain\Administration\Policies\AuditPolicy;
use App\Domain\Administration\Policies\ConfigurationPolicy;
use App\Domain\Administration\Policies\DivisionPolicy;
use App\Domain\Administration\Policies\RolePolicy;
use App\Domain\Administration\Policies\UserPolicy;
use App\Domain\Approval\Models\ApprovalDelegation;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Approval\Models\ApprovalRule;
use App\Domain\Approval\Policies\ApprovalDelegationPolicy;
use App\Domain\Approval\Policies\ApprovalRequestPolicy;
use App\Domain\Approval\Policies\ApprovalRulePolicy;
use App\Domain\Budget\Models\Budget;
use App\Domain\Budget\Models\BudgetEntry;
use App\Domain\Budget\Policies\BudgetEntryPolicy;
use App\Domain\Budget\Policies\BudgetPolicy;
use App\Domain\Contract\Models\Contract;
use App\Domain\Contract\Models\ContractAmendment;
use App\Domain\Contract\Models\ContractObligation;
use App\Domain\Contract\Models\ContractTerm;
use App\Domain\Contract\Policies\ContractChildPolicy;
use App\Domain\Contract\Policies\ContractPolicy;
use App\Domain\Evaluation\Models\Award;
use App\Domain\Evaluation\Models\CommitteeMember;
use App\Domain\Evaluation\Models\EvaluationCriterion;
use App\Domain\Evaluation\Models\EvaluationResult;
use App\Domain\Evaluation\Models\EvaluationScore;
use App\Domain\Evaluation\Policies\EvaluationScorePolicy;
use App\Domain\Installation\Policies\ImportBatchPolicy;
use App\Domain\Integration\Models\ApiToken;
use App\Domain\Integration\Policies\ApiTokenPolicy;
use App\Domain\Invoicing\Models\Invoice;
use App\Domain\Invoicing\Models\InvoiceItem;
use App\Domain\Invoicing\Models\InvoiceMatchResult;
use App\Domain\Invoicing\Models\InvoicePayment;
use App\Domain\Invoicing\Policies\InvoiceChildPolicy;
use App\Domain\Invoicing\Policies\InvoicePolicy;
use App\Domain\Master\Models\Category;
use App\Domain\Master\Models\Holiday;
use App\Domain\Master\Models\Item;
use App\Domain\Master\Models\PaymentTerm;
use App\Domain\Master\Models\Tax;
use App\Domain\Master\Models\Unit;
use App\Domain\Master\Policies\HolidayPolicy;
use App\Domain\Master\Policies\MasterDataPolicy;
use App\Domain\Ordering\Models\DirectQuote;
use App\Domain\Ordering\Models\PurchaseOrder;
use App\Domain\Ordering\Models\PurchaseOrderItem;
use App\Domain\Ordering\Models\PurchaseOrderVersion;
use App\Domain\Ordering\Policies\DirectQuotePolicy;
use App\Domain\Ordering\Policies\OrderChildPolicy;
use App\Domain\Ordering\Policies\PurchaseOrderPolicy;
use App\Domain\Performance\Models\PerformanceCriterion;
use App\Domain\Performance\Models\VendorEvaluation;
use App\Domain\Performance\Policies\PerformanceCriterionPolicy;
use App\Domain\Performance\Policies\VendorEvaluationPolicy;
use App\Domain\Planning\Models\ProcurementPlan;
use App\Domain\Planning\Models\ProcurementPlanItem;
use App\Domain\Planning\Policies\PlanChildPolicy;
use App\Domain\Planning\Policies\ProcurementPlanPolicy;
use App\Domain\Receiving\Models\Receipt;
use App\Domain\Receiving\Models\ReceiptItem;
use App\Domain\Receiving\Models\ReceiptReturn;
use App\Domain\Receiving\Policies\ReceiptChildPolicy;
use App\Domain\Receiving\Policies\ReceiptPolicy;
use App\Domain\Reporting\Models\ReportExport;
use App\Domain\Reporting\Policies\ReportExportPolicy;
use App\Domain\Reporting\ReportRegistry;
use App\Domain\Requisition\Models\ProcurementMethodChange;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Domain\Requisition\Models\PurchaseRequisitionItem;
use App\Domain\Requisition\Policies\PurchaseRequisitionPolicy;
use App\Domain\Requisition\Policies\RequisitionChildPolicy;
use App\Domain\Sourcing\Models\Bid;
use App\Domain\Sourcing\Models\BidClarification;
use App\Domain\Sourcing\Models\BidEnvelope;
use App\Domain\Sourcing\Models\DeadlineExtension;
use App\Domain\Sourcing\Models\SourcingItem;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\Models\SourcingParticipant;
use App\Domain\Sourcing\Models\SourcingQuestion;
use App\Domain\Sourcing\Models\SourcingRound;
use App\Domain\Sourcing\Policies\BidEnvelopePolicy;
use App\Domain\Sourcing\Policies\BidPolicy;
use App\Domain\Sourcing\Policies\PackageChildPolicy;
use App\Domain\Sourcing\Policies\SourcingPackagePolicy;
use App\Domain\Tendering\Models\AanwijzingRecord;
use App\Domain\Tendering\Models\BidOpening;
use App\Domain\Tendering\Models\Guarantee;
use App\Domain\Tendering\Models\TenderAddendum;
use App\Domain\Tendering\Models\TenderDetail;
use App\Domain\Tendering\Models\TenderObjection;
use App\Domain\Tendering\Models\TenderSchedule;
use App\Domain\Tendering\Policies\GuaranteePolicy;
use App\Domain\Tendering\Policies\TenderDocumentPolicy;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorBankAccount;
use App\Domain\Vendor\Models\VendorBlacklist;
use App\Domain\Vendor\Models\VendorContact;
use App\Domain\Vendor\Models\VendorDocument;
use App\Domain\Vendor\Models\VendorDocumentType;
use App\Domain\Vendor\Models\VendorUser;
use App\Domain\Vendor\Policies\VendorBankAccountPolicy;
use App\Domain\Vendor\Policies\VendorBlacklistPolicy;
use App\Domain\Vendor\Policies\VendorContactPolicy;
use App\Domain\Vendor\Policies\VendorDocumentPolicy;
use App\Domain\Vendor\Policies\VendorPolicy;
use App\Domain\Vendor\Policies\VendorUserPolicy;
use App\Support\Audit\AuditContext;
use App\Support\Audit\AuditEntry;
use App\Support\CustomFields\CustomFieldDefinition;
use App\Support\Demo\DemoMode;
use App\Support\Extensions\ExtensionServiceProvider;
use App\Support\Files\PrivateFile;
use App\Support\Files\PrivateFilePolicy;
use App\Support\Imports\ImportBatch;
use App\Support\Modules\Module;
use App\Support\Modules\Modules;
use App\Support\Modules\ModuleState;
use App\Support\Numbering\DocumentNumberFormat;
use App\Support\Settings\MailSettings;
use App\Support\Settings\Setting;
use App\Support\Settings\Settings;
use App\Support\Settings\SettingsRegistry;
use App\Support\Templates\DocumentTemplate;
use Filament\Resources\Resource;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Spatie\Activitylog\Support\CauserResolver;
use Spatie\Permission\Models\Permission;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SettingsRegistry::class);
        $this->app->singleton(ReportRegistry::class);

        // Scoped agar worker antrean membaca nilai terbaru di setiap job.
        $this->app->scoped(Settings::class);
        $this->app->scoped(Modules::class);
        $this->app->scoped(DemoMode::class);
        $this->app->scoped(AuditContext::class);

        foreach (config('extensions.providers', []) as $provider) {
            if (! is_subclass_of($provider, ExtensionServiceProvider::class)) {
                throw new RuntimeException("EXTENSION_PROVIDERS memuat {$provider}, yang tidak ada atau bukan turunan ".ExtensionServiceProvider::class.'.');
            }

            $this->app->register($provider);
        }
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        Relation::enforceMorphMap([
            'user' => User::class,
            'role' => Role::class,
            'permission' => Permission::class,
            'division' => Division::class,
            'vendor' => Vendor::class,
            'vendor_user' => VendorUser::class,
            'vendor_contact' => VendorContact::class,
            'vendor_document' => VendorDocument::class,
            'vendor_document_type' => VendorDocumentType::class,
            'vendor_bank_account' => VendorBankAccount::class,
            'vendor_blacklist' => VendorBlacklist::class,
            'category' => Category::class,
            'unit' => Unit::class,
            'item' => Item::class,
            'tax' => Tax::class,
            'payment_term' => PaymentTerm::class,
            'holiday' => Holiday::class,
            'setting' => Setting::class,
            'module_state' => ModuleState::class,
            'custom_field_definition' => CustomFieldDefinition::class,
            'document_number_format' => DocumentNumberFormat::class,
            'document_template' => DocumentTemplate::class,
            'private_file' => PrivateFile::class,
            'approval_rule' => ApprovalRule::class,
            'approval_request' => ApprovalRequest::class,
            'approval_delegation' => ApprovalDelegation::class,
            'budget' => Budget::class,
            'procurement_plan' => ProcurementPlan::class,
            'procurement_plan_item' => ProcurementPlanItem::class,
            'import_batch' => ImportBatch::class,
            'purchase_requisition' => PurchaseRequisition::class,
            'purchase_requisition_item' => PurchaseRequisitionItem::class,
            'procurement_method_change' => ProcurementMethodChange::class,
            'sourcing_package' => SourcingPackage::class,
            'sourcing_item' => SourcingItem::class,
            'sourcing_participant' => SourcingParticipant::class,
            'sourcing_question' => SourcingQuestion::class,
            'bid' => Bid::class,
            'bid_envelope' => BidEnvelope::class,
            'bid_opening' => BidOpening::class,
            'tender_detail' => TenderDetail::class,
            'tender_schedule' => TenderSchedule::class,
            'tender_addendum' => TenderAddendum::class,
            'aanwijzing_record' => AanwijzingRecord::class,
            'tender_objection' => TenderObjection::class,
            'guarantee' => Guarantee::class,
            'award' => Award::class,
            'bid_clarification' => BidClarification::class,
            'committee_member' => CommitteeMember::class,
            'evaluation_criterion' => EvaluationCriterion::class,
            'evaluation_score' => EvaluationScore::class,
            'direct_quote' => DirectQuote::class,
            'purchase_order' => PurchaseOrder::class,
            'purchase_order_item' => PurchaseOrderItem::class,
            'contract' => Contract::class,
            'contract_term' => ContractTerm::class,
            'receipt' => Receipt::class,
            'receipt_item' => ReceiptItem::class,
            'receipt_return' => ReceiptReturn::class,
            'invoice' => Invoice::class,
            'invoice_item' => InvoiceItem::class,
            'invoice_match_result' => InvoiceMatchResult::class,
            'invoice_payment' => InvoicePayment::class,
            'contract_obligation' => ContractObligation::class,
            'contract_amendment' => ContractAmendment::class,
            'performance_criterion' => PerformanceCriterion::class,
            'vendor_evaluation' => VendorEvaluation::class,
            'report_export' => ReportExport::class,
            'api_token' => ApiToken::class,
        ]);

        $this->registerPolicies();

        Sanctum::usePersonalAccessTokenModel(ApiToken::class);
        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(app(Settings::class)->integer('api.rate_limit'))
            ->by('api:'.($request->user()?->currentAccessToken()?->getKey() ?? $request->ip())));

        Password::defaults(fn (): Password => Password::min(12)->letters()->mixedCase()->numbers());

        Event::subscribe(RecordAuthentication::class);

        $this->app->afterResolving(CauserResolver::class, function (CauserResolver $resolver): void {
            $resolver->resolveUsing(function (mixed $subject): ?Model {
                if ($subject instanceof Model) {
                    return $subject;
                }

                $context = app(AuditContext::class);
                $user = $context->hasActor() ? $context->actor() : auth()->user();

                return $user instanceof Model ? $user : null;
            });
        });

        $this->app->resolving('mail.manager', fn () => $this->app->make(MailSettings::class)->apply());
        Queue::before(function (): void {
            $this->app->make(MailSettings::class)->apply();
        });

        Resource::titleCaseModelLabel(false);
        FilamentTimezone::set(fn (): string => app(Settings::class)->timezone());

        ScheduledEvent::macro('whenModuleEnabled', function (Module $module): ScheduledEvent {
            /** @var ScheduledEvent $this */
            return $this->when(fn (): bool => app(Modules::class)->isEnabled($module));
        });
    }

    private function registerPolicies(): void
    {
        $policies = [
            User::class => UserPolicy::class,
            Role::class => RolePolicy::class,
            Division::class => DivisionPolicy::class,
            Vendor::class => VendorPolicy::class,
            VendorUser::class => VendorUserPolicy::class,
            VendorContact::class => VendorContactPolicy::class,
            VendorDocument::class => VendorDocumentPolicy::class,
            VendorBankAccount::class => VendorBankAccountPolicy::class,
            VendorBlacklist::class => VendorBlacklistPolicy::class,
            VendorDocumentType::class => MasterDataPolicy::class,
            Category::class => MasterDataPolicy::class,
            Unit::class => MasterDataPolicy::class,
            Item::class => MasterDataPolicy::class,
            Tax::class => MasterDataPolicy::class,
            PaymentTerm::class => MasterDataPolicy::class,
            Holiday::class => HolidayPolicy::class,
            PrivateFile::class => PrivateFilePolicy::class,
            ApprovalRule::class => ApprovalRulePolicy::class,
            ApprovalRequest::class => ApprovalRequestPolicy::class,
            ApprovalDelegation::class => ApprovalDelegationPolicy::class,
            Budget::class => BudgetPolicy::class,
            BudgetEntry::class => BudgetEntryPolicy::class,
            ProcurementPlan::class => ProcurementPlanPolicy::class,
            ProcurementPlanItem::class => PlanChildPolicy::class,
            ImportBatch::class => ImportBatchPolicy::class,
            PurchaseRequisition::class => PurchaseRequisitionPolicy::class,
            PurchaseRequisitionItem::class => RequisitionChildPolicy::class,
            ProcurementMethodChange::class => RequisitionChildPolicy::class,
            SourcingPackage::class => SourcingPackagePolicy::class,
            Bid::class => BidPolicy::class,
            BidEnvelope::class => BidEnvelopePolicy::class,
            BidOpening::class => PackageChildPolicy::class,
            TenderDetail::class => PackageChildPolicy::class,
            TenderSchedule::class => PackageChildPolicy::class,
            TenderObjection::class => PackageChildPolicy::class,
            Guarantee::class => GuaranteePolicy::class,
            TenderAddendum::class => TenderDocumentPolicy::class,
            AanwijzingRecord::class => TenderDocumentPolicy::class,
            SourcingItem::class => PackageChildPolicy::class,
            SourcingParticipant::class => PackageChildPolicy::class,
            SourcingQuestion::class => PackageChildPolicy::class,
            BidClarification::class => PackageChildPolicy::class,
            SourcingRound::class => PackageChildPolicy::class,
            DeadlineExtension::class => PackageChildPolicy::class,
            CommitteeMember::class => PackageChildPolicy::class,
            EvaluationCriterion::class => PackageChildPolicy::class,
            EvaluationResult::class => PackageChildPolicy::class,
            Award::class => PackageChildPolicy::class,
            EvaluationScore::class => EvaluationScorePolicy::class,
            PurchaseOrder::class => PurchaseOrderPolicy::class,
            PurchaseOrderItem::class => OrderChildPolicy::class,
            PurchaseOrderVersion::class => OrderChildPolicy::class,
            DirectQuote::class => DirectQuotePolicy::class,
            Contract::class => ContractPolicy::class,
            ContractTerm::class => ContractChildPolicy::class,
            ContractObligation::class => ContractChildPolicy::class,
            ContractAmendment::class => ContractChildPolicy::class,
            Receipt::class => ReceiptPolicy::class,
            ReceiptItem::class => ReceiptChildPolicy::class,
            ReceiptReturn::class => ReceiptChildPolicy::class,
            Invoice::class => InvoicePolicy::class,
            InvoiceItem::class => InvoiceChildPolicy::class,
            InvoiceMatchResult::class => InvoiceChildPolicy::class,
            InvoicePayment::class => InvoiceChildPolicy::class,
            PerformanceCriterion::class => PerformanceCriterionPolicy::class,
            VendorEvaluation::class => VendorEvaluationPolicy::class,
            ReportExport::class => ReportExportPolicy::class,
            ApiToken::class => ApiTokenPolicy::class,
            AuditEntry::class => AuditPolicy::class,
            LoginLog::class => AuditPolicy::class,
            Setting::class => ConfigurationPolicy::class,
            ModuleState::class => ConfigurationPolicy::class,
            CustomFieldDefinition::class => ConfigurationPolicy::class,
            DocumentNumberFormat::class => ConfigurationPolicy::class,
            DocumentTemplate::class => ConfigurationPolicy::class,
        ];

        foreach ($policies as $model => $policy) {
            Gate::policy($model, $policy);
        }
    }
}
