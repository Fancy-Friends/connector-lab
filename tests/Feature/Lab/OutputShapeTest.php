<?php

namespace Tests\Feature\Lab;

use App\Lab\Lanes\Lane;
use App\Lab\Lanes\LaneRegistry;
use App\Lab\Parity\ParitySuite;
use Tests\TestCase;

/**
 * What `RunResult.outputs` RECORDS for each node — measured, in both runtimes.
 *
 * This file exists because a claim was sent to the engine's author and it was
 * WRONG. The report said the `{"__port":"out","value":…}` envelope was a
 * TypeScript peculiarity that PHP unwrapped, and offered it as a divergence worth
 * filing. It is not a divergence: both runtimes record the envelope on an
 * intermediate node and both unwrap at the terminal `output` node.
 *
 * The mistake was cheap to make and expensive to pass on. The parity suite
 * compares at the golden's PATHS — `out.data.id` and friends — so nothing it ran
 * had ever looked at the `customer` node in PHP. Seeing the envelope in the
 * browser on a PHP run, I reached for the difference I had already half-assumed
 * instead of reading the other half. That is the estate's own rule walking
 * backwards: a relayed claim is not evidence, and the claim was mine.
 *
 * So every assertion here is an OBSERVATION of both runtimes, and the docblock
 * says which reading it replaces.
 */
class OutputShapeTest extends TestCase
{
    public function test_both_runtimes_record_the_port_envelope_on_an_intermediate_node(): void
    {
        // The corrected finding. Not TS-only, not PHP-only: both.
        foreach (['php', 'node'] as $name) {
            $outcome = $this->lane($name)->run(ParitySuite::load()->graph('0001-stripe-customer-fake')->schema);

            $this->assertTrue($outcome->ok, "{$name}: ".($outcome->error ?? ''));
            $this->assertArrayHasKey(
                '__port',
                (array) $outcome->outputs['customer'],
                "{$name} no longer records the port envelope — the shape has changed under us",
            );
            $this->assertSame('out', $outcome->outputs['customer']['__port']);
        }
    }

    public function test_both_runtimes_unwrap_the_terminal_output_node(): void
    {
        // The surface a host actually reads, and the reason the envelope is not
        // worth filing as a defect: a flow's RESULT is identical in both runtimes.
        foreach (['php', 'node'] as $name) {
            $outcome = $this->lane($name)->run(ParitySuite::load()->graph('0001-stripe-customer-fake')->schema);

            $this->assertArrayNotHasKey('__port', (array) $outcome->outputs['out'], "{$name} wraps the terminal output");
            $this->assertSame('fake', $outcome->outputs['out']['mode'] ?? null);
        }
    }

    public function test_the_two_runtimes_record_byte_identical_outputs_for_the_whole_graph(): void
    {
        // The strongest statement the evidence supports, and stronger than the one
        // that was reported: not "identical at the paths the golden names" but
        // identical across EVERY node, envelope included.
        $graph = ParitySuite::load()->graph('0001-stripe-customer-fake');

        $php = $this->lane('php')->run($graph->schema);
        $node = $this->lane('node')->run($graph->schema);

        $this->assertSame(json_encode($php->outputs), json_encode($node->outputs));
    }

    private function lane(string $name): Lane
    {
        $lane = $this->app->make(LaneRegistry::class)->get($name);

        if (($why = $lane->unavailable()) !== null) {
            $this->fail("the {$name} lane cannot run: {$why}");
        }

        return $lane;
    }
}
