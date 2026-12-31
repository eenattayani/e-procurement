<?php

namespace App\Domain\Administration\Models;

use App\Domain\Administration\Concerns\InteractsWithMfa;
use App\Domain\Administration\Contracts\RequiresMfa;
use App\Domain\Administration\Enums\RoleName;
use App\Domain\Integration\Models\ApiToken;
use App\Support\Audit\Auditable;
use App\Support\Settings\Settings;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * Akun internal.
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property int|null $division_id
 * @property bool $is_active
 * @property string|null $app_authentication_secret
 * @property array<string>|null $app_authentication_recovery_codes
 */
class User extends Authenticatable implements FilamentUser, RequiresMfa
{
    /** @use HasFactory<UserFactory> */
    use Auditable, HasFactory, HasRoles, InteractsWithMfa, Notifiable;

    /** @use HasApiTokens<ApiToken> */
    use HasApiTokens;

    protected string $guard_name = 'web';

    protected $fillable = ['name', 'email', 'password', 'division_id', 'is_active'];

    protected $hidden = ['password', 'remember_token', 'app_authentication_secret', 'app_authentication_recovery_codes'];

    protected $attributes = [
        'is_active' => true,
        'remember_token' => null,
        'app_authentication_secret' => null,
        'app_authentication_recovery_codes' => null,
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'app_authentication_secret' => 'encrypted',
            'app_authentication_recovery_codes' => 'encrypted:array',
        ];
    }

    /** @return Attribute<string, string> */
    protected function email(): Attribute
    {
        return Attribute::set(fn (string $value): string => Str::lower(trim($value)));
    }

    /** @return BelongsTo<Division, $this> */
    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active && $panel->getId() === 'admin';
    }

    public function requiresMfa(): bool
    {
        return $this->hasAnyRole(app(Settings::class)->list('security.mfa_required_roles'));
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(RoleName::SuperAdmin->value);
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }

    protected function auditedAttributes(): array
    {
        return ['name', 'email', 'division_id', 'is_active'];
    }
}
