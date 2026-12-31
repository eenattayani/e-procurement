<?php

namespace App\Domain\Integration\Policies;

use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Models\User;
use App\Domain\Integration\Models\ApiToken;
use App\Support\Policies\InternalPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;

/** Token hanya dibuat pemilik akunnya, sehingga admin tidak dapat bertindak sebagai orang lain. Admin melihat dan mencabut semuanya. */
class ApiTokenPolicy extends InternalPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::ApiTokensManage;
    }

    public function viewAny(Authenticatable $actor): bool
    {
        return parent::viewAny($actor) || $this->create($actor);
    }

    /** @param ApiToken|null $record */
    public function view(Authenticatable $actor, ?Model $record = null): bool
    {
        return parent::view($actor, $record) || ($record !== null && $this->owns($actor, $record));
    }

    public function create(Authenticatable $actor): bool
    {
        return $this->allows($actor, Permission::ApiTokensCreate);
    }

    /**
     * Mencabut token. Pemilik tetap boleh mencabut tokennya walau izin membuatnya sudah dicabut.
     *
     * @param  ApiToken|null  $record
     */
    public function delete(Authenticatable $actor, ?Model $record = null): bool
    {
        return $record !== null && ($this->allows($actor, Permission::ApiTokensManage) || $this->owns($actor, $record));
    }

    private function owns(Authenticatable $actor, Model $record): bool
    {
        return $actor instanceof User && $actor->is_active
            && $record->getAttribute('tokenable_type') === $actor->getMorphClass() && $record->getAttribute('tokenable_id') === $actor->id;
    }
}
