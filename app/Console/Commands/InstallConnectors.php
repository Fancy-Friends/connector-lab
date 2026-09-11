<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Lab\ConnectorIndex;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;

/**
 * Install every connector package at EXACTLY the version the index names.
 *
 * Both halves of each provider: the -php package runs its nodes on this host,
 * the -ui package draws them in the editor. Pinned exactly, because a range
 * would let the next install drift off the index and the lab would be
 * dogfooding a version nobody named.
 *
 * The list is DERIVED from the index snapshot — a provider that ships is
 * installed the next time this runs, with no edit to the lab.
 */
final class InstallConnectors extends Command
{
    protected $signature = 'lab:install {--dry-run : Print the two commands instead of running them}';

    protected $description = 'Pin every connector package to the version the index snapshot names';

    public function handle(): int
    {
        $composer = ['composer', 'require', '--no-interaction', '--no-progress', '--update-with-dependencies'];
        $npm = ['npm', 'install', '--save-exact', '--ignore-scripts'];

        foreach (ConnectorIndex::fromSnapshot()->providers() as $provider) {
            $composer[] = "{$provider['packages']['php']['name']}:{$provider['packages']['php']['version']}";
            $npm[] = "{$provider['packages']['ui']['name']}@{$provider['packages']['ui']['version']}";
        }

        if ($this->option('dry-run')) {
            $this->line(implode(' ', $composer));
            $this->line(implode(' ', $npm));

            return self::SUCCESS;
        }

        foreach ([$composer, $npm] as $command) {
            $this->info('$ '.implode(' ', array_slice($command, 0, 3)).' … ('.(count($command) - 4).' packages)');
            $result = Process::path(base_path())->timeout(1800)->run($command, fn (string $type, string $out) => $this->output->write($out));

            if ($result->failed()) {
                $this->error("{$command[0]} failed (exit {$result->exitCode()}). Nothing after it was run.");

                return self::FAILURE;
            }
        }

        $this->info('Done. `php artisan test --filter=CurrentTest` confirms the lab matches the index.');

        return self::SUCCESS;
    }
}
