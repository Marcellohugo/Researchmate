<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

// Factory akun menggunakan email unik dan hash kata sandi yang dipakai ulang untuk mempercepat pengujian.
/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * Hash kata sandi bersama agar factory tidak mengulang hashing pada setiap akun.
     */
    protected static ?string $password;

    /**
     * Bentuk atribut awal akun; operator ??= membuat hash hanya saat pertama diperlukan.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // Identitas diacak, email dianggap terverifikasi, dan remember token dibuat untuk akun contoh.
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Buat varian akun yang belum memverifikasi email tanpa mengubah atribut lainnya.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
