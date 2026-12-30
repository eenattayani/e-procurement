<?php

namespace App\Domain\Vendor\Models;

use App\Domain\Administration\Concerns\InteractsWithMfa;
use App\Domain\Administration\Contracts\RequiresMfa;
use App\Domain\Vendor\Enums\VendorUserRole;
use App\Support\Audit\Auditable;
use App\Support\Settings\Settings;
use Database\Factories\VendorUserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

/**
 * Akun portal vendor.
 *
 * @property int $id
 * @property int $vendor_id
 * @property string $name
 * @property string $email
 * @property VendorUserRole $role
 * @property bool $is_active
 * @property string|null $app_authentication_secret
 * @property array<string>|null $app_authentication_recovery_codes
 */
class VendorUser extends Authenticatable implements BelongsToVendor, FilamentUser, MustVerifyEmail, RequiresMfa
{
    /** @use HasFactory<VendorUserFactory> */
    use Auditable, HasFactory, InteractsWithMfa, Notifiable;

    protected $fillable = ['name', 'email', 'password'];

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
            'role' => VendorUserRole::class,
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

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function ownerVendorId(): int
    {
        return $this->vendor_id;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active && $panel->getId() === 'vendor';
    }

    public function requiresMfa(): bool
    {
        return app(Settings::class)->boolean('security.vendor_mfa_required');
    }

    protected static function newFactory(): VendorUserFactory
    {
        return VendorUserFactory::new();
    }

    protected function auditedAttributes(): array
    {
        return ['vendor_id', 'name', 'email', 'role', 'is_active'];
    }
}
