<?php

namespace Tests\Feature\Lab;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The Docs Library: every document the lab shows, rendered IN the lab.
 *
 * The owner (2026-09-11): "fancy has the components to render these documents,
 * use them. That is part of the lab's purpose, to make sure those work well."
 * So nothing here sends a reader to a download or a raw file: connector docs
 * and Weaver's rigging docs both render through react-fancy's ContentRenderer.
 *
 * Connector docs come from the INSTALLED package (D3: they live in the
 * connector repos and ship with them), never from a copy kept in the lab.
 */
class DocsTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<array<string,mixed>> the non-planned index items, read raw */
    private function items(): array
    {
        $raw = json_decode((string) file_get_contents(resource_path('connectors/index.json')), true, flags: JSON_THROW_ON_ERROR);

        return array_values(array_filter($raw['items'], static fn (array $i): bool => $i['status'] !== 'planned'));
    }

    /** @return array<string,string> service => php package name */
    private function phpPackages(): array
    {
        $out = [];
        foreach ($this->items() as $item) {
            $out[$item['service']] = $item['packages']['php']['name'];
        }
        ksort($out);

        return $out;
    }

    public function test_the_library_lists_every_connector_the_index_lists(): void
    {
        $services = array_keys($this->phpPackages());

        $response = $this->actingAs(User::factory()->create())->get('/docs');

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('docs/Index')
            ->has('connectors', count($services))
        );

        $listed = array_column($response->viewData('page')['props']['connectors'], 'service');
        sort($listed);
        $this->assertSame($services, $listed);
    }

    public function test_every_connector_page_renders_the_readme_its_installed_package_ships(): void
    {
        $user = User::factory()->create();
        $checked = 0;

        foreach ($this->phpPackages() as $service => $package) {
            $file = base_path("vendor/{$package}/README.md");
            $this->assertFileExists($file, "{$package} is installed without a README");

            $props = $this->actingAs($user)->get("/docs/connectors/{$service}")
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component('docs/Show'))
                ->viewData('page')['props'];

            // Byte for byte: the reader sees what shipped, not a lab edit of it.
            $this->assertSame(file_get_contents($file), $props['markdown'], "{$service}: the page is not the installed README");
            $this->assertStringContainsString($package, $props['source'], "{$service}: the page does not say which package it came from");
            $checked++;
        }

        $this->assertGreaterThan(0, $checked);
    }

    public function test_an_unknown_connector_is_a_404(): void
    {
        $this->actingAs(User::factory()->create())->get('/docs/connectors/not-a-connector')->assertNotFound();
    }

    public function test_the_rigging_docs_weaver_exported_are_listed_and_rendered(): void
    {
        $index = json_decode((string) file_get_contents(resource_path('docs/rigging/index.json')), true, flags: JSON_THROW_ON_ERROR);
        $this->assertNotEmpty($index['documents'] ?? [], 'no rigging docs exported — run `npm run lab:docs` in weaver.agi');

        $user = User::factory()->create();
        $listed = array_column($this->actingAs($user)->get('/docs')->viewData('page')['props']['rigging'], 'name');
        $this->assertSame(array_column($index['documents'], 'name'), $listed);

        foreach ($index['documents'] as $document) {
            $props = $this->actingAs($user)->get("/docs/rigging/{$document['name']}")
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component('docs/Show'))
                ->viewData('page')['props'];

            $this->assertSame(file_get_contents(resource_path("docs/rigging/{$document['name']}.md")), $props['markdown']);
            $this->assertStringContainsString('weaver.agi', $props['source']);
        }
    }

    public function test_a_rigging_path_cannot_leave_its_directory(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/docs/rigging/..%2F..%2F.env')->assertNotFound();
        $this->actingAs($user)->get('/docs/rigging/not-exported')->assertNotFound();
    }

    public function test_documents_render_through_react_fancys_content_renderer(): void
    {
        // Proving Fancy's renderer on real documents is the point; a hand-rolled
        // markdown step would prove nothing about it.
        $page = (string) file_get_contents(resource_path('js/Pages/docs/Show.tsx'));

        $this->assertMatchesRegularExpression('/import \{[^}]*\bContentRenderer\b[^}]*\} from .@particle-academy\/react-fancy./', $page);
        $this->assertStringContainsString('<ContentRenderer', $page);
    }
}
