<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Memeriksa PasswordConfirmationTest melalui kondisi awal, aksi yang dijalankan, serta assertion hasil dan efek samping. */
class PasswordConfirmationTest extends TestCase
{
    use RefreshDatabase;

    // Skenario: Form konfirmasi kata sandi dapat dirender untuk pengguna yang masuk.
    public function test_confirm_password_screen_can_be_rendered(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('password.confirm'));

        $response->assertOk();
    }
}
