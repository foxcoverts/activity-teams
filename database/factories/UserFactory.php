<?php

namespace Database\Factories;

use App\Enums\MembershipRole;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'timezone' => 'Europe/London',
            'under_18' => false,
            'suspended' => false,
            'oversight' => false,
            'is_system_admin' => false,
        ];
    }

    /**
     * Use a name with an apostrophe for HTML escaping / timeline regressions.
     */
    public function withApostropheInName(?string $name = null): static
    {
        return $this->state(fn (): array => [
            'name' => $name ?? "Alex O'Brien",
        ]);
    }

    public function unverified(): static
    {
        return $this->state(fn (): array => ['email_verified_at' => null]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['password' => null]);
    }

    public function underEighteen(): static
    {
        return $this->state(fn (): array => ['under_18' => true]);
    }

    public function placeholder(): static
    {
        return $this->state(fn (): array => [
            'email' => null,
            'email_verified_at' => null,
            'password' => null,
        ]);
    }

    public function guest(): static
    {
        return $this->afterCreating(function (User $user): void {
            $user->memberships()->delete();
        });
    }

    /**
     * Mark the user as deleted.
     *
     * This must be called last in the factory chain to ensure the user is deleted after all other states and relationships have been applied.
     */
    public function deleted(): static
    {
        return $this->afterCreating(function (User $user): void {
            $user->delete();
        });
    }

    public function teamMember(?Team $team = null): static
    {
        return $this->afterCreating(function (User $user) use ($team): void {
            $team ??= Team::query()->orderByDesc('id')->first() ?? Team::factory()->create();
            $team->grant($user, MembershipRole::Member);
        });
    }

    public function teamManager(?Team $team = null): static
    {
        return $this->afterCreating(function (User $user) use ($team): void {
            $team ??= Team::query()->orderByDesc('id')->first() ?? Team::factory()->create();
            $team->grant($user, MembershipRole::Manager);
        });
    }

    public function suspended(): static
    {
        return $this->state(fn (): array => ['suspended' => true])
            ->afterCreating(function (User $user): void {
                $team = Team::query()->orderByDesc('id')->first() ?? Team::factory()->create();
                $team->grant($user, MembershipRole::Member);
            });
    }

    public function oversight(): static
    {
        return $this->state(fn (): array => ['oversight' => true]);
    }

    public function systemAdmin(): static
    {
        return $this->state(fn (): array => ['is_system_admin' => true]);
    }
}
