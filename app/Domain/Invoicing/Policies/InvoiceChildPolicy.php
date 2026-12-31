<?php

namespace App\Domain\Invoicing\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\User;
use App\Support\Policies\InternalPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Gate;

/** Hasil pencocokan dan bukti bayar adalah catatan internal. Vendor membaca ringkasan pembayarannya di halaman invoice. */
class InvoiceChildPolicy extends InternalPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::InvoicesView;
    }

    public function view(Authenticatable $actor, ?Model $record = null): bool
    {
        $invoice = $record?->getRelationValue('invoice') ?? $record?->getRelationValue('item')?->invoice;

        return $actor instanceof User && $invoice instanceof Model && Gate::forUser($actor)->allows('view', $invoice);
    }
}
