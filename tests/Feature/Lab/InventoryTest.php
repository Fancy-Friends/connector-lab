<?php

namespace Tests\Feature\Lab;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The catalogue lists EXACTLY what the connector index lists.
 *
 * Every expected number is computed from the index snapshot, never typed.
 * "23 providers, 28 kinds" is true today and false the day a provider ships; a
 * test that typed it would fail on the right change and pass on the wrong one.
 *
 * The snapshot is read RAW here, not through the class under test, so the two
 * cannot agree by sharing a bug.
 */
class InventoryTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string,mixed> */
    private function raw(): array
    {
        return json_decode((string) file_get_contents(resource_path('connectors/index.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return list<array<string,mixed>> */
    private function liveItems(): array
    {
        return array_values(array_filter($this->raw()['items'], static fn (array $i): bool => ($i['status'] ?? null) !== 'planned'));
    }

    public function test_the_snapshot_is_the_public_index_and_is_not_empty(): void
    {
        $raw = $this->raw();

        $this->assertIsArray($raw['items'] ?? null, 'the snapshot has no `items` — it is not the public index shape');
        // An empty index makes every count below pass vacuously.
        $this->assertNotEmpty($raw['items'], 'the index is empty');
        $this->assertSame($raw['count'] ?? null, count($raw['items']), 'the index declares a count its items do not match');

        foreach ($raw['items'] as $item) {
            foreach (['kind', 'service', 'serviceTitle', 'status', 'role'] as $key) {
                $this->assertArrayHasKey($key, $item, "an item is missing `{$key}`");
            }
            foreach (['php', 'ui'] as $package) {
                $this->assertNotEmpty($item['packages'][$package]['name'] ?? null, "{$item['kind']} names no {$package} package");
                $this->assertNotEmpty($item['packages'][$package]['version'] ?? null, "{$item['kind']} names no {$package} version");
            }
        }
    }

    public function test_the_catalogue_lists_exactly_the_index_providers_and_kinds(): void
    {
        $live = $this->liveItems();
        $services = array_values(array_unique(array_column($live, 'service')));
        sort($services);
        $kinds = array_column($live, 'kind');
        sort($kinds);

        $response = $this->actingAs(User::factory()->create())->get('/catalogue');

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Catalogue')
            ->where('totals.providers', count($services))
            ->where('totals.kinds', count($live))
            ->has('providers', count($services))
        );

        // WHICH ones, not only how many: the same count with a different set is still wrong.
        $props = $response->viewData('page')['props'];
        $listed = array_column($props['providers'], 'service');
        sort($listed);
        $this->assertSame($services, $listed);

        $listedKinds = array_merge(...array_map(static fn (array $p): array => array_column($p['kinds'], 'kind'), $props['providers']));
        sort($listedKinds);
        $this->assertSame($kinds, $listedKinds);
    }

    public function test_the_catalogue_requires_a_signed_in_user(): void
    {
        $this->get('/catalogue')->assertRedirect('/login');
    }
}
