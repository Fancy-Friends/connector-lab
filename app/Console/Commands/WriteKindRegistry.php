<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Lab\ConnectorIndex;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;

/**
 * Write the browser's kind registry from the index — never by hand.
 *
 * The editor has to import each `-ui` package statically for the bundler to see
 * it, and 23 hand-written imports is a second list of providers that drifts from
 * `package.json` the day one ships. So it is GENERATED, and `--check` fails when
 * it is stale — the same arrangement the envelope uses for `project.json.repos`,
 * for the same reason.
 *
 * Only the `-ui` packages. They hold the authoring surface — the kind, its config
 * schema, how it draws — and carry no executor, because the editor is React on
 * every host while the execution happens in whichever language the host is
 * written in.
 */
final class WriteKindRegistry extends Command
{
    protected $signature = 'lab:kinds:write {--check : Exit 1 if the file is stale instead of writing it}';

    protected $description = 'Generate the browser kind registry from the connector index';

    public const PATH = 'resources/js/lib/connector-kinds.generated.ts';

    /**
     * The same kinds' CONFIG SCHEMAS, as JSON the PHP side can read.
     *
     * The PHP kind is runtime-only by decision — executor and ports, no
     * `configSchema` — so nothing in PHP can answer "what does this node REQUIRE
     * configured". The Overseer needs that answer: without it it proposed graphs
     * carrying only `mode: fake`, every one of which imported cleanly and then
     * failed at run time on a missing required field.
     *
     * Generated from the SAME list as the TS registry, in the same command, so the
     * two cannot drift into describing different sets of kinds.
     */
    public const SCHEMA_PATH = 'resources/connectors/kind-schemas.json';

    private const DUMPER = 'lanes/node/dump-kind-schemas.mjs';

    public function handle(): int
    {
        $wanted = self::render(ConnectorIndex::fromSnapshot());
        $path = base_path(self::PATH);
        $current = is_file($path) ? (string) file_get_contents($path) : null;

        if ($this->option('check')) {
            $stale = [];
            if ($current !== $wanted) {
                $stale[] = self::PATH;
            }
            if (! is_file(base_path(self::SCHEMA_PATH))) {
                $stale[] = self::SCHEMA_PATH.' (missing)';
            }

            if ($stale === []) {
                $this->info('both generated files are current.');

                return self::SUCCESS;
            }

            $this->error(implode(', ', $stale).' is STALE. Run `php artisan lab:kinds:write`.');

            return self::FAILURE;
        }

        if ($current !== $wanted) {
            @mkdir(dirname($path), 0o777, true);
            file_put_contents($path, $wanted);
            $this->info('Wrote '.self::PATH.'.');
        } else {
            $this->info(self::PATH.' was already current.');
        }

        return $this->writeSchemas();
    }

    /**
     * Ask node for the config schemas and store them.
     *
     * Through the TS registry rather than by reading 23 packages here: that file is
     * already the one list of installed `-ui` packages, so the schemas describe
     * exactly the kinds the editor offers.
     */
    private function writeSchemas(): int
    {
        $result = Process::path(base_path())->timeout(300)->run(['npx', 'tsx', self::DUMPER]);

        if ($result->failed()) {
            $this->error('the schema dumper failed (exit '.$result->exitCode().'): '.trim($result->errorOutput()));

            return self::FAILURE;
        }

        $decoded = json_decode(trim($result->output()), true);

        if (! is_array($decoded) || $decoded === []) {
            $this->error('the schema dumper produced no usable JSON — nothing was written.');

            return self::FAILURE;
        }

        $path = base_path(self::SCHEMA_PATH);
        @mkdir(dirname($path), 0o777, true);
        file_put_contents($path, json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
        $this->info('Wrote '.self::SCHEMA_PATH.' ('.count($decoded).' kinds).');

        return self::SUCCESS;
    }

    /** The file's exact contents for a given index — the single source of the answer. */
    public static function render(ConnectorIndex $index): string
    {
        $packages = [];
        foreach ($index->items as $item) {
            $name = $item['packages']['ui']['name'];
            $packages[$name] = $item['service'];
        }
        ksort($packages);

        $imports = [];
        $spreads = [];
        foreach ($packages as $package => $service) {
            // The SCOPE comes off first. Replacing dashes first turns
            // `@particle-academy/` into `@particle_academy/`, which the scope
            // pattern then never matches — and the alias it produced was not a
            // legal identifier, so the generated file could not parse.
            $alias = str_replace('-', '_', str_replace('@particle-academy/', '', $package));
            $constant = strtoupper(str_replace('-', '_', $service)).'_KINDS';
            $imports[] = "import { {$constant} as {$alias} } from '{$package}';";
            $spreads[] = "    ...{$alias},";
        }

        return implode("\n", [
            '/*',
            ' * GENERATED by `php artisan lab:kinds:write` — do not edit.',
            ' *',
            ' * Every installed connector\'s node kinds, for the editor. Derived from the',
            ' * index snapshot, so a provider that ships is in the palette the next time this',
            ' * runs; `lab:kinds:write --check` fails the suite when the file is stale.',
            ' *',
            ' * The -ui packages only. They carry the authoring surface and no executor: the',
            ' * editor is React on every host, and the execution happens in whichever',
            ' * language the host is written in.',
            ' */',
            "import type { NodeKindDefinition } from '@particle-academy/fancy-flow/engine';",
            ...$imports,
            '',
            'export const CONNECTOR_KINDS: NodeKindDefinition[] = [',
            ...$spreads,
            '];',
            '',
        ]);
    }
}
