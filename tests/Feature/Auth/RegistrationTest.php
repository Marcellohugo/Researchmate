<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Features;
use Tests\TestCase;

/** Memeriksa RegistrationTest melalui kondisi awal, aksi yang dijalankan, serta assertion hasil dan efek samping. */
class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    // Siapkan ulang aplikasi dan fake/prasyarat fitur untuk setiap test setelah setup induk.
    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::registration());
    }

    // Skenario: Form pendaftaran berhasil dirender ketika fitur registrasi aktif.
    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get(route('register'));

        $response->assertOk();
    }

    // Skenario: Input registrasi sah menghasilkan akun dan sesi autentikasi baru.
    public function test_new_users_can_register(): void
    {
        $response = $this->post(route('register.store'), [
            'name' => 'John Doe',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertSessionHasNoErrors()
            ->assertRedirect(route('dashboard', absolute: false));

        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertAuthenticated();
    }
}
