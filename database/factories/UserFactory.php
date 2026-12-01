<?php

namespace Database\Factories;

use App\Models\Department;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => fake()->unique()->numerify('77#######'),
            'user_name' => fake()->unique()->userName(),
            'is_active' => true,
            'custom_role_name' => null,
            'has_custom_permissions' => false,
            'must_change_password' => true,
            'email' => fake()->unique()->safeEmail(),
            'image' => null,
            'email_verified_at' => now(),
            'last_login_at' => null,
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    public function active(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => true,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }

    public function forDepartment(Department $department, bool $isActiveInDepartment = true): static
    {
        return $this->afterCreating(function (User $user) use ($department, $isActiveInDepartment): void {
            $user->departments()->syncWithoutDetaching([
                $department->id => ['is_active' => $isActiveInDepartment],
            ]);
        });
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
