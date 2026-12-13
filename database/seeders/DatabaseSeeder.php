<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/** Menambahkan satu akun contoh melalui factory saat seeding database dijalankan. */
class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Isi database dengan akun contoh untuk kebutuhan pengembangan.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        // Akun contoh memakai kata sandi bawaan UserFactory; seeder tidak mengisi proyek atau dokumen.
        User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);
    }
}
