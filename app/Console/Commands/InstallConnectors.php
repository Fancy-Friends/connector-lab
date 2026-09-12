<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Lab\ConnectorIndex;
use App\Lab\Lanes\PythonEnv;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;

/**
 * Install all FOUR packages of every connector, at EXACTLY the version the index
 * names.
 *
 * One per lane, and the lab needs every one: `-ui` draws the node in the editor,
 * `-php` runs it on this host, `-js` runs it on the Node lane, `fancy-<slug>` on
 * the Python lane. Pinned exactly, because a range would let the next install
 * drift off the index and the lab would be dogfooding a version nobody named.
 *
 * This installed only `-ui` and `-php` while the lab had one lane, which gave a
 * lab that could DRAW three lanes and run one. The two that could not run
 * reported themselves as skips, and a skip is how "nobody checked" comes to read
 * as "checked, fine".
 *
 * The list is DERIVED from the index snapshot — a provider that ships is
 * installed the next time this runs, with no edit to the lab.
 */
final class InstallConnectors extends Command
{
    protected $signature = 'lab:install
        {--dry-run : Print the commands instead of running them}
        {--latest : Pin to the newest PUBLISHED version instead of the one the index names}';

    protected $description = 'Pin every connector package to the version the index snapshot names';

    public function handle(): int
    {
        $composer = ['composer', 'require', '--no-interaction', '--no-progress', '--update-with-dependencies'];
        // `-ui` before `-js`: the js package peer-depends on its ui twin at a
        // minor range. npm resolves one install in any order, but the command is
        // read by people, and the order it prints is where the rule is taught.
        $npm = ['npm', 'install', '--save-exact', '--ignore-scripts'];
        $pip = [$this->python(), '-m', 'pip', 'install', '--quiet', '--disable-pip-version-check'];

        foreach (ConnectorIndex::fromSnapshot()->providers() as $provider) {
            $php = $provider['packages']['php'];
            $composer[] = "{$php['name']}:".($this->option('latest') ? $this->newestOnPackagist($php['name'], $php['version']) : $php['version']);

            foreach (['ui', 'js'] as $slot) {
                $npmPackage = $provider['packages'][$slot];
                $npm[] = "{$npmPackage['name']}@".($this->option('latest') ? $this->newestOnNpm($npmPackage['name'], $npmPackage['version']) : $npmPackage['version']);
            }

            $py = $provider['packages']['py'];
            $pip[] = "{$py['name']}==".($this->option('latest') ? $this->newestOnPypi($py['name'], $py['version']) : $py['version']);
        }

        if ($this->option('dry-run')) {
            $this->line(implode(' ', $composer));
            $this->line(implode(' ', $npm));
            $this->line(implode(' ', $pip));

            return self::SUCCESS;
        }

        foreach ([$composer, $npm, $pip] as $command) {
            $this->info('$ '.implode(' ', array_slice($command, 0, 3)).' … ('.(count($command) - 4).' packages)');
            $result = Process::path(base_path())->timeout(1800)->run($command, fn (string $type, string $out) => $this->output->write($out));

            if ($result->failed()) {
                $this->error("{$command[0]} failed (exit {$result->exitCode()}). Nothing after it was run.");

                return self::FAILURE;
            }
        }

        $this->info('Done. `php artisan test --filter=CurrentTest` confirms the lab is not behind the index.');

        return self::SUCCESS;
    }

    /**
     * The newest stable release on Packagist, or the index's version if the
     * registry cannot say.
     *
     * `--latest` exists because the PUBLIC index went stale: it named versions
     * from before the flow executors shipped, and a lab pinned to those cannot
     * run a node. The lab may lead the index; it may never lag it.
     */
    private function newestOnPackagist(string $name, string $fallback): string
    {
        $body = @file_get_contents("https://repo.packagist.org/p2/{$name}.json");
        $versions = $body === false ? [] : array_column(json_decode($body, true)['packages'][$name] ?? [], 'version');

        return $this->newest(array_map(static fn (string $v): string => ltrim($v, 'vV'), $versions), $fallback, $name);
    }

    /**
     * The Python lane's interpreter — its venv's, so 23 `fancy-<slug>` packages
     * do not land in whatever Python this machine has on PATH.
     */
    private function python(): string
    {
        return PythonEnv::python();
    }

    /** The newest stable release on PyPI, or the index's version if it cannot say. */
    private function newestOnPypi(string $name, string $fallback): string
    {
        // The VERSIONED endpoint is not what is wanted here — this asks "what is
        // newest", which only the project document answers.
        $body = @file_get_contents("https://pypi.org/pypi/{$name}/json");
        $latest = $body === false ? null : (json_decode($body, true)['info']['version'] ?? null);

        return $this->newest($latest === null ? [] : [(string) $latest], $fallback, $name);
    }

    /** The newest stable release on npm, or the index's version if it cannot say. */
    private function newestOnNpm(string $name, string $fallback): string
    {
        $body = @file_get_contents('https://registry.npmjs.org/'.str_replace('/', '%2F', $name));
        $latest = $body === false ? null : (json_decode($body, true)['dist-tags']['latest'] ?? null);

        return $this->newest($latest === null ? [] : [$latest], $fallback, $name);
    }

    /** @param list<string> $versions */
    private function newest(array $versions, string $fallback, string $name): string
    {
        $stable = array_values(array_filter($versions, static fn (string $v): bool => (bool) preg_match('/^\d+\.\d+\.\d+$/', $v)));
        if ($stable === []) {
            $this->warn("{$name}: no published version could be read; falling back to the index's {$fallback}");

            return $fallback;
        }
        usort($stable, static fn (string $a, string $b): int => version_compare($a, $b));

        return end($stable);
    }
}
