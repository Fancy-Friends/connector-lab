<?php

namespace Tests\Feature\Lab;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * `lab:index:pull` refreshes the snapshot from the PUBLIC index — what a host reads.
 *
 * The one networked step, deliberately outside the test suite: every other
 * test reads the committed snapshot, so the suite is deterministic and CI
 * needs nothing. The pull refuses anything it cannot vouch for and leaves the
 * snapshot alone, because a half-written index is worse than a stale one.
 */
class PullIndexTest extends TestCase
{
    private string $to;

    protected function setUp(): void
    {
        parent::setUp();
        $this->to = storage_path('framework/testing/index-'.uniqid().'.json');
    }

    protected function tearDown(): void
    {
        File::delete($this->to);
        parent::tearDown();
    }

    /** @return array<string,mixed> */
    private function index(int $count = 1): array
    {
        $item = [
            'kind' => '@scope/svc_thing', 'service' => 'svc', 'serviceTitle' => 'Svc', 'status' => 'alpha', 'role' => 'action',
            // All four, because the lab has four lanes and each needs its own
            // package. An index naming fewer is refused at the pull.
            'packages' => [
                'ui' => ['name' => '@scope/svc-ui', 'version' => '1.2.3'],
                'js' => ['name' => '@scope/svc-js', 'version' => '1.2.3'],
                'php' => ['name' => 'scope/svc-php', 'version' => '1.2.3'],
                'py' => ['name' => 'fancy-svc', 'version' => '1.2.3'],
            ],
        ];

        return ['count' => $count, 'items' => [$item]];
    }

    public function test_pull_writes_the_public_index_to_the_snapshot(): void
    {
        Http::fake(['*' => Http::response($this->index())]);

        $this->artisan('lab:index:pull', ['--to' => $this->to])->assertExitCode(0);

        $this->assertSame($this->index(), json_decode((string) file_get_contents($this->to), true));
    }

    public function test_pull_refuses_an_index_whose_count_disagrees_and_leaves_the_snapshot_alone(): void
    {
        File::put($this->to, '{"previous":true}');
        Http::fake(['*' => Http::response($this->index(count: 2))]);

        $this->artisan('lab:index:pull', ['--to' => $this->to])
            ->expectsOutputToContain('count')
            ->assertExitCode(1);

        $this->assertSame('{"previous":true}', file_get_contents($this->to));
    }

    public function test_pull_refuses_a_failed_fetch_rather_than_writing_nothing(): void
    {
        File::put($this->to, '{"previous":true}');
        Http::fake(['*' => Http::response('unavailable', 503)]);

        $this->artisan('lab:index:pull', ['--to' => $this->to])
            ->expectsOutputToContain('503')
            ->assertExitCode(1);

        $this->assertSame('{"previous":true}', file_get_contents($this->to));
    }
}
