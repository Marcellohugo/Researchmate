<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\OfflineToolDemo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class OfflineToolDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_is_only_available_after_login(): void
    {
        $this->get('/demo/alat')->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create())->get(route('demo.tool'))
            ->assertOk()
            ->assertSeeLivewire(OfflineToolDemo::class)
            ->assertSee('Uji normalisasi DOI')
            ->assertSee('tanpa memanggil LLM');
    }

    public function test_example_displays_real_tool_arguments_and_output_without_external_requests_or_research_writes(): void
    {
        Http::fake();

        Livewire::actingAs(User::factory()->create())->test(OfflineToolDemo::class)
            ->assertSet('execution', null)
            ->call('run')
            ->assertHasNoErrors()
            ->assertSee('normalize_doi')
            ->assertSee('{"doi":"https://doi.org/10.3389/FRAI.2025.1571527"}')
            ->assertSee('{"doi":"10.3389/frai.2025.1571527"}');

        Http::assertNothingSent();
        $this->assertDatabaseCount('papers', 0);
        $this->assertDatabaseCount('tool_execution_logs', 0);
    }

    public function test_unsupported_prompt_clears_previous_result_and_malformed_doi_shows_null(): void
    {
        Livewire::actingAs(User::factory()->create())->test(OfflineToolDemo::class)
            ->call('run')
            ->set('prompt', 'Cari artikel di OpenAlex')
            ->call('run')
            ->assertHasErrors('prompt')
            ->assertSet('execution', null)
            ->assertSee('Alat tidak dijalankan')
            ->assertDontSee('10.3389/frai.2025.1571527')
            ->set('prompt', 'DOI: contoh')
            ->call('run')
            ->assertHasNoErrors()
            ->assertSee('Format DOI tidak valid')
            ->assertSee('{"doi":null}')
            ->call('restoreExample')
            ->assertSet('execution', null)
            ->assertSet('prompt', 'Normalisasi DOI https://doi.org/10.3389/FRAI.2025.1571527');
    }
}
