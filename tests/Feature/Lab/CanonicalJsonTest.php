<?php

namespace Tests\Feature\Lab;

use App\Lab\Lanes\PhpLane;
use App\Models\LaneRun;
use Illuminate\Support\Facades\Process;
use ParticleAcademy\Conformance\Conformance;
use Tests\TestCase;

/**
 * The canonical JSON the run identity is derived from, pinned to the definition
 * the conformance case carries at `input.runIdentity.canonicalJson`.
 *
 * "Canonical" alone is not a specification. Every runtime believes its own
 * encoder is canonical, and this lab's was self-consistent for weeks while
 * disagreeing with Node on the same document: a LIST was being emitted with
 * its indices as keys (`["0":{…},"1":{…}]`), which no other encoder produces.
 * A digest that only ever met itself cannot notice that. So the last two tests
 * are the cross-runtime comparison — Node asked live, from the raw case file,
 * and the literal the case pins (`input.runIdentity.value`, derived
 * independently in three runtimes when it was landed) that both must reach.
 * The literal is READ from the case, never copied here: a second copy would
 * agree with the first right up until one of them moved.
 */
class CanonicalJsonTest extends TestCase
{
    public const CASE_ID = '0001-stripe-customer-fake';

    public function test_a_list_carries_no_keys(): void
    {
        $this->assertDigestOf('{"graph":{"edges":[{"id":"e"}],"nodes":[]}}', ['graph' => ['edges' => [['id' => 'e']], 'nodes' => []]]);
    }

    public function test_keys_are_sorted_by_code_point_at_every_depth_and_array_order_is_kept(): void
    {
        // "10" sorts before "9" by code point, which is NOT what PHP's default
        // ksort does with numeric-looking keys — and PHP has already turned
        // those two into integers by the time they are sorted.
        $this->assertDigestOf('{"a":{"10":2,"9":1},"b":[3,1,2]}', ['b' => [3, 1, 2], 'a' => ['9' => 1, '10' => 2]]);
    }

    public function test_slashes_and_unicode_are_not_escaped(): void
    {
        $this->assertDigestOf('{"u":"é/ü"}', ['u' => 'é/ü']);
    }

    public function test_numbers_keep_their_type(): void
    {
        $this->assertDigestOf('{"f":1.5,"n":1,"t":true,"z":null}', ['n' => 1, 'f' => 1.5, 't' => true, 'z' => null]);
    }

    public function test_the_php_lane_derives_the_identity_the_case_pins(): void
    {
        $case = $this->theCase();

        $this->assertSame($this->pinned($case), PhpLane::runIdentityFor($case['input']['schema']));
    }

    public function test_the_node_lane_derives_the_same_identity_from_the_raw_case_file(): void
    {
        // The RAW file, not PHP's decoding of it: two of the case graph's nodes
        // have `config: {}`, and PHP has turned both into `[]` before any PHP
        // code can look. Node reads the `{}` and must still land on the same
        // key, which is what the empty-container rule is for.
        $table = Conformance::root().'/suites/flow/connector-runs/cases.json';
        $result = Process::path(base_path())
            ->input((string) file_get_contents($table))
            ->run(['node', 'lanes/node/identity.mjs', '--id', self::CASE_ID]);

        $this->assertTrue($result->successful(), $result->errorOutput());
        $this->assertSame($this->pinned($this->theCase()), trim($result->output()));
    }

    /** @return array<string,mixed> */
    private function theCase(): array
    {
        $case = Conformance::cases('flow/connector-runs')[0];
        $this->assertSame(self::CASE_ID, $case['id']);

        return $case;
    }

    /** @param array<string,mixed> $case */
    private function pinned(array $case): string
    {
        $value = (string) ($case['input']['runIdentity']['value'] ?? '');
        $this->assertMatchesRegularExpression('/^lab[0-9a-f]{8}$/', $value, 'the case pins no run identity — the comparison would be against nothing');

        return $value;
    }

    /** @param array<string,mixed> $document */
    private function assertDigestOf(string $canonical, array $document): void
    {
        $this->assertSame(hash('sha256', $canonical), LaneRun::digestOf($document), "expected the digest of {$canonical}");
    }
}
