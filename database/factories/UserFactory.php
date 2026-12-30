<?php

namespace Database\Factories;

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Administration\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => 'KataSandi12345',
            'is_active' => true,
        ];
    }

    public function role(RoleName ...$roles): static
    {
        return $this->afterCreating(fn (User $user) => $user->syncRoles(array_column($roles, 'value')));
    }

    public function withMfa(): static
    {
        return $this->afterMaking(fn (User $user) => $user->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP']));
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
