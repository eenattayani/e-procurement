<?php

namespace App\Domain\Vendor\Actions;

use App\Domain\Vendor\Enums\VendorStatus;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorUser;
use App\Support\Actions\Action;
use App\Support\Audit\Audit;
use App\Support\Exceptions\BusinessRuleException;
use Illuminate\Foundation\Auth\User as Authenticatable;

/** Setiap perubahan mengunci baris vendor lebih dulu, sehingga dua proses tidak saling mendahului. */
abstract class VendorAction extends Action
{
    protected function lock(Vendor $vendor): Vendor
    {
        return Vendor::query()->lockForUpdate()->findOrFail($vendor->id);
    }

    protected function ensureEditable(Authenticatable $actor, Vendor $vendor): void
    {
        if ($actor instanceof VendorUser && ! $vendor->status->acceptsVendorChanges()) {
            throw new BusinessRuleException(__('Data tidak dapat diubah selama status vendor :status.', ['status' => $vendor->status->label()]));
        }
    }

    /** @param array<string, mixed> $properties */
    protected function transition(Vendor $vendor, VendorStatus $to, string $event, array $properties = []): void
    {
        $from = $vendor->status;

        if (! in_array($to, $from->allowedTransitions(), true)) {
            throw new BusinessRuleException(__('Status vendor tidak dapat diubah dari :from menjadi :to.', ['from' => $from->label(), 'to' => $to->label()]));
        }

        $vendor->forceFill(['status' => $to])->save();

        Audit::record($event, $vendor, ['status' => $from->value], ['status' => $to->value], $properties);
    }

    protected function isSubmitter(Authenticatable $actor, ?string $type, ?int $id): bool
    {
        return $type === $actor->getMorphClass() && $id === $actor->getKey();
    }
}
