<?php

namespace Tests\Feature;

use App\Models\ResearchProject;
use App\Models\ResearchRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Memeriksa DashboardTest melalui kondisi awal, aksi yang dijalankan, serta assertion hasil dan efek samping. */
class DashboardTest extends TestCase
{
    use RefreshDatabase;

    // Skenario: Pengunjung tanpa sesi diarahkan dari dasbor ke login.
    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    // Skenario: Pengguna terautentikasi dapat membuka dasbor.
    public function test_authenticated_users_can_visit_the_dashboard(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get(route('dashboard'));
        $response->assertOk()
            ->assertSee($user->name)
            ->assertSee('ResearchMate</title>', false)
            ->assertDontSee('ResearchMate AI</title>', false)
            ->assertSee('Proyek baru')
            ->assertDontSee('Koneksi AI')
            ->assertDontSee('Artikel tersimpan')
            ->assertDontSee('Kandidat celah riset')
            ->assertViewMissing('stats')
            ->assertDontSee('href="https://github.com/laravel', false);
    }

    public function test_removed_ai_settings_redirect_without_calling_the_gateway(): void
    {
        Http::fake();
        $this->actingAs(User::factory()->create());

        $this->get('/settings/ai')->assertRedirect(route('dashboard'));
        $this->post('/settings/ai/check')->assertNotFound();
        Http::assertNothingSent();
    }

    // Skenario: Route pengaturan mewajibkan sesi login.
    public function test_settings_routes_require_authentication(): void
    {
        foreach (['profile.edit', 'security.edit', 'appearance.edit'] as $route) {
            $this->get(route($route))->assertRedirect(route('login'));
        }
    }

    // Skenario: Dasbor hanya menampilkan identitas pengguna aktif.
    public function test_dashboard_displays_only_the_current_users_identity(): void
    {
        $owner = User::factory()->create(['name' => 'Peneliti Satu']);
        $other = User::factory()->create(['name' => 'Peneliti Dua']);

        $this->actingAs($owner)->get(route('dashboard'))
            ->assertOk()
            ->assertSee($owner->name)
            ->assertDontSee($other->name)
            ->assertDontSee($other->email);
    }

    public function test_dashboard_omits_activity_and_keeps_project_access_scoped_to_owner(): void
    {
        $owner = User::factory()->create();
        $project = ResearchProject::factory()->for($owner)->create(['title' => 'Riset perlu dilanjutkan']);
        $otherProject = ResearchProject::factory()->create(['title' => 'Riset privat peneliti lain']);
        ResearchRun::create(['project_id' => $project->id, 'status' => 'failed']);
        ResearchRun::create(['project_id' => $otherProject->id, 'status' => 'completed']);

        $this->actingAs($owner)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Riset perlu dilanjutkan')
            ->assertSee(route('projects.show', $project))
            ->assertDontSee('dashboard-activity-heading')
            ->assertDontSee('Aktivitas riset')
            ->assertDontSee('Lihat progres')
            ->assertDontSee('Gagal — dapat dilanjutkan')
            ->assertDontSee('Riset privat peneliti lain')
            ->assertViewMissing('runs')
            ->assertViewMissing('activeCount');
    }

    public function test_all_owned_projects_remain_reachable_through_dashboard_pagination(): void
    {
        $owner = User::factory()->create();
        $older = ResearchProject::factory()->for($owner)->create(['title' => 'Riset lama milik saya', 'updated_at' => now()->subDays(2)]);
        ResearchProject::factory()->count(12)->for($owner)->create();
        $foreign = ResearchProject::factory()->create(['title' => 'Riset privat pengguna lain']);

        $this->actingAs($owner)->get(route('dashboard'))->assertOk()
            ->assertViewHas('projects', fn ($projects) => $projects->total() === 13 && $projects->count() === 12)
            ->assertDontSee($older->title)->assertDontSee($foreign->title);
        $this->get(route('dashboard', ['page' => 2]))->assertOk()
            ->assertSee($older->title)->assertDontSee($foreign->title);
    }
}
