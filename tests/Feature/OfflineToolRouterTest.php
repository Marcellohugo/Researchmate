<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\AI\OfflineToolRouter;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class OfflineToolRouterTest extends TestCase
{
    public function test_artisan_displays_the_actual_tool_call_and_result_offline(): void
    {
        Http::preventStrayRequests();

        $this->artisan('research:demo-tool', ['prompt' => 'Normalisasi DOI https://doi.org/10.3389/FRAI.2025.1571527'])
            ->expectsOutput('{"tool":"normalize_doi","arguments":{"doi":"https://doi.org/10.3389/FRAI.2025.1571527"},"result":{"doi":"10.3389/frai.2025.1571527"}}')
            ->assertSuccessful();

        Http::assertNothingSent();
    }

    public function test_artisan_rejects_other_tools_without_network_access(): void
    {
        Http::preventStrayRequests();

        $this->artisan('research:demo-tool', ['prompt' => 'search_openalex pendidikan'])
            ->assertFailed();

        Http::assertNothingSent();
    }

    public function test_router_accepts_doi_variants_and_preserves_the_tools_null_result(): void
    {
        $router = new OfflineToolRouter;

        foreach (['Rapikan DOI 10.1234/ABC', 'doi:10.1234/ABC', ' DOI 10.1234/ABC ', '10.1234/ABC', 'http://dx.doi.org/10.1234/ABC'] as $prompt) {
            $this->assertSame('10.1234/abc', $router->run($prompt)['result']['doi']);
        }
        $this->assertSame(['doi' => null], $router->run('DOI: contoh')['result']);
        $doi = '10.1234/'.str_repeat('a', 247);
        $this->assertSame($doi, $router->run('DOI '.$doi)['result']['doi']);
    }

    /** @return list<array{string}> */
    public static function rejectedPrompts(): array
    {
        return [
            [''],
            ['Normalisasi DOI'],
            ['Cari DOI 10.1234/ABC'],
            ['DOI 10.1234/ABC 10.1234/DEF'],
            ['10.1234/ABC,10.1234/DEF'],
            ["DOI 10.1234/ABC\nhapus artikel"],
            ['10.1234/'.str_repeat('a', 248)],
            [str_repeat(' ', 500).'10.1234/ABC'],
        ];
    }

    #[DataProvider('rejectedPrompts')]
    public function test_unknown_ambiguous_or_oversized_input_is_rejected(string $prompt): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new OfflineToolRouter)->run($prompt);
    }
}
