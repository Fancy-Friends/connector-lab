<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Lab\ConnectorIndex;
use App\Lab\Lanes\LaneRegistry;
use App\Lab\Lanes\PythonEnv;
use App\Lab\Lanes\PythonLane;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;

/**
 * Make every lane runnable: the engines, and the connector packages they execute.
 *
 * This is the command the lanes' own messages send an operator to, so it has to
 * actually get them out — a guard whose remedy does not work costs you the outage
 * twice, and one that teaches you to ignore it is worse than no guard. It
 * finishes by REPORTING each lane's state rather than claiming success, because
 * "the install ran" and "the lane can run" are different facts.
 */
final class SetupLanes extends Command
{
    protected $signature = 'lab:lanes:setup
        {--dry-run : Print what would be done instead of doing it}';

    protected $description = 'Install the Node and Python lane engines and their connector packages';

    public function handle(): int
    {
        $steps = [];

        if (! PythonEnv::hasVenv()) {
            $steps[] = [PythonEnv::systemPython(), '-m', 'venv', PythonEnv::root().'/.venv'];
        }

        // The ENGINE. No connector package depends on it — the engine is suggested,
        // not required, in every language — so nothing else will pull it in.
        //
        // Floored at the version that owns connector discovery: below it the lane
        // finds no kinds and blames the packages for it.
        $pip = [
            PythonEnv::venvPython(), '-m', 'pip', 'install', '--quiet', '--disable-pip-version-check',
            'fancy-flow>='.PythonLane::MINIMUM_ENGINE,
        ];

        foreach (ConnectorIndex::fromSnapshot()->providers() as $provider) {
            $py = $provider['packages']['py'];
            $pip[] = "{$py['name']}=={$py['version']}";
        }

        $steps[] = $pip;

        if ($this->option('dry-run')) {
            foreach ($steps as $step) {
                $this->line('$ '.implode(' ', $step));
            }
            $this->line('$ npm install   # the Node lane runs on what package.json declares');

            return self::SUCCESS;
        }

        foreach ($steps as $step) {
            $this->info('$ '.implode(' ', array_slice($step, 0, 6)).(count($step) > 6 ? ' … ('.(count($step) - 6).' packages)' : ''));
            $result = Process::path(base_path())->timeout(1800)->run($step, fn (string $type, string $out) => $this->output->write($out));

            if ($result->failed()) {
                $this->error("failed (exit {$result->exitCode()}). Nothing after it was run.");

                return self::FAILURE;
            }
        }

        return $this->report();
    }

    /**
     * What each lane can actually do now — the only honest ending for a setup
     * command.
     */
    private function report(): int
    {
        $this->newLine();
        $registry = $this->laravel->make(LaneRegistry::class);
        $unready = 0;

        foreach ($registry->all() as $lane) {
            $why = $lane->unavailable();
            if ($why === null) {
                $this->line("  <fg=green>✓</> {$lane->language()} — {$lane->engine()} ".($lane->engineVersion() ?? '(version unreadable)'));

                continue;
            }
            $unready++;
            $this->line("  <fg=red>✗</> {$lane->language()} — {$why}");
        }

        if ($unready > 0) {
            $this->newLine();
            $this->warn("{$unready} lane(s) still cannot run. Nothing is compared on those.");

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('Every lane can run. `php artisan test --filter=ParityTest` compares them.');

        return self::SUCCESS;
    }
}
