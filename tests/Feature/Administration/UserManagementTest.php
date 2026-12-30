<?php

use App\Domain\Administration\Actions\CreateInitialAdmin;
use App\Domain\Administration\Actions\DeleteRole;
use App\Domain\Administration\Actions\ResetUserMfa;
use App\Domain\Administration\Actions\SaveDivision;
use App\Domain\Administration\Actions\SaveRole;
use App\Domain\Administration\Actions\SaveUser;
use App\Domain\Administration\Actions\SyncReferenceData;
use App\Domain\Administration\Enums\Permission;
use App\Domain\Administration\Enums\RoleName;
use App\Domain\Administration\Models\Division;
use App\Domain\Administration\Models\Role;
use App\Domain\Administration\Models\User;
use App\Filament\Admin\Resources\Divisions\Pages\CreateDivision;
use App\Filament\Admin\Resources\Roles\Pages\EditRole;
use App\Filament\Admin\Resources\Users\Pages\CreateUser;
use App\Filament\Admin\Resources\Users\Pages\EditUser;
use App\Support\Audit\AuditEntry;
use App\Support\Exceptions\BusinessRuleException;
use App\Support\Templates\TemplateCode;
use App\Support\Templates\TemplatedNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

use function Pest\Livewire\livewire;

function userData(array $overrides = []): array
{
    return [...['name' => 'Siti', 'email' => 'siti@contoh.test', 'division_id' => null, 'is_active' => true, 'roles' => ['requester']], ...$overrides];
}

describe('pengguna', function () {
    it('dibuat lewat layar, diaudit, dan diundang lewat email', function () {
        Notification::fake();
        $admin = actingInAdmin(superAdmin());

        livewire(CreateUser::class)->fillForm(userData(['email' => 'SITI@contoh.test']))->call('create')->assertHasNoFormErrors();

        $user = User::query()->where('email', 'siti@contoh.test')->sole();
        expect($user->getRoleNames()->all())->toBe(['requester']);

        $entry = AuditEntry::query()->where('event', 'user.roles_changed')->where('subject_id', $user->id)->sole();
        expect($entry->causer_id)->toBe($admin->id)->and($entry->ip_address)->not->toBeNull();
        Notification::assertSentTo($user, fn (TemplatedNotification $notification) => $notification->code === TemplateCode::AccountCreated
            && $notification->via($user) === ['mail']
            && str_contains((string) $notification->actionUrl, 'password-reset'));
    });

    it('menampilkan galat pada field yang benar', function () {
        actingInAdmin($admin = superAdmin());
        livewire(CreateUser::class)->fillForm(userData(['email' => $admin->email]))->call('create')->assertHasFormErrors(['email']);
    });

    it('tidak dapat dikelola tanpa izin', function () {
        app(SaveUser::class)->execute(internalUser(RoleName::Auditor), userData());
    })->throws(AuthorizationException::class);

    it('tidak dapat menaikkan peran sendiri', function () {
        $admin = superAdmin();
        app(SaveUser::class)->execute($admin, userData(['email' => $admin->email, 'roles' => ['super_admin', 'finance']]), $admin);
    })->throws(BusinessRuleException::class, 'akun sendiri');

    it('selalu menyisakan satu Super Administrator aktif', function (array $change) {
        $role = Role::query()->create(['name' => 'hr', 'label' => 'HR']);
        $role->givePermissionTo(Permission::UsersManage->value);
        $manager = User::factory()->create()->assignRole('hr');
        $admin = superAdmin();

        expect(fn () => app(SaveUser::class)->execute($manager, userData(['email' => $admin->email, ...$change]), $admin))
            ->toThrow(BusinessRuleException::class, 'minimal satu');

        superAdmin();
        app(SaveUser::class)->execute($manager, userData(['email' => $admin->email, ...$change]), $admin);
        expect(User::query()->role('super_admin')->where('is_active', true)->count())->toBe(1);
    })->with(['dinonaktifkan' => [['is_active' => false, 'roles' => ['super_admin']]], 'peran dicabut' => [['roles' => ['requester']]]]);

    it('menampilkan penolakan aturan di layar edit', function () {
        $admin = actingInAdmin(superAdmin());
        livewire(EditUser::class, ['record' => $admin->id])->fillForm(['is_active' => false])->call('save')->assertNotified();
        expect($admin->refresh()->is_active)->toBeTrue();
    });

    it('dapat direset 2FA-nya oleh admin lain saja', function () {
        Notification::fake();
        $admin = superAdmin();
        $user = internalUser(RoleName::Finance);

        app(ResetUserMfa::class)->execute($admin, $user);
        expect($user->refresh()->hasMfaEnabled())->toBeFalse();
        Notification::assertSentTo($user, TemplatedNotification::class);

        expect(fn () => app(ResetUserMfa::class)->execute($admin, $admin))->toThrow(BusinessRuleException::class)
            ->and(fn () => app(ResetUserMfa::class)->execute($user, $admin))->toThrow(AuthorizationException::class);
    });
});

describe('divisi', function () {
    it('dibuat lewat layar dan kodenya unik', function () {
        actingInAdmin(superAdmin());
        $data = ['code' => 'fin', 'name' => 'Keuangan', 'is_active' => true];

        livewire(CreateDivision::class)->fillForm($data)->call('create')->assertHasNoFormErrors();
        livewire(CreateDivision::class)->fillForm($data)->call('create')->assertHasFormErrors(['code']);
        expect(Division::query()->sole()->code)->toBe('FIN');
    });

    it('tidak dapat dinonaktifkan selama masih ada pengguna aktif', function () {
        $division = Division::factory()->create();
        User::factory()->create(['division_id' => $division->id]);

        app(SaveDivision::class)->execute(superAdmin(), ['code' => 'X', 'name' => 'X', 'is_active' => false], $division);
    })->throws(BusinessRuleException::class);

    it('tidak dapat dikelola tanpa izin', function () {
        app(SaveDivision::class)->execute(internalUser(RoleName::Management), ['code' => 'X', 'name' => 'X', 'is_active' => true]);
    })->throws(AuthorizationException::class);
});

describe('peran', function () {
    it('tambahan dapat dibuat, diubah, dan dihapus', function () {
        $admin = superAdmin();
        $role = app(SaveRole::class)->execute($admin, ['label' => 'Staf HR', 'permissions' => ['users.view']]);
        $user = User::factory()->create()->assignRole($role);
        expect($user->can('viewAny', User::class))->toBeTrue()->and($user->can('create', User::class))->toBeFalse();

        expect(fn () => app(DeleteRole::class)->execute($admin, $role))->toThrow(BusinessRuleException::class);
        $user->syncRoles([]);
        app(DeleteRole::class)->execute($admin, $role);
        expect(Role::query()->whereKey($role->id)->exists())->toBeFalse()
            ->and(AuditEntry::query()->where('event', 'role.deleted')->count())->toBe(1);
    });

    it('bawaan tidak dapat dihapus dan izin Super Administrator terkunci', function () {
        $admin = superAdmin();
        expect(fn () => app(DeleteRole::class)->execute($admin, Role::findByName('finance')))->toThrow(AuthorizationException::class)
            ->and(fn () => app(SaveRole::class)->execute($admin, ['label' => 'X', 'permissions' => []], Role::findByName('super_admin')))->toThrow(BusinessRuleException::class);
    });

    it('dapat diubah lewat layar', function () {
        actingInAdmin(superAdmin());
        $role = Role::findByName('requester');

        livewire(EditRole::class, ['record' => $role->id])->fillForm(['permissions' => ['divisions.view']])->call('save')->assertHasNoFormErrors();
        expect($role->refresh()->permissions->pluck('name')->all())->toBe(['divisions.view']);
    });

    it('menolak izin yang tidak dikenal', function () {
        app(SaveRole::class)->execute(superAdmin(), ['label' => 'X', 'permissions' => ['apa.saja']]);
    })->throws(ValidationException::class);
});

describe('data referensi dan admin pertama', function () {
    it('instalasi bersih memiliki peran tetapi tidak memiliki akun', function () {
        expect(Role::query()->count())->toBe(11)->and(User::query()->count())->toBe(0);
    });

    it('Super Administrator tidak otomatis memiliki wewenang transaksi', function () {
        expect(superAdmin()->can(Permission::VendorsManage->value))->toBeFalse();
    });

    it('sinkronisasi ulang tidak menimpa perubahan klien', function () {
        Role::findByName('auditor')->revokePermissionTo('users.view');
        app(SyncReferenceData::class)->execute();
        expect(Role::findByName('auditor')->hasPermissionTo('users.view'))->toBeFalse();
    });

    it('membuat admin pertama hanya sekali', function () {
        $this->artisan('app:create-admin')
            ->expectsQuestion('Nama', 'Admin')
            ->expectsQuestion('Email', 'admin@contoh.test')
            ->expectsQuestion('Kata sandi (minimal 12 karakter, huruf besar, huruf kecil, dan angka)', 'KataSandi12345')
            ->expectsQuestion('Ulangi kata sandi', 'KataSandi12345')
            ->assertSuccessful();

        expect(User::query()->sole()->isSuperAdmin())->toBeTrue()
            ->and(fn () => app(CreateInitialAdmin::class)->execute('B', 'b@contoh.test', 'KataSandi12345'))->toThrow(BusinessRuleException::class);
    });

    it('menolak kata sandi admin yang lemah', function () {
        app(CreateInitialAdmin::class)->execute('A', 'a@contoh.test', 'lemah');
    })->throws(ValidationException::class);
});
