<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'actor_type' => 'customer',
            'phone' => fake()->unique()->numerify('+9665########'),
            'email' => fake()->optional()->safeEmail(),
            'password' => static::$password ??= 'password',
            'status' => 'active',
            'token_version' => 0,
        ];
    }
}
