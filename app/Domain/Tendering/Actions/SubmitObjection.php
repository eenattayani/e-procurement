<?php

namespace App\Domain\Tendering\Actions;

use App\Domain\Evaluation\Enums\AwardStatus;
use App\Domain\Sourcing\Enums\SourcingStatus;
use App\Domain\Sourcing\LatestOffers;
use App\Domain\Sourcing\Models\SourcingPackage;
use App\Domain\Sourcing\SourcingNotifier;
use App\Domain\Tendering\Enums\ObjectionStatus;
use App\Domain\Tendering\Models\TenderDetail;
use App\Domain\Tendering\Models\TenderObjection;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Files\StorePrivateFile;
use App\Support\Templates\TemplateCode;
use Illuminate\Support\Facades\Validator;

/** Sanggahan dari peserta yang menawar dan tidak menang, sekali untuk setiap pengumuman. */
class SubmitObjection extends TenderAction
{
    public function __construct(private readonly LatestOffers $offers, private readonly StorePrivateFile $files, private readonly SourcingNotifier $notifier) {}

    /** @param array<string, mixed> $data */
    public function execute(VendorUser $actor, SourcingPackage $package, array $data): TenderObjection
    {
        $this->authorize($actor, 'bid', $package);
        $validated = Validator::make($data, ['content' => ['required', 'string', 'max:10000'], 'file' => ['nullable', 'file']], attributes: ['content' => __('Isi sanggahan'), 'file' => __('Berkas pendukung')])->validate();

        return $this->transact($actor, function () use ($actor, $package, $validated): TenderObjection {
            $package = $this->lock($package, SourcingStatus::Objection);
            /** @var TenderDetail $detail */
            $detail = $package->tender()->firstOrFail();
            $participant = $package->participants()->where('vendor_id', $actor->vendor_id)->firstOrFail();

            if (! $detail->acceptsObjections()) {
                throw new BusinessRuleException(__('Masa sanggah sudah berakhir.'));
            }

            if (! $this->offers->openedBids($package)->contains('participant_id', $participant->id)) {
                throw new BusinessRuleException(__('Sanggahan hanya untuk peserta yang mengirim penawaran.'));
            }

            if ($package->awards()->where(['status' => AwardStatus::Approved, 'vendor_id' => $actor->vendor_id])->exists()) {
                throw new BusinessRuleException(__('Pemenang tidak dapat mengajukan sanggahan.'));
            }

            if ($package->objections()->where('participant_id', $participant->id)->where('submitted_at', '>=', $detail->announced_at)->exists()) {
                throw new BusinessRuleException(__('Perusahaan Anda sudah mengajukan sanggahan untuk pengumuman ini.'));
            }

            $objection = $package->objections()->make(['content' => $validated['content']]);
            $objection->forceFill(['participant_id' => $participant->id, 'status' => ObjectionStatus::Submitted, 'submitted_by' => $actor->id, 'submitted_at' => now()])->save();

            if (isset($validated['file'])) {
                $this->files->execute($actor, $validated['file'], 'objection', $objection);
            }

            Audit::record('sourcing.objection_submitted', $package, properties: ['note' => $actor->vendor?->name]);
            $this->notifier->owner($package, TemplateCode::TenderObjectionSubmitted, ['vendor' => (string) $actor->vendor?->name]);

            return $objection;
        });
    }
}
