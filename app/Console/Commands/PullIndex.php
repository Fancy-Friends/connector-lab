<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Lab\ConnectorIndex;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Refresh the snapshot from the PUBLIC connector index — what a host reads.
 *
 * The one networked step. It refuses anything it cannot vouch for and leaves
 * the snapshot alone: a failed fetch is "I could not tell", never an empty
 * index, and a half-written file is worse than a stale one.
 */
final class PullIndex extends Command
{
    protected $signature = 'lab:index:pull
        {--url= : Fetch from here instead of config(\'lab.index_url\')}
        {--to= : Write here instead of the committed snapshot}';

    protected $description = 'Refresh resources/connectors/index.json from the public connector index';

    public function handle(): int
    {
        $url = (string) ($this->option('url') ?: config('lab.index_url'));
        $to = (string) ($this->option('to') ?: ConnectorIndex::snapshotPath());

        try {
            $response = Http::timeout(30)->acceptJson()->get($url);
        } catch (ConnectionException $e) {
            $this->error("could not reach {$url}: {$e->getMessage()} — the snapshot was NOT changed.");

            return self::FAILURE;
        }

        if (! $response->successful()) {
            $this->error("{$url} answered {$response->status()} — the snapshot was NOT changed.");

            return self::FAILURE;
        }

        $index = $response->json();
        $problems = ConnectorIndex::problems($index);

        if ($problems !== []) {
            $this->error("refusing the index from {$url}: ".implode('; ', $problems).' — the snapshot was NOT changed.');

            return self::FAILURE;
        }

        // Written beside the target and renamed over it, so a crash mid-write
        // cannot leave a truncated index for the next reader.
        $dir = dirname($to);
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $tmp = $to.'.tmp';
        file_put_contents($tmp, json_encode($index, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
        rename($tmp, $to);

        $providers = count(array_unique(array_column($index['items'], 'service')));
        $this->info("{$to}: {$index['count']} kinds across {$providers} providers, from {$url}");

        return self::SUCCESS;
    }
}
