<?php

namespace Database\Factories;

use App\Domain\Vendor\Enums\VendorUserRole;
use App\Domain\Vendor\Models\Vendor;
use App\Domain\Vendor\Models\VendorUser;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<VendorUser> */
class VendorUserFactory extends Factory
{
    protected $model = VendorUser::class;

    public function definition(): array
    {
        return [
            'vendor_id' => Vendor::factory(),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => 'KataSandi12345',
            'role' => VendorUserRole::Owner,
            'is_active' => true,
            'email_verified_at' => now(),
        ];
    }
}
