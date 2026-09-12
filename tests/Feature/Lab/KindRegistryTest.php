<?php

namespace Tests\Feature\Lab;

use App\Console\Commands\WriteKindRegistry;
use App\Lab\ConnectorIndex;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * The browser's kind registry is GENERATED from the index, and stale fails here.
 *
 * The editor has to import each `-ui` package statically for the bundler to see
 * it, so the alternative is 23 hand-written imports — a second list of providers
 * that drifts from the index the day one ships, and drifts invisibly, because a
 * missing import means a kind simply is not in the palette.
 */
class KindRegistryTest extends TestCase
{
    public function test_the_generated_file_is_current(): void
    {
        $this->assertSame(
            0,
            Artisan::call('lab:kinds:write', ['--check' => true]),
            'resources/js/lib/connector-kinds.generated.ts is stale — run `php artisan lab:kinds:write`',
        );
    }

    public function test_it_imports_every_ui_package_the_index_names(): void
    {
        $generated = (string) file_get_contents(base_path(WriteKindRegistry::PATH));

        $seen = 0;
        foreach (ConnectorIndex::fromSnapshot()->providers() as $provider) {
            $this->assertStringContainsString(
                "from '{$provider['packages']['ui']['name']}'",
                $generated,
                "{$provider['packages']['ui']['name']} is not imported — its kinds are absent from the palette",
            );
            $seen++;
        }

        $this->assertGreaterThan(0, $seen);
    }

    public function test_it_spreads_as_many_lists_as_it_imports(): void
    {
        // An import with no spread compiles, registers nothing, and leaves the
        // provider missing from the palette with no error anywhere.
        $generated = (string) file_get_contents(base_path(WriteKindRegistry::PATH));

        $this->assertSame(
            substr_count($generated, 'import {'),
            substr_count($generated, '    ...'),
            'a package is imported but never spread into CONNECTOR_KINDS',
        );
    }

    public function test_the_check_fails_when_the_file_is_stale(): void
    {
        // The bad direction, run after the good one. A --check that cannot fail is
        // the whole defect this guard exists to prevent, one level up.
        $path = base_path(WriteKindRegistry::PATH);
        $original = (string) file_get_contents($path);

        try {
            file_put_contents($path, "// tampered\n");
            $this->assertSame(1, Artisan::call('lab:kinds:write', ['--check' => true]));
        } finally {
            file_put_contents($path, $original);
        }

        // The restore is VERIFIED, not assumed: a leftover mutation is
        // indistinguishable from a real change to whoever reads the tree next.
        $this->assertSame($original, (string) file_get_contents($path));
    }

    public function test_an_alias_is_a_legal_identifier(): void
    {
        // The first version built the alias by replacing dashes BEFORE stripping
        // the scope, so `@particle-academy/` became `@particle_academy/`, the scope
        // pattern never matched, and every alias was `@particle_academy/stripe_ui`
        // — which is not an identifier, so the generated file could not parse.
        $generated = (string) file_get_contents(base_path(WriteKindRegistry::PATH));

        preg_match_all('/ as ([^ ]+) \}/', $generated, $matches);

        $this->assertNotEmpty($matches[1]);
        foreach ($matches[1] as $alias) {
            $this->assertMatchesRegularExpression('/^[A-Za-z_][A-Za-z0-9_]*$/', $alias, "{$alias} is not a legal identifier");
        }
    }
}
