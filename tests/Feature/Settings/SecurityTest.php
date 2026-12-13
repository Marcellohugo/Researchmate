<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

/** Memeriksa SecurityTest melalui kondisi awal, aksi yang dijalankan, serta assertion hasil dan efek samping. */
class SecurityTest extends TestCase
{
    use RefreshDatabase;

    // Skenario: Halaman keamanan dapat dibuka sesuai prasyarat akun.
    public function test_security_settings_page_can_be_rendered(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('security.edit'));

        $response->assertOk();

    }

    // Skenario: Konfirmasi kata sandi diwajibkan ketika fitur tersebut aktif.
    public function test_security_settings_page_requires_password_confirmation_when_enabled(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->get(route('security.edit'));

        $response->assertRedirect(route('password.confirm'));
    }

    // Skenario: Halaman tetap tampil tanpa autentikasi dua faktor saat fitur itu dinonaktifkan.
    public function test_security_settings_page_renders_without_two_factor_when_feature_is_disabled(): void
    {
        config(['fortify.features' => []]);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('security.edit'))
            ->assertOk()
            ->assertSee(__('Update password'))
            ->assertDontSee(__('Manage your passkeys for passwordless sign-in'))
            ->assertDontSee(__('Two-factor authentication'));
    }

    // Skenario: Kata sandi baru sah disimpan sebagai hash yang dapat diverifikasi.
    public function test_password_can_be_updated(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('password'),
        ]);

        $this->actingAs($user);

        $response = Livewire::test('pages::settings.security')
            ->set('current_password', 'password')
            ->set('password', 'new-password')
            ->set('password_confirmation', 'new-password')
            ->call('updatePassword');

        $response->assertHasNoErrors();

        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertTrue(Hash::check('new-password', $user->refresh()->password));
    }

    // Skenario: Kata sandi lama salah mencegah perubahan akun.
    public function test_correct_password_must_be_provided_to_update_password(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('password'),
        ]);

        $this->actingAs($user);

        $response = Livewire::test('pages::settings.security')
            ->set('current_password', 'wrong-password')
            ->set('password', 'new-password')
            ->set('password_confirmation', 'new-password')
            ->call('updatePassword');

        $response->assertHasErrors(['current_password']);
    }

    public function test_embedded_account_password_form_keeps_validation_and_clears_secret_inputs(): void
    {
        $user = User::factory()->create(['password' => Hash::make('password')]);
        $this->actingAs($user);

        Livewire::test('pages::settings.security', ['embedded' => true])
            ->set('current_password', 'wrong-password')
            ->set('password', 'new-password')
            ->set('password_confirmation', 'new-password')
            ->call('updatePassword')
            ->assertHasErrors(['current_password'])
            ->assertSet('current_password', '')
            ->assertSet('password', '')
            ->assertSet('password_confirmation', '');
        $this->assertTrue(Hash::check('password', $user->fresh()->password));

        Livewire::test('pages::settings.security', ['embedded' => true])
            ->set('current_password', 'password')
            ->set('password', 'new-password')
            ->set('password_confirmation', 'different-password')
            ->call('updatePassword')
            ->assertHasErrors(['password'])
            ->assertSet('password', '')
            ->assertSet('password_confirmation', '');
        $this->assertTrue(Hash::check('password', $user->fresh()->password));

        Livewire::test('pages::settings.security', ['embedded' => true])
            ->set('current_password', 'password')
            ->set('password', 'new-password')
            ->set('password_confirmation', 'new-password')
            ->call('updatePassword')
            ->assertHasNoErrors()
            ->assertSet('current_password', '')
            ->assertSet('password', '')
            ->assertSet('password_confirmation', '');
        $this->assertTrue(Hash::check('new-password', $user->fresh()->password));
    }
}
