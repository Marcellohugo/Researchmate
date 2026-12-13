<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Memeriksa AuthenticationInputTest melalui kondisi awal, aksi yang dijalankan, serta assertion hasil dan efek samping. */
class AuthenticationInputTest extends TestCase
{
    use RefreshDatabase;

    // Skenario: Email nonstring ditolak sebelum normalisasi Fortify dapat menyebabkan error.
    public function test_authentication_endpoints_reject_non_string_email_instead_of_crashing(): void
    {
        foreach (['login.store', 'register.store', 'password.email', 'password.update'] as $route) {
            $this->postJson(route($route), [
                'name' => 'Peneliti',
                'email' => ['invalid'],
                'password' => 'password',
                'password_confirmation' => 'password',
                'token' => 'invalid',
            ])->assertUnprocessable()->assertJsonValidationErrors('email');
        }

        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertDatabaseCount('users', 0);
        $this->assertGuest();
    }

    // Skenario: Token reset nonstring ditolak pada batas validasi input.
    public function test_password_reset_rejects_non_string_token(): void
    {
        $user = User::factory()->create();

        $this->postJson(route('password.update'), [
            'email' => $user->email,
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
            'token' => ['invalid'],
        ])->assertUnprocessable()->assertJsonValidationErrors('token');
    }
}
