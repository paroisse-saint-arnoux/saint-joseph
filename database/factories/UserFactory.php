<?php

namespace Database\Factories;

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
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /** Administration générale (tous les droits). */
    public function admin(): static
    {
        return $this->state(fn () => ['is_admin' => true, 'can_edit_content' => true, 'can_sell' => true]);
    }

    /** Textes, articles, bibliothèque d'images. */
    public function editor(): static
    {
        return $this->state(fn () => ['can_edit_content' => true]);
    }

    /** Ventes seulement (caisse, goodies, huile). */
    public function seller(): static
    {
        return $this->state(fn () => ['can_sell' => true]);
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
