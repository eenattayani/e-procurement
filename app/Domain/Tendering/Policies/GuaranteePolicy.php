<?php

namespace App\Domain\Tendering\Policies;

use App\Domain\Contract\Models\Contract;
use App\Domain\Evaluation\Models\Award;
use App\Domain\Sourcing\Policies\PackageChildPolicy;
use App\Domain\Tendering\Models\Guarantee;
use App\Domain\Vendor\Models\VendorUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Gate;

/** Mengikuti hak lihat paket tender atau kontraknya. Pembaca kontrak juga melihat jaminan pelaksanaan dari tender asalnya. */
class GuaranteePolicy extends PackageChildPolicy
{
    /** @param Guarantee|null $record */
    public function view(Authenticatable $actor, ?Model $record = null): bool
    {
        if ($record === null || $actor instanceof VendorUser) {
            return false;
        }

        if ($record->package_id !== null && parent::view($actor, $record)) {
            return true;
        }

        $contract = match (true) {
            $record->contract_id !== null => $record->contract,
            $record->owner_type === (new Award)->getMorphClass() => Contract::query()->where('award_id', $record->owner_id)->latest('id')->first(),
            default => null,
        };

        return $contract !== null && Gate::forUser($actor)->allows('view', $contract);
    }
}
