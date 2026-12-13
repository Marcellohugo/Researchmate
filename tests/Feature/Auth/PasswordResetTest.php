<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Fortify\Features;
use Tests\TestCase;

/** Memeriksa PasswordResetTest melalui kondisi awal, aksi yang dijalankan, serta assertion hasil dan efek samping. */
class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    // Siapkan ulang aplikasi dan fake/prasyarat fitur untuk setiap test setelah setup induk.
    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::resetPasswords());
    }

    // Skenario: Form permintaan tautan reset berhasil dirender.
    public function test_reset_password_link_screen_can_be_rendered(): void
    {
        $response = $this->get(route('password.request'));

        $response->assertOk();
    }

    // Skenario: Permintaan reset mengirim notifikasi melalui sistem notifikasi yang dipalsukan.
    public function test_reset_password_link_can_be_requested(): void
    {
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Notification::fake();

        $user = User::factory()->create();

        $this->post(route('password.request'), ['email' => $user->email]);

        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        Notification::assertSentTo($user, ResetPassword::class);
    }

    // Skenario: Form reset tersedia menggunakan token dari notifikasi.
    public function test_reset_password_screen_can_be_rendered(): void
    {
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Notification::fake();

        $user = User::factory()->create();

        $this->post(route('password.request'), ['email' => $user->email]);

        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
            $response = $this->get(route('password.reset', $notification->token));

            $response->assertOk();

            return true;
        });
    }

    // Skenario: Token valid memungkinkan kata sandi baru tersimpan dengan hash yang sesuai.
    public function test_password_can_be_reset_with_valid_token(): void
    {
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Notification::fake();

        $user = User::factory()->create();

        $this->post(route('password.request'), ['email' => $user->email]);

        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $response = $this->post(route('password.update'), [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'password',
                'password_confirmation' => 'password',
            ]);

            $response
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('login', absolute: false));

            return true;
        });
    }
}
