<?php

namespace Tests\Feature\Lab;

use App\Lab\Parity\ParitySuite;
use Tests\TestCase;

/**
 * The goldens themselves, checked before any lane is asked to satisfy one.
 *
 * A golden is the only assertion in this lab that does not come from a runtime,
 * so everything downstream rests on it — and an expectation that cannot fail is
 * worse than none: three engines matching a vacuous golden reads as parity.
 *
 * So the suite is verified in both directions. The good case first, per the
 * house rule: a real outcome satisfies its golden. Then a MUTATED outcome — one
 * wrong field — must be refused, and the failure must NAME the path, because a
 * parity failure that does not say which value moved sends somebody to read
 * three engines instead of one field.
 */
class GoldenTest extends TestCase
{
    public function test_every_parity_graph_has_a_golden(): void
    {
        // A graph and its golden are ONE conformance case now, so the other
        // direction — a golden naming a graph that is not there — cannot occur.
        $suite = ParitySuite::load();

        $this->assertNotEmpty($suite->graphs(), 'no parity graphs — the lanes would agree about nothing');

        foreach ($suite->graphs() as $graph) {
            $this->assertNotNull($graph->golden, "{$graph->name} has no golden expectation");
        }
    }

    public function test_a_golden_asserts_something(): void
    {
        // A golden with no `equals` and no `matches` passes every outcome, which
        // is how a parity suite reports green having compared nothing.
        foreach (ParitySuite::load()->graphs() as $graph) {
            $this->assertGreaterThan(
                0,
                count($graph->golden->equals) + count($graph->golden->matches),
                "{$graph->name}'s golden asserts nothing",
            );
            $this->assertNotSame('', trim($graph->golden->why), "{$graph->name}'s golden does not say why it is trustworthy");
        }
    }

    public function test_a_golden_accepts_the_outcome_it_describes(): void
    {
        $graph = ParitySuite::load()->graph('0001-stripe-customer-fake');

        $this->assertSame([], $graph->golden->check($this->goodOutputs()));
    }

    public function test_a_golden_refuses_a_wrong_value_and_names_the_path(): void
    {
        $graph = ParitySuite::load()->graph('0001-stripe-customer-fake');

        $outputs = $this->goodOutputs();
        $outputs['out']['data']['created'] = 1767225601;

        $failures = $graph->golden->check($outputs);

        $this->assertCount(1, $failures);
        $this->assertStringContainsString('out.data.created', $failures[0]);
    }

    public function test_a_golden_refuses_a_missing_value_rather_than_passing_it(): void
    {
        // An absent path and a matching one must not reach the same verdict: a
        // lane that published nothing at all would otherwise satisfy every
        // golden it was checked against.
        $graph = ParitySuite::load()->graph('0001-stripe-customer-fake');

        $failures = $graph->golden->check([]);

        $this->assertNotEmpty($failures);
        $this->assertStringContainsString('out.mode', implode("\n", $failures));
    }

    public function test_a_golden_refuses_a_value_of_the_wrong_type(): void
    {
        // `"1767225600"` and `1767225600` are different answers, and a loose
        // comparison would let a runtime that JSON-stringified its numbers pass.
        $graph = ParitySuite::load()->graph('0001-stripe-customer-fake');

        $outputs = $this->goodOutputs();
        $outputs['out']['data']['created'] = '1767225600';

        $this->assertNotEmpty($graph->golden->check($outputs));
    }

    public function test_a_golden_refuses_an_id_that_does_not_announce_itself_as_fake(): void
    {
        // `cus_NffrFeUfNV2Hib` is the shape of a REAL Stripe customer id. The
        // golden's first pattern accepted it, which is the reassuring reading: a
        // faked record indistinguishable from a real one in a log or a database.
        $graph = ParitySuite::load()->graph('0001-stripe-customer-fake');

        $outputs = $this->goodOutputs();
        $outputs['out']['data']['id'] = 'cus_NffrFeUfNV2Hib';

        $failures = $graph->golden->check($outputs);

        $this->assertCount(1, $failures);
        $this->assertStringContainsString('out.data.id', $failures[0]);
    }

    /**
     * What a correct lane publishes, written out by hand.
     *
     * Deliberately not produced by running anything: this fixture is what makes
     * the mutation cases above meaningful.
     *
     * @return array<string,mixed>
     */
    private function goodOutputs(): array
    {
        return [
            'out' => [
                'mode' => 'fake',
                'connection' => 'fake',
                'data' => [
                    'id' => 'cus_fake_abaeeb55ae4a',
                    'object' => 'customer',
                    'email' => 'ada@example.test',
                    'name' => 'Ada Lovelace',
                    'created' => 1767225600,
                    'livemode' => false,
                ],
            ],
        ];
    }
}
