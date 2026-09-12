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
