<?php

namespace Tests\Feature\Settings;

use App\Jobs\PruneVectorIndex;
use App\Models\Document;
use App\Models\ResearchProject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Memeriksa ProfileUpdateTest melalui kondisi awal, aksi yang dijalankan, serta assertion hasil dan efek samping. */
class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    // Skenario: Pengguna aktif dapat membuka profil.
    public function test_profile_page_is_displayed(): void
    {
        $this->actingAs($user = User::factory()->create());

        $response = $this->get(route('profile.edit'))->assertOk()->assertSee(__('Update password'))->assertSee(__('Delete account'));
        $html = new \DOMDocument;
        @$html->loadHTML('<?xml encoding="utf-8" ?>'.$response->getContent());
        $xpath = new \DOMXPath($html);
        $this->assertSame(1, $xpath->query('//details[not(@open)]//form[@*[name()="wire:submit"]="updatePassword"]')->length);
        $response->assertSeeText('Simpan profil')->assertSeeText('Simpan kata sandi')->assertSeeText('Gelap');
        $this->assertSame(0, $xpath->query('//*[@data-flux-navlist]')->length);
        $this->assertSame(1, $xpath->query('//input[@type="password" and @autocomplete="current-password"]')->length);
        $this->assertSame(2, $xpath->query('//input[@type="password" and @autocomplete="new-password"]')->length);
        $this->assertSame(1, $xpath->query('//a[@href="'.route('dashboard').'" and contains(normalize-space(.), "Kembali ke dasbor")]')->length);
    }

    public function test_appearance_choices_open_in_a_left_submenu_without_navigating_to_settings(): void
    {
        $response = $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk();
        $html = new \DOMDocument;
        @$html->loadHTML('<?xml encoding="utf-8" ?>'.$response->getContent());
        $xpath = new \DOMXPath($html);
        $submenu = $xpath->query('//header//ui-submenu/ui-menu[@position="left start"]');
        $this->assertSame(1, $submenu->length);
        $this->assertSame(0, $xpath->query('//header//a[@href="'.route('appearance.edit').'"]')->length);
        $this->assertSame(1, $xpath->query('.//ui-menu-radio-group[@*[name()="x-model"]="$flux.appearance"]', $submenu->item(0))->length);
        foreach (['light' => 'Terang', 'dark' => 'Gelap', 'system' => 'Sistem'] as $value => $label) {
            $this->assertSame(1, $xpath->query('.//ui-menu-radio[@value="'.$value.'" and contains(normalize-space(.), "'.$label.'")]', $submenu->item(0))->length);
        }
    }

    // Skenario: Nama dan email sah dapat diperbarui.
    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $response = Livewire::test('pages::settings.profile')
            ->set('name', 'Test User')
            ->set('email', 'test@example.com')
            ->call('updateProfileInformation');

        $response->assertHasNoErrors();

        $user->refresh();

        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertEquals('Test User', $user->name);
        $this->assertEquals('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    // Skenario: Email tidak berubah mempertahankan status verifikasi.
    public function test_email_verification_status_is_unchanged_when_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $response = Livewire::test('pages::settings.profile')
            ->set('name', 'Test User')
            ->set('email', $user->email)
            ->call('updateProfileInformation');

        $response->assertHasNoErrors();

        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    // Skenario: Email huruf besar dinormalisasi dan tetap bisa dipakai login.
    public function test_uppercase_profile_email_is_normalized_and_can_log_in(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test('pages::settings.profile')
            ->set('email', 'PENELITI@example.com')
            ->call('updateProfileInformation')
            ->assertHasNoErrors();

        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertSame('peneliti@example.com', $user->refresh()->email);
        $this->post(route('logout'));
        $this->post(route('login.store'), [
            'email' => 'PENELITI@example.com',
            'password' => 'password',
        ])->assertSessionHasNoErrors()->assertRedirect('/dashboard');
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertAuthenticatedAs($user);
    }

    // Skenario: Variasi huruf besar/kecil tidak boleh menduplikasi email akun lain.
    public function test_profile_email_cannot_duplicate_another_user_with_different_case(): void
    {
        $other = User::factory()->create(['email' => 'peneliti@example.com']);
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test('pages::settings.profile')
            ->set('email', 'PENELITI@example.com')
            ->call('updateProfileInformation')
            ->assertHasErrors(['email' => 'unique']);

        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertSame('peneliti@example.com', $other->refresh()->email);
        $this->assertNotSame($other->email, $user->refresh()->email);
    }

    // Skenario: Kata sandi benar memungkinkan penghapusan akun.
    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $response = Livewire::test('pages::settings.delete-user-modal')
            ->set('password', 'password')
            ->call('deleteUser');

        $response
            ->assertHasNoErrors()
            ->assertRedirect('/');

        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertNull($user->fresh());
        $this->assertFalse(auth()->check());
    }

    // Skenario: Kata sandi salah mencegah penghapusan akun.
    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $response = Livewire::test('pages::settings.delete-user-modal')
            ->set('password', 'wrong-password')
            ->call('deleteUser');

        $response->assertHasErrors(['password']);

        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertNotNull($user->fresh());
    }

    // Skenario: Penghapusan hanya membersihkan berkas akun target dan mengantrekan pembersihan indeks terkait.
    public function test_account_deletion_removes_only_its_private_files_and_queues_vector_cleanup(): void
    {
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Storage::fake('local');
        // Isolasi layanan atau efek samping dengan fake agar skenario deterministik.
        Queue::fake();
        $user = User::factory()->create();
        $project = ResearchProject::factory()->for($user)->create();
        $secondProject = ResearchProject::factory()->for($user)->create();
        $other = ResearchProject::factory()->create();
        foreach ([$project, $other] as $item) {
            $path = 'projects/'.$item->id.'/documents/test.pdf';
            Storage::disk('local')->put($path, 'test');
            Document::query()->create(['project_id' => $item->id, 'original_filename' => 'test.pdf', 'storage_path' => $path,
                'mime_type' => 'application/pdf', 'file_size' => 4, 'file_hash' => hash('sha256', 'test')]);
        }
        $this->actingAs($user);
        Livewire::test('pages::settings.delete-user-modal')->set('password', 'password')->call('deleteUser')->assertHasNoErrors();
        Storage::disk('local')->assertMissing('projects/'.$project->id.'/documents/test.pdf');
        Storage::disk('local')->assertExists('projects/'.$other->id.'/documents/test.pdf');
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        $this->assertNull($user->fresh());
        $this->assertDatabaseHas('documents', ['project_id' => $other->id]);
        foreach ([$project, $secondProject] as $deletedProject) {
            // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
            Queue::assertPushed(PruneVectorIndex::class, fn ($job) => $job->projectId === $deletedProject->id && $job->documentId === null);
        }
        // Periksa hasil, isi penyimpanan, atau request tercatat sesuai kontrak skenario.
        Queue::assertPushed(PruneVectorIndex::class, 2);
    }
}
