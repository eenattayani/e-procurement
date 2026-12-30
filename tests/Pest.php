<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Administration\Models\User;
use App\Domain\Vendor\Models\VendorUser;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');
pest()->extend(TestCase::class)->in('Concurrency');

function internalUser(RoleName ...$roles): User
{
    return User::factory()->withMfa()->role(...$roles)->create()->refresh();
}

function superAdmin(): User
{
    return internalUser(RoleName::SuperAdmin);
}

function actingInAdmin(User $user): User
{
    Filament::setCurrentPanel('admin');
    test()->actingAs($user, 'web');

    return $user;
}

function actingInVendor(VendorUser $user): VendorUser
{
    Filament::setCurrentPanel('vendor');
    test()->actingAs($user, 'vendor');

    return $user;
}
