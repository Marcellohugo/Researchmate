<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Memeriksa OfflineAuthenticationTest melalui kondisi awal, aksi yang dijalankan, serta assertion hasil dan efek samping. */
class OfflineAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    // Skenario: Registrasi produksi melakukan hashing tanpa permintaan jaringan.
    public function test_registration_hashes_the_password_without_network_access_in_production(): void
    {
        $this->app->instance('env', 'production');
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Http::preventStrayRequests();
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Http::fake();

        $this->withSession(['_token' => 'offline-test'])->post(route('register.store'), [
            '_token' => 'offline-test',
            'name' => 'Peneliti Lokal',
            'email' => 'lokal@example.com',
            'password' => 'FixtureOnly!7319',
            'password_confirmation' => 'FixtureOnly!7319',
        ])->assertSessionHasNoErrors()->assertRedirect('/dashboard');

        $user = User::where('email', 'lokal@example.com')->firstOrFail();
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertTrue(Hash::check('FixtureOnly!7319', $user->password));
        $this->assertNotSame('FixtureOnly!7319', $user->password);
        Http::assertNothingSent();
    }

    // Skenario: Kata sandi lemah gagal aturan produksi sebelum akun dibuat.
    public function test_production_registration_rejects_weak_passwords(): void
    {
        $this->app->instance('env', 'production');

        $this->withSession(['_token' => 'offline-test'])->post(route('register.store'), [
            '_token' => 'offline-test',
            'name' => 'Peneliti Lokal',
            'email' => 'lokal@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertSessionHasErrors('password');

        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertDatabaseCount('users', 0);
    }
}
