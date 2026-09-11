<?php

namespace Tests\Feature\Lab;

use App\Lab\ConnectorIndex;
use App\Lab\RiggingDocs;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The lab's own shell: one dashboard, one navigation, no login wall.
 *
 * The owner (2026-09-11): "we don't need to worry about auth for this, but do
 * give me a clean dashboard with consistent navigation and access to all
 * features and documentation." The lab is private and served only on this
 * machine through Genie, so every lab page opens without signing in, and none
 * of the starter kit's placeholder pages stand between the owner and the lab.
 */
class LabShellTest extends TestCase
{
    public function test_the_root_goes_straight_to_the_lab_dashboard(): void
    {
        $this->get('/')->assertRedirect('/dashboard');
    }

    public function test_every_lab_page_opens_without_signing_in(): void
    {
        $service = array_key_first(ConnectorIndex::fromSnapshot()->providers());
        $rigging = RiggingDocs::index()['documents'][0]['name'];

        foreach (['/dashboard', '/catalogue', '/docs', "/docs/connectors/{$service}", "/docs/rigging/{$rigging}"] as $path) {
            $this->get($path)->assertOk();
        }
    }

    public function test_the_dashboard_summarises_the_lab_from_the_index_and_the_lockfiles(): void
    {
        $index = ConnectorIndex::fromSnapshot();

        $this->get('/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('totals.providers', count($index->providers()))
            ->where('totals.kinds', count($index->items))
            ->where('docs.connectors', count($index->providers()))
            ->where('docs.rigging', count(RiggingDocs::index()['documents']))
            ->has('features')
        );
    }

    public function test_nothing_the_dashboard_links_to_is_dead(): void
    {
        // "Access to all features and documentation" is only true if every link
        // resolves; a dashboard card pointing at a 404 is worse than no card.
        $props = $this->get('/dashboard')->viewData('page')['props'];

        $hrefs = [
            ...array_column($props['features'], 'href'),
            ...array_column($props['rigging'], 'href'),
        ];
        $this->assertContains('/catalogue', $hrefs);
        $this->assertContains('/docs', $hrefs);

        foreach ($hrefs as $href) {
            $this->get($href)->assertOk();
        }
    }

    public function test_every_lab_page_uses_the_one_layout_and_its_navigation(): void
    {
        // Consistent navigation means one NAV, in one layout, on every page. The
        // kit's auth and settings pages are not the lab's and are not checked.
        $pages = glob(resource_path('js/Pages/{Dashboard,Catalogue}.tsx'), GLOB_BRACE) ?: [];
        $pages = [...$pages, ...(glob(resource_path('js/Pages/docs/*.tsx')) ?: [])];
        $this->assertNotEmpty($pages);

        foreach ($pages as $page) {
            $this->assertStringContainsString("from '@/layouts/AppLayout'", (string) file_get_contents($page), basename($page).' does not use AppLayout');
        }

        $layout = (string) file_get_contents(resource_path('js/layouts/AppLayout.tsx'));
        foreach (['/dashboard', '/catalogue', '/docs'] as $href) {
            $this->assertStringContainsString("href: '{$href}'", $layout, "the navigation has no {$href}");
        }
        // The starter kit's leftovers, gone from the lab's shell.
        $this->assertStringNotContainsString("'/settings/profile'", $layout, 'the nav still offers the kit settings');
        $this->assertStringNotContainsString("router.post('/logout')", $layout, 'the nav still offers Sign out');
    }
}
