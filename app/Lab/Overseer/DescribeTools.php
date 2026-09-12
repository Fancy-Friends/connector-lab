<?php

declare(strict_types=1);

namespace App\Lab\Overseer;

use App\Lab\Lanes\LaneRegistry;
use Prism\Prism\Tool;

/**
 * The `describe_*` tools, as Prism `Tool`s the harness can offer a model.
 *
 * Built FROM {@see Catalogue::tools()} — the names, costs and read-only claims
 * live there, and a test asserts the two lists are the same list. A tool the
 * catalogue declares that the harness cannot resolve is a tool the model is told
 * exists and is never given; a tool the harness offers that the catalogue does
 * not declare is one nobody has said is read-only.
 *
 * Every handler answers JSON and touches nothing. That is asserted by counting
 * rows before and after, because the catalogue's `readOnly: true` is a
 * declaration and a declaration is not evidence.
 */
final class DescribeTools
{
    /** @return list<Tool> */
    public static function all(): array
    {
        $declared = Catalogue::tools();

        return [...self::own($declared), ...self::flow()];
    }

    /**
     * The six read-only `fancy-flow-mcp` tools, through Prism's own adapter.
     *
     * `Tool::make()` wraps a `\Laravel\Mcp\Server\Tool` as a Prism tool IN
     * PROCESS — name, description and input schema read off the tool itself, a
     * call's named arguments becoming a laravel/mcp `Request`. No server process,
     * no transport: `prism-mcp` ships only HTTP, and a queue worker calling its
     * own site for kinds it already holds in memory is a hop with no upside. The
     * trust and pinning that bridge buys are for REMOTE servers.
     *
     * Which six is not decided here — see {@see Catalogue::flowToolClasses()}.
     *
     * @return list<Tool>
     */
    private static function flow(): array
    {
        return array_map(
            static fn (string $class): Tool => \Prism\Prism\Facades\Tool::make($class),
            Catalogue::flowToolClasses(),
        );
    }

    /**
     * The lab's own four — what fancy-flow-mcp cannot know: the lanes, the goldens,
     * and a connector kind's config schema, which the PHP kind does not carry.
     *
     * @param  array<string, array{cost: string, readOnly: bool, describes: string}>  $declared
     * @return list<Tool>
     */
    private static function own(array $declared): array
    {
        return [
            (new Tool)
                ->as('describe_connectors')
                ->for($declared['describe_connectors']['describes'].' Free, read-only.')
                ->using(fn (): string => self::json(Catalogue::describeConnectors())),

            (new Tool)
                ->as('describe_kind')
                ->for($declared['describe_kind']['describes'].' Includes the config fields, which is what a proposal must fill — `required` ones especially. Free, read-only.')
                ->withStringParameter('kind', 'The canonical kind id, e.g. @particle-academy/stripe_customer')
                ->using(function (string $kind): string {
                    $described = Catalogue::describeKind($kind);

                    if ($described === null) {
                        return self::json(['error' => "no installed kind named {$kind}"]);
                    }

                    // The schema PHP cannot see on its own — the PHP kind is
                    // runtime-only — crossed once as generated data. Without it a
                    // model fills `mode: fake` and nothing else, and every proposal
                    // dies on the connector's validation.
                    return self::json($described + ['fields' => app(KindSchemas::class)->fieldsFor($kind)]);
                }),

            (new Tool)
                ->as('describe_goldens')
                ->for($declared['describe_goldens']['describes'].' Free, read-only.')
                ->using(fn (): string => self::json(Catalogue::describeGoldens())),

            (new Tool)
                ->as('describe_lanes')
                ->for($declared['describe_lanes']['describes'].' Free, read-only.')
                ->using(fn (): string => self::json(Catalogue::describeLanes(app(LaneRegistry::class)))),
        ];
    }

    private static function json(mixed $value): string
    {
        return (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }
}
