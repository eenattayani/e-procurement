<?php

namespace App\Domain\Sourcing\Models;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\Division;
use App\Domain\Administration\Models\User;
use App\Domain\Approval\Enums\ApprovalDocumentType;
use App\Domain\Approval\Models\Approvable;
use App\Domain\Approval\Models\ApprovalRequest;
use App\Domain\Approval\Models\HasApprovals;
use App\Domain\Evaluation\Actions\ApproveAward;
use App\Domain\Evaluation\Actions\ReturnAward;
use App\Domain\Evaluation\Enums\AwardMode;
use App\Domain\Evaluation\Enums\CriterionStage;
use App\Domain\Evaluation\Enums\EvaluationMethod;
use App\Domain\Evaluation\Models\Award;
use App\Domain\Evaluation\Models\AwardItem;
use App\Domain\Evaluation\Models\CommitteeMember;
use App\Domain\Evaluation\Models\EvaluationCriterion;
use App\Domain\Evaluation\Models\EvaluationResult;
use App\Domain\Requisition\Models\PurchaseRequisition;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\Enums\SourcingType;
use App\Domain\Tendering\Enums\EnvelopeMode;
use App\Domain\Tendering\Enums\ScheduleStage;
use App\Domain\Tendering\Enums\TenderAccess;
use App\Domain\Tendering\Models\AanwijzingRecord;
use App\Domain\Tendering\Models\BidOpening;
use App\Domain\Tendering\Models\Guarantee;
use App\Domain\Tendering\Models\TenderAddendum;
use App\Domain\Tendering\Models\TenderDetail;
use App\Domain\Tendering\Models\TenderObjection;
use App\Domain\Tendering\Models\TenderSchedule;
use App\Domain\Vendor\Enums\VendorStatus;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Audit\Auditable;
use App\Support\Files\PrivateFile;
use App\Support\Modules\Module;
use App\Support\Modules\Modules;
use App\Support\Money\Money;
use App\Support\Money\Quantity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;

/**
 * Paket pengadaan. Persetujuan yang melekat pada paket adalah persetujuan pemenang.
 *
 * @property int $id
 * @property string|null $number
 * @property SourcingType $type
 * @property TenderAccess $access
 * @property EnvelopeMode $envelope_mode
 * @property string $title
 * @property string|null $description
 * @property Carbon|null $submission_deadline
 * @property EvaluationMethod $evaluation_method
 * @property string $technical_weight
 * @property string $price_weight
 * @property string $technical_minimum
 * @property AwardMode $award_mode
 * @property SourcingStatus $status
 * @property string|null $close_reason
 * @property Carbon|null $published_at
 * @property Carbon|null $technical_locked_at Khusus dua sampul
 * @property Carbon|null $evaluation_locked_at
 * @property int|null $parent_package_id
 * @property int $created_by
 * @property int $lock_version
 */
class SourcingPackage extends Model implements Approvable
{
    use Auditable, HasApprovals;

    protected $fillable = ['title', 'description', 'submission_deadline', 'evaluation_method', 'technical_weight', 'price_weight', 'technical_minimum', 'award_mode'];

    protected $attributes = [
        'number' => null, 'type' => 'rfq', 'access' => 'limited', 'envelope_mode' => 'single', 'description' => null, 'submission_deadline' => null, 'close_reason' => null,
        'published_at' => null, 'technical_locked_at' => null, 'evaluation_locked_at' => null, 'parent_package_id' => null, 'lock_version' => 0,
    ];

    protected function casts(): array
    {
        return [
            'type' => SourcingType::class, 'access' => TenderAccess::class, 'envelope_mode' => EnvelopeMode::class, 'technical_locked_at' => 'datetime', 'submission_deadline' => 'datetime', 'evaluation_method' => EvaluationMethod::class,
            'technical_weight' => 'decimal:4', 'price_weight' => 'decimal:4', 'technical_minimum' => 'decimal:4', 'award_mode' => AwardMode::class,
            'status' => SourcingStatus::class, 'published_at' => 'datetime', 'evaluation_locked_at' => 'datetime', 'lock_version' => 'integer',
        ];
    }

    /** @return HasMany<SourcingItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(SourcingItem::class, 'package_id')->orderBy('sequence');
    }

    /** @return HasManyThrough<SourcingItemSource, SourcingItem, $this> */
    public function sources(): HasManyThrough
    {
        return $this->hasManyThrough(SourcingItemSource::class, SourcingItem::class, 'package_id', 'sourcing_item_id');
    }

    /** @return HasMany<SourcingParticipant, $this> */
    public function participants(): HasMany
    {
        return $this->hasMany(SourcingParticipant::class, 'package_id');
    }

    /** @return HasMany<SourcingRound, $this> */
    public function rounds(): HasMany
    {
        return $this->hasMany(SourcingRound::class, 'package_id')->orderBy('sequence');
    }

    /** @return HasOne<SourcingRound, $this> */
    public function currentRound(): HasOne
    {
        return $this->hasOne(SourcingRound::class, 'package_id')->ofMany('sequence', 'max');
    }

    /** @return HasMany<SourcingQuestion, $this> */
    public function questions(): HasMany
    {
        return $this->hasMany(SourcingQuestion::class, 'package_id');
    }

    /** @return HasMany<DeadlineExtension, $this> */
    public function extensions(): HasMany
    {
        return $this->hasMany(DeadlineExtension::class, 'package_id');
    }

    /** @return HasMany<BidClarification, $this> */
    public function clarifications(): HasMany
    {
        return $this->hasMany(BidClarification::class, 'package_id');
    }

    /** @return HasMany<CommitteeMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(CommitteeMember::class, 'package_id');
    }

    /** @return HasMany<EvaluationCriterion, $this> */
    public function criteria(): HasMany
    {
        return $this->hasMany(EvaluationCriterion::class, 'package_id')->orderBy('stage')->orderBy('sequence');
    }

    /** @return HasMany<EvaluationResult, $this> */
    public function results(): HasMany
    {
        return $this->hasMany(EvaluationResult::class, 'package_id');
    }

    /** @return HasMany<Award, $this> */
    public function awards(): HasMany
    {
        return $this->hasMany(Award::class, 'package_id');
    }

    /** @return BelongsTo<self, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_package_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return MorphMany<PrivateFile, $this> Dokumen yang dibagikan ke semua peserta */
    public function attachments(): MorphMany
    {
        return $this->morphMany(PrivateFile::class, 'owner');
    }

    /** @return Builder<PurchaseRequisition> PR asal item paket ini */
    public function requisitions(): Builder
    {
        return PurchaseRequisition::query()->whereHas('items', fn (Builder $items) => $items->whereIn('id', $this->sources()->select('pr_item_id')));
    }

    /** @return HasOne<TenderDetail, $this> */
    public function tender(): HasOne
    {
        return $this->hasOne(TenderDetail::class, 'package_id');
    }

    /** @return HasMany<TenderSchedule, $this> */
    public function schedules(): HasMany
    {
        return $this->hasMany(TenderSchedule::class, 'package_id')->orderBy('scheduled_at');
    }

    /** @return HasMany<TenderAddendum, $this> */
    public function addenda(): HasMany
    {
        return $this->hasMany(TenderAddendum::class, 'package_id')->orderBy('number');
    }

    /** @return HasOne<AanwijzingRecord, $this> */
    public function aanwijzing(): HasOne
    {
        return $this->hasOne(AanwijzingRecord::class, 'package_id');
    }

    /** @return HasMany<BidOpening, $this> */
    public function openings(): HasMany
    {
        return $this->hasMany(BidOpening::class, 'package_id')->orderBy('id');
    }

    /** @return HasMany<TenderObjection, $this> */
    public function objections(): HasMany
    {
        return $this->hasMany(TenderObjection::class, 'package_id')->orderBy('id');
    }

    /** @return HasMany<Guarantee, $this> */
    public function guarantees(): HasMany
    {
        return $this->hasMany(Guarantee::class, 'package_id');
    }

    public function isTender(): bool
    {
        return $this->type === SourcingType::Tender;
    }

    public function isTwoEnvelope(): bool
    {
        return $this->envelope_mode === EnvelopeMode::Two;
    }

    /** Nilai dan anggota panitia tidak dapat diubah lagi. */
    public function isScoringLocked(): bool
    {
        return $this->technical_locked_at !== null || $this->evaluation_locked_at !== null;
    }

    public function scheduledAt(ScheduleStage $stage): ?Carbon
    {
        return $this->schedules()->where('stage', $stage)->first()?->scheduled_at;
    }

    /**
     * Petugas dengan izin lihat, atau evaluator yang ditugaskan.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->checkPermissionTo(Permission::SourcingView->value, 'web')) {
            $query->whereHas('members', fn (Builder $members) => $members->where('user_id', $user->id));
        }
    }

    /**
     * Paket yang mengundang vendor akun ini, dan tender terbuka di bidang usahanya. Draft tidak pernah terlihat.
     *
     * @param  Builder<self>  $query
     */
    public function scopeForVendor(Builder $query, VendorUser $account): void
    {
        $served = fn (QueryBuilder $categories) => $categories->select('category_id')->from('category_vendor')->where('vendor_id', $account->vendor_id);

        $query->whereNotNull('published_at')
            ->unless(app(Modules::class)->isEnabled(Module::Tendering), fn (Builder $packages) => $packages->where('type', SourcingType::Rfq))
            ->where(fn (Builder $visible) => $visible
                ->whereHas('participants', fn (Builder $participants) => $participants->where('vendor_id', $account->vendor_id))
                ->orWhere(fn (Builder $open) => $open->where('access', TenderAccess::Open)
                    ->whereExists(fn (QueryBuilder $vendor) => $vendor->from('vendors')->where(['id' => $account->vendor_id, 'status' => VendorStatus::Active]))
                    // Vendor yang terdaftar di kategori induk juga melayani kategori turunannya.
                    ->whereHas('items.category', fn (Builder $category) => $category->where(fn (Builder $accepted) => $accepted->whereIn('id', $served)->orWhereIn('parent_id', $served)))));
    }

    /** Batas waktu server menjadi acuan, bukan status yang diperbarui jadwal (PRD 4.6). */
    public function acceptsBids(): bool
    {
        return $this->status === SourcingStatus::Published && $this->submission_deadline !== null && now()->lt($this->submission_deadline);
    }

    /** Tahap yang boleh diketahui peserta. Persetujuan internal tampil sebagai evaluasi. */
    public function vendorStatus(): SourcingStatus
    {
        return match ($this->status) {
            SourcingStatus::Published => $this->acceptsBids() ? SourcingStatus::Published : $this->type->closedStatus(),
            SourcingStatus::AwardApproval => SourcingStatus::Evaluation,
            // Pemenang tender baru diketahui peserta setelah diumumkan.
            SourcingStatus::Awarded => $this->isTender() ? SourcingStatus::Evaluation : SourcingStatus::Awarded,
            default => $this->status,
        };
    }

    public function hasTechnicalCriteria(): bool
    {
        return $this->criteria()->where('stage', CriterionStage::Technical)->exists();
    }

    public function approvalDocumentType(): ApprovalDocumentType
    {
        return ApprovalDocumentType::Award;
    }

    public function approvalSubject(): string
    {
        return "{$this->number} - {$this->title}";
    }

    public function approvalAmount(): string
    {
        return $this->proposedAwards()->reduce(fn (Money $sum, Award $award): Money => $sum->add(Money::of($award->total)), Money::zero())->amount;
    }

    /** Paket lintas divisi memakai aturan umum (K-17). */
    public function approvalDivisionId(): ?int
    {
        $divisions = Division::query()->whereIn('id', $this->requisitions()->select('division_id'))->pluck('id');

        return $divisions->count() === 1 ? (int) $divisions->first() : null;
    }

    public function approvalCreatorIds(): array
    {
        return [$this->created_by];
    }

    public function approvalDetails(): array
    {
        $awards = $this->proposedAwards();

        return array_filter([
            __('Pemenang') => $awards->map(fn (Award $award): string => $award->vendor?->name.' ('.Money::of($award->total)->format().')')->implode(', '),
            __('Metode evaluasi') => $this->evaluation_method->label(),
            __('Penetapan') => $this->award_mode->label(),
            __('Peserta diundang') => (string) $this->participants()->count(),
            __('Alasan memilih selain peringkat 1') => $awards->pluck('reason_not_first')->filter()->implode(' '),
        ]);
    }

    public function approvalLines(): array
    {
        return AwardItem::query()->whereIn('award_id', $this->proposedAwards()->modelKeys())->with(['award.vendor', 'item.unit'])->orderBy('sourcing_item_id')->get()->toBase()
            ->map(fn (AwardItem $line): array => [
                'description' => "{$line->item?->description} - {$line->award?->vendor?->name}",
                'quantity' => Quantity::format($line->quantity).' '.$line->item?->unit?->name.', '.__('peringkat :rank', ['rank' => $line->rank]),
                'amount' => $line->total,
            ])->all();
    }

    public function onApproved(ApprovalRequest $request): void
    {
        app(ApproveAward::class)->execute($request, $this);
    }

    public function onRejected(ApprovalRequest $request): void
    {
        app(ReturnAward::class)->execute($request, $this);
    }

    public function onRevisionRequested(ApprovalRequest $request): void
    {
        app(ReturnAward::class)->execute($request, $this);
    }

    /** @return Collection<int, Award> Usulan terakhir, juga setelah diputuskan */
    private function proposedAwards(): Collection
    {
        return $this->awards()->with('vendor')->where('proposal', (int) $this->awards()->max('proposal'))->orderBy('id')->get();
    }

    protected function auditedAttributes(): array
    {
        return [...$this->fillable, 'number', 'type', 'access', 'envelope_mode', 'status', 'parent_package_id'];
    }
}
